<?php
namespace App\Services;

use App\Models\Event;
use App\Models\EventGuest;
use App\Models\User;
use App\Models\Wallet;
use App\Notifications\MoneyReceived;
use Illuminate\Support\Facades\DB;

/**
 * Billets payés par portefeuille. Le montant est débité à l'achat et reste « en séquestre » (enregistré sur
 * l'invité) : remboursé intégralement si l'événement est annulé ou si le participant se retire à temps,
 * reversé à l'organisateur (moins la commission) au début de l'événement.
 */
class EventTicketService
{
    /** Achète le billet : débit + participation confirmée, sous verrou (capacité respectée même en concurrence). */
    public function buy(Event $event, User $buyer): EventGuest
    {
        return DB::transaction(function () use ($event, $buyer) {
            $locked = Event::whereKey($event->id)->lockForUpdate()->firstOrFail();
            abort_if($locked->is_cancelled, 422, 'Cet événement est annulé.');
            abort_if($locked->isOver(), 422, 'Cet événement est terminé.');
            abort_unless($locked->needsTicket(), 422, 'Cet événement n\'a pas de billet payant.');
            abort_if($locked->user_id === $buyer->id, 422, 'Vous organisez cet événement.');

            $guest = EventGuest::where('event_id', $locked->id)->where('user_id', $buyer->id)->lockForUpdate()->first();
            if ($guest && $guest->ticket_paid) return $guest; // double clic : déjà payé

            if ($locked->ticket_quantity !== null) {
                $taken = EventGuest::where('event_id', $locked->id)->where('status', 'going')->where('user_id', '!=', $buyer->id)->count();
                abort_if($taken >= $locked->ticket_quantity, 422, 'Complet : il ne reste aucun billet.');
            }

            $price = (float) $locked->ticket_price;
            $ref = sprintf('EVT-%d-%d-%s', $locked->id, $buyer->id, now()->format('YmdHisv'));
            Wallet::forUser($buyer)->debit($price, "Billet : {$locked->title}", $ref, app(Dotation::class)->bloquee($buyer) > 0);

            $guest = EventGuest::updateOrCreate(
                ['event_id' => $locked->id, 'user_id' => $buyer->id],
                ['status' => 'going', 'ticket_paid' => true, 'ticket_reference' => $ref, 'ticket_amount' => $price, 'ticket_settled_at' => null, 'ticket_refunded_at' => null],
            );
            $locked->recount();
            return $guest;
        });
    }

    /** Rembourse un billet non encore reversé. Renvoie le montant remboursé (0 s'il n'y avait rien à rembourser). */
    public function refund(EventGuest $guest): float
    {
        return DB::transaction(function () use ($guest) {
            $g = EventGuest::whereKey($guest->id)->lockForUpdate()->first();
            if (! $g || ! $g->ticket_paid || $g->ticket_settled_at || $g->ticket_refunded_at || ! $g->ticket_amount) return 0.0;
            $amount = (float) $g->ticket_amount;
            $acheteur = Wallet::forUser($g->user);
            $acheteur->credit($amount, "Remboursement du billet : {$g->event->title}", $g->ticket_reference.'-RF', $acheteur->dotationDepensee((string) $g->ticket_reference));
            // Billet remboursé : payé puis entièrement rendu, la plateforme ne garde rien.
            \App\Models\PlatformRevenue::inscrire('billet_evenement', (string) $g->ticket_reference, [
                'gross' => $amount, 'payee_amount' => $amount, 'commission' => 0.0,
            ], $g->user_id, $g->user_id);
            $g->update(['ticket_paid' => false, 'ticket_refunded_at' => now()]);
            return $amount;
        });
    }

    /** Tous les billets d'un événement (annulation / suppression). Renvoie [guest_id => montant]. */
    public function refundAll(Event $event): array
    {
        $out = [];
        $event->guests()->where('ticket_paid', true)->whereNull('ticket_settled_at')->whereNull('ticket_refunded_at')->get()
            ->each(function (EventGuest $g) use (&$out) {
                $amount = $this->refund($g);
                if ($amount > 0) $out[$g->user_id] = $amount;
            });
        return $out;
    }

    /** Reverse à l'organisateur les billets d'un événement commencé et non annulé. Renvoie le nombre de billets reversés. */
    public function settle(Event $event): int
    {
        if ($event->is_cancelled || ! $event->hasStarted()) return 0;
        $n = 0;
        $share = (float) config('monetization.event_ticket_share', 0.95);
        $event->guests()->where('ticket_paid', true)->whereNull('ticket_settled_at')->whereNull('ticket_refunded_at')->with('user')->get()
            ->each(function (EventGuest $g) use ($event, $share, &$n) {
                DB::transaction(function () use ($g, $event, $share, &$n) {
                    $locked = EventGuest::whereKey($g->id)->lockForUpdate()->first();
                    if (! $locked || $locked->ticket_settled_at || $locked->ticket_refunded_at) return;
                    $net = round((float) $locked->ticket_amount * $share, 2);
                    $organizer = $event->organizer;
                    if ($net > 0) Wallet::forUser($organizer)->credit($net, "Billet vendu : {$event->title}", $locked->ticket_reference.'-CR');
                    $locked->update(['ticket_settled_at' => now()]);
                    $commission = round((float) $locked->ticket_amount - $net, 2);
                    // Écriture systématique, commission nulle comprise : tout billet payé figure au registre.
                    \App\Models\PlatformRevenue::inscrire('billet_evenement', (string) $locked->ticket_reference, [
                        'gross' => (float) $locked->ticket_amount, 'payee_amount' => $net, 'commission' => $commission,
                    ], $locked->user_id, $organizer->id);
                    if ($net > 0 && $g->user) $organizer->notify(new MoneyReceived($g->user, $net, 'event_ticket'));
                    $n++;
                });
            });
        return $n;
    }
}
