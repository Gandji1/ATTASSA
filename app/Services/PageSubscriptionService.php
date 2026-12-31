<?php
namespace App\Services;

use App\Models\Page;
use App\Models\PageSubscription;
use App\Models\User;
use App\Models\Wallet;
use App\Notifications\MoneyReceived;
use App\Notifications\PageSubscriptionEnded;
use Illuminate\Support\Facades\DB;

/**
 * Abonnements payants de pages : le prix est débité de l'abonné, la part du propriétaire (config
 * monetization.page_subscription_share) est créditée sur son portefeuille, le reste est la commission.
 * Chaque période a une référence unique : un double clic ou un double passage du planificateur ne facture jamais deux fois.
 */
class PageSubscriptionService
{
    public function subscribe(Page $page, User $user): PageSubscription
    {
        return DB::transaction(function () use ($page, $user) {
            // Verrou sur la ligne éventuelle : deux requêtes simultanées ne créent / ne facturent qu'une fois
            $sub = PageSubscription::where('page_id', $page->id)->where('user_id', $user->id)->lockForUpdate()->first();

            if ($sub && $sub->status === 'active' && $sub->expires_at->isFuture()) {
                // Déjà abonné : on réactive simplement le renouvellement si besoin
                if (! $sub->auto_renew) $sub->update(['auto_renew' => true, 'cancelled_at' => null]);
                return $sub;
            }

            $price = (float) $page->subscription_price;
            // renewed_count = nombre de périodes facturées : chaque période a une référence de portefeuille unique
            $period = ($sub?->renewed_count ?? 0) + 1;
            $this->charge($page, $user, $price, $period);

            $attrs = [
                'plan' => 'monthly', 'price' => $price, 'currency' => 'XOF', 'status' => 'active',
                'starts_at' => now(), 'expires_at' => now()->addMonth(), 'auto_renew' => true, 'cancelled_at' => null,
                'renewed_count' => $period,
            ];
            if ($sub) {
                $sub->update($attrs);
            } else {
                $sub = PageSubscription::create($attrs + ['page_id' => $page->id, 'user_id' => $user->id]);
            }
            return $sub;
        });
    }

    /**
     * Renouvelle un abonnement arrivant à échéance. Renvoie true si renouvelé ; sinon l'abonnement est terminé
     * (annulé par l'abonné, page fermée / sans prix, ou solde insuffisant) et l'abonné est prévenu.
     */
    public function renewOrExpire(PageSubscription $sub): bool
    {
        $page = $sub->page()->withTrashed()->first();
        $user = $sub->user;

        $reason = null;
        if (! $page || $page->trashed() || $page->is_banned || ! $page->is_published || ! $page->hasPaidSubscription()) $reason = 'closed';
        elseif (! $sub->auto_renew) $reason = 'cancelled';
        elseif (! $user || ! $user->is_active || $user->is_banned) $reason = 'closed';

        if (! $reason) {
            try {
                DB::transaction(function () use ($sub, $page, $user) {
                    $locked = PageSubscription::whereKey($sub->id)->lockForUpdate()->first();
                    // Quelqu'un (ou un autre passage) l'a déjà renouvelé
                    if (! $locked || $locked->expires_at->gt(now()->addDay())) return;
                    $price = (float) $page->subscription_price;
                    $this->charge($page, $user, $price, $locked->renewed_count + 1);
                    $locked->update(['price' => $price, 'expires_at' => $locked->expires_at->max(now())->addMonth(), 'renewed_count' => $locked->renewed_count + 1]);
                });
                return true;
            } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
                $reason = 'insufficient_funds';
            }
        }

        // Fin d'abonnement : seulement une fois l'échéance dépassée (la période payée reste accessible)
        if ($sub->fresh()->expires_at->isPast()) {
            $sub->update(['status' => $reason === 'cancelled' ? 'cancelled' : 'expired']);
            if ($page && $user) $user->notify(new PageSubscriptionEnded($page, $reason));
        } elseif ($reason === 'insufficient_funds' && ! $sub->cancelled_at) {
            // Dernière chance : on réessaiera au prochain passage jusqu'à l'échéance, puis l'abonnement s'éteint
        }
        return false;
    }

    /** Débit de l'abonné + crédit du propriétaire (moins commission), atomiques. */
    private function charge(Page $page, User $payer, float $price, int $period): string
    {
        $ref = sprintf('PSUB-%d-%d-%d', $page->id, $payer->id, $period);
        $owner = $page->owner;
        $net = round($price * (float) config('monetization.page_subscription_share', 0.85), 2);

        Wallet::transfer(
            Wallet::forUser($payer), Wallet::forUser($owner), $price, $net,
            "Abonnement à la page {$page->name}", "Abonné à la page {$page->name}", $ref, 'abonnement_page',
            sansDotation: app(Dotation::class)->bloquee($payer) > 0, dotationSuit: false
        );
        if ($owner->id !== $payer->id) {
            $owner->notify(new MoneyReceived($payer, $net, 'page_subscription'));
        }
        return $ref;
    }
}
