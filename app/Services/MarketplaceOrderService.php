<?php
namespace App\Services;

use App\Models\MarketplaceListing;
use App\Models\MarketplaceOffer;
use App\Models\MarketplaceOrder;
use App\Models\PlatformRevenue;
use App\Models\User;
use App\Models\Wallet;
use App\Notifications\MarketplaceOrderUpdated;
use Illuminate\Support\Facades\DB;

/**
 * Paiement sécurisé Attasa Pay pour la Marketplace (séquestre).
 *
 *   payé ──► (vendeur : « j'ai remis ») ──► remis ──► (acheteur confirme | délai écoulé) ──► libéré (vendeur payé − commission)
 *     │                                        │
 *     └── annulation / rien remis à temps ─────┴──► litige (fonds bloqués) ──► arbitrage Attasa : libérer ou rembourser
 *
 * Chaque transition verrouille la commande (et l'annonce) et vérifie son statut : un double clic, deux appareils
 * ou le planificateur qui passe en même temps ne peuvent ni payer deux fois, ni libérer deux fois.
 */
class MarketplaceOrderService
{
    public function __construct(private MarketplaceOfferService $offers) {}

    private function money($v): string { return number_format((float) $v, 0, ',', ' ').' XOF'; }

    /** Commission Attasa sur un montant (0 si le taux est à 0 ; jamais plus que le montant). */
    public static function fee(float $amount): float
    {
        $pct = (float) config('monetization.marketplace.fee_percent');
        if ($pct <= 0) return 0.0;
        $fee = max((float) config('monetization.marketplace.min_fee'), ceil($amount * $pct / 100));
        return (float) min($fee, $amount);
    }

    /** Montant que paierait $buyer pour cette annonce (prix négocié si son offre a été acceptée). */
    public function priceFor(MarketplaceListing $listing, User $buyer): float
    {
        if ($listing->status === 'reserved' && $listing->sold_to_id === $buyer->id) {
            $accepted = MarketplaceOffer::where('listing_id', $listing->id)->where('buyer_id', $buyer->id)->where('status', 'accepted')->latest('id')->first();
            if ($accepted) return (float) $accepted->amount;
        }
        return (float) $listing->price;
    }

    /** L'acheteur peut-il payer en sécurité ? Renvoie null si oui, sinon la raison. */
    public function cannotPay(MarketplaceListing $listing, User $buyer): ?string
    {
        if ($listing->user_id === $buyer->id) return 'Ceci est votre propre annonce.';
        if (! in_array($listing->status, ['active', 'reserved'], true)) return "Cette annonce n'est plus disponible.";
        if ($listing->status === 'reserved' && $listing->sold_to_id !== $buyer->id) return 'Cet article est réservé pour quelqu\'un d\'autre.';
        if ($buyer->isBlockedWith($listing->seller)) return 'Achat impossible.';
        if ($this->priceFor($listing, $buyer) < (float) config('monetization.marketplace.min_amount')) {
            return 'Le paiement sécurisé commence à '.$this->money(config('monetization.marketplace.min_amount')).'.';
        }
        if (MarketplaceOrder::where('listing_id', $listing->id)->whereIn('status', MarketplaceOrder::HELD)->exists()) return 'Une vente est déjà en cours pour cet article.';
        return null;
    }

    /** Paiement : débit de l'acheteur (PIN vérifié par l'appelant), argent mis en séquestre, annonce réservée. */
    public function pay(MarketplaceListing $listing, User $buyer): MarketplaceOrder
    {
        $order = DB::transaction(function () use ($listing, $buyer) {
            $locked = MarketplaceListing::whereKey($listing->id)->lockForUpdate()->firstOrFail();
            $reason = $this->cannotPay($locked, $buyer);
            abort_if($reason !== null, 422, $reason);

            $amount = $this->priceFor($locked, $buyer);
            $fee = self::fee($amount);
            $ref = sprintf('MKT-%d-%d-%s', $locked->id, $buyer->id, now()->format('YmdHisv'));
            Wallet::forUser($buyer)->debit($amount, "Achat sécurisé : {$locked->title}", $ref,
                app(Dotation::class)->bloquee($buyer) > 0);

            $order = MarketplaceOrder::create([
                'reference' => $ref, 'listing_id' => $locked->id, 'buyer_id' => $buyer->id, 'seller_id' => $locked->user_id,
                'amount' => $amount, 'commission' => $fee, 'seller_amount' => $amount - $fee, 'currency' => $locked->currency ?: 'XOF',
                'status' => 'paid', 'paid_at' => now(),
                'deliver_by' => now()->addDays((int) config('monetization.marketplace.delivery_deadline_days')),
            ]);
            $locked->update(['status' => 'reserved', 'sold_to_id' => $buyer->id, 'sold_at' => null]);
            $this->offers->closeOpenOffers($locked, MarketplaceOffer::where('listing_id', $locked->id)->where('buyer_id', $buyer->id)->where('status', 'accepted')->value('id'));
            return $order;
        });

        $this->tell($order, 'paid');
        $this->offers->say($buyer, $order->seller, "🛡️ J'ai payé {$this->money($order->amount)} en paiement sécurisé pour « {$order->listing->title} ». Remettez-moi l'article puis cliquez sur « J'ai remis l'article » dans Mes commandes.", $order->listing);
        return $order;
    }

    /** Le vendeur déclare avoir remis l'article : démarre le délai de libération automatique. */
    public function markDelivered(MarketplaceOrder $order, User $seller): MarketplaceOrder
    {
        $o = $this->transition($order, function (MarketplaceOrder $o) use ($seller) {
            abort_unless($o->seller_id === $seller->id, 403);
            abort_unless($o->status === 'paid', 422, 'La remise ne peut plus être déclarée.');
            $o->update(['status' => 'delivered', 'delivered_at' => now(), 'release_at' => now()->addHours((int) config('monetization.marketplace.auto_release_hours'))]);
        });
        $this->tell($o, 'delivered');
        $this->offers->say($seller, $o->buyer, "📦 J'ai remis « {$o->listing->title} ». Merci de confirmer la réception dans Mes commandes (sinon le paiement sera libéré automatiquement le {$o->release_at->translatedFormat('d/m à H:i')}).", $o->listing);
        return $o;
    }

    /** L'acheteur confirme la réception : le vendeur est payé. */
    public function confirm(MarketplaceOrder $order, User $buyer): MarketplaceOrder
    {
        abort_unless($order->buyer_id === $buyer->id, 403);
        return $this->release($order, 'buyer_confirmed', fn (MarketplaceOrder $o) => abort_unless(in_array($o->status, ['paid', 'delivered'], true), 422, 'Cette commande ne peut plus être confirmée.'));
    }

    /** Annulation avant remise : remboursement intégral (acheteur ou vendeur). */
    public function cancel(MarketplaceOrder $order, User $actor): MarketplaceOrder
    {
        abort_unless(in_array($actor->id, [$order->buyer_id, $order->seller_id], true), 403);
        $reason = $actor->id === $order->buyer_id ? 'buyer_cancelled' : 'seller_cancelled';
        return $this->refund($order, $reason, fn (MarketplaceOrder $o) => abort_unless($o->status === 'paid', 422, "Après la remise, ouvrez un litige plutôt que d'annuler."));
    }

    /** Litige ouvert par l'acheteur : l'argent reste bloqué jusqu'à l'arbitrage. */
    public function dispute(MarketplaceOrder $order, User $buyer, string $reason): MarketplaceOrder
    {
        $o = $this->transition($order, function (MarketplaceOrder $o) use ($buyer, $reason) {
            abort_unless($o->buyer_id === $buyer->id, 403);
            abort_unless(in_array($o->status, ['paid', 'delivered'], true), 422, 'Un litige ne peut plus être ouvert sur cette commande.');
            $o->update(['status' => 'disputed', 'disputed_at' => now(), 'dispute_reason' => $reason, 'release_at' => null]);
        });
        $this->tell($o, 'disputed');
        return $o;
    }

    /** Réponse du vendeur au litige (visible de l'acheteur et de l'arbitre). */
    public function reply(MarketplaceOrder $order, User $seller, string $text): MarketplaceOrder
    {
        $o = $this->transition($order, function (MarketplaceOrder $o) use ($seller, $text) {
            abort_unless($o->seller_id === $seller->id, 403);
            abort_unless($o->status === 'disputed', 422, "Cette commande n'est pas en litige.");
            $o->update(['seller_reply' => $text]);
        });
        $o->buyer->notify(new MarketplaceOrderUpdated($o, 'reply', 'buyer'));
        return $o;
    }

    /** Arbitrage d'Attasa : verser au vendeur ou rembourser l'acheteur. */
    public function resolve(MarketplaceOrder $order, User $admin, string $decision, ?string $note): MarketplaceOrder
    {
        abort_unless(in_array($decision, ['release', 'refund'], true), 422, 'Décision invalide.');
        $check = fn (MarketplaceOrder $o) => abort_unless($o->status === 'disputed', 422, "Cette commande n'est pas en litige.");
        $extra = ['resolved_by' => $admin->id, 'admin_note' => $note];
        return $decision === 'release'
            ? $this->release($order, 'admin_release', $check, $extra, 'resolved_release')
            : $this->refund($order, 'admin_refund', $check, $extra, 'resolved_refund');
    }

    /**
     * Tâche planifiée : libère les commandes remises dont le délai est écoulé, rembourse celles que le vendeur n'a pas
     * remises à temps, et rappelle au vendeur de remettre l'article à mi-délai.
     * @return array{released:int, refunded:int, reminded:int}
     */
    public function settleDue(): array
    {
        $out = ['released' => 0, 'refunded' => 0, 'reminded' => 0];
        MarketplaceOrder::where('status', 'delivered')->where('release_at', '<=', now())->pluck('id')->each(function ($id) use (&$out) {
            try { $this->release(MarketplaceOrder::find($id), 'auto_release', fn ($o) => abort_unless($o->status === 'delivered', 422)); $out['released']++; } catch (\Throwable $e) { report($e); }
        });
        MarketplaceOrder::where('status', 'paid')->where('deliver_by', '<=', now())->pluck('id')->each(function ($id) use (&$out) {
            try { $this->refund(MarketplaceOrder::find($id), 'undelivered', fn ($o) => abort_unless($o->status === 'paid', 422)); $out['refunded']++; } catch (\Throwable $e) { report($e); }
        });
        $mi = (int) config('monetization.marketplace.delivery_deadline_days') * 12; // heures = jours × 24 / 2
        MarketplaceOrder::where('status', 'paid')->whereNull('seller_reminded_at')->where('paid_at', '<=', now()->subHours($mi))->with('seller')->get()->each(function ($o) use (&$out) {
            $o->forceFill(['seller_reminded_at' => now()])->save();
            $o->seller?->notify(new MarketplaceOrderUpdated($o, 'reminder', 'seller'));
            $out['reminded']++;
        });
        return $out;
    }

    // ── Mécanique interne ───────────────────────────────────────────────────────────────────────────────────

    /** Exécute $change sur la commande verrouillée et renvoie la commande à jour. */
    private function transition(MarketplaceOrder $order, callable $change): MarketplaceOrder
    {
        return DB::transaction(function () use ($order, $change) {
            $locked = MarketplaceOrder::whereKey($order->id)->lockForUpdate()->firstOrFail();
            $change($locked);
            return $locked->fresh(['listing', 'buyer', 'seller']);
        });
    }

    /** Libère l'argent au vendeur (moins la commission), clôt la vente et marque l'annonce vendue. */
    private function release(MarketplaceOrder $order, string $reason, callable $guard, array $extra = [], string $event = 'released'): MarketplaceOrder
    {
        $o = $this->transition($order, function (MarketplaceOrder $o) use ($reason, $guard, $extra) {
            $guard($o);
            $ref = $o->reference;
            Wallet::forUser($o->seller)->credit((float) $o->seller_amount, "Vente sécurisée : {$o->listing->title}", $ref.'-CR');
            // Écriture systématique : le registre doit contenir tout ce qu'un acheteur a payé, même si
            // la commission est nulle (taux réglé à 0 %), sinon la vente n'existe nulle part en comptabilité.
            PlatformRevenue::inscrire('vente_marketplace', $ref, [
                'gross' => (float) $o->amount, 'payee_amount' => (float) $o->seller_amount, 'commission' => (float) $o->commission,
            ], $o->buyer_id, $o->seller_id);
            $o->update(['status' => 'released', 'closed_reason' => $reason, 'released_at' => now(), 'release_at' => null] + $extra);
            $o->listing->update(['status' => 'sold', 'sold_at' => now(), 'sold_to_id' => $o->buyer_id]);
        });
        $o->seller->notify(new MarketplaceOrderUpdated($o, $event, 'seller'));
        $o->buyer->notify(new MarketplaceOrderUpdated($o, $event, 'buyer'));
        return $o;
    }

    /** Rembourse intégralement l'acheteur, clôt la vente et remet l'annonce en ligne. */
    private function refund(MarketplaceOrder $order, string $reason, callable $guard, array $extra = [], string $event = 'refunded'): MarketplaceOrder
    {
        $o = $this->transition($order, function (MarketplaceOrder $o) use ($reason, $guard, $extra) {
            $guard($o);
            $acheteur = Wallet::forUser($o->buyer);
            $acheteur->credit((float) $o->amount, "Remboursement : {$o->listing->title}", $o->reference.'-RF', $acheteur->dotationDepensee($o->reference));
            // Achat annulé : l'acheteur a bien payé puis tout récupéré. La plateforme ne garde rien.
            PlatformRevenue::inscrire('vente_marketplace', $o->reference, [
                'gross' => (float) $o->amount, 'payee_amount' => (float) $o->amount, 'commission' => 0.0,
            ], $o->buyer_id, $o->buyer_id);
            $o->update(['status' => 'refunded', 'closed_reason' => $reason, 'refunded_at' => now(), 'release_at' => null] + $extra);
            if ($o->listing->status === 'reserved' && $o->listing->sold_to_id === $o->buyer_id) {
                $o->listing->update(['status' => 'active', 'sold_to_id' => null]);
            }
        });
        $o->buyer->notify(new MarketplaceOrderUpdated($o, $event, 'buyer'));
        $o->seller->notify(new MarketplaceOrderUpdated($o, $event, 'seller'));
        return $o;
    }

    private function tell(MarketplaceOrder $o, string $event): void
    {
        $o->seller->notify(new MarketplaceOrderUpdated($o, $event, 'seller'));
        $o->buyer->notify(new MarketplaceOrderUpdated($o, $event, 'buyer'));
    }
}
