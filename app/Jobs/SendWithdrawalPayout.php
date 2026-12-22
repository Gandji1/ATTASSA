<?php

namespace App\Jobs;

use App\Models\WithdrawalRequest;
use App\Services\Payments\PaymentRouter;
use App\Services\Payments\PayoutException;
use App\Services\WithdrawalService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Envoie un retrait Mobile Money par un prestataire activé (FedaPay, CinetPay, PayDunya…). Un retrait n'est envoyé qu'UNE fois
 * (verrou + statut) : panne passagère → nouvel essai chez le MÊME prestataire (on ne sait pas si l'ordre est parti) ;
 * refus définitif → le prestataire suivant (priorité) est essayé ; si tous refusent, le retrait reste « à traiter » avec la
 * raison, pour un administrateur.
 */
class SendWithdrawalPayout implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 4;

    public function __construct(public int $withdrawalId) {}

    public function backoff(): array { return [60, 300, 900]; }

    public function handle(PaymentRouter $router, WithdrawalService $service): void
    {
        // Réservation : un seul processus peut faire passer le retrait de « pending » à « processing »
        $w = DB::transaction(function () {
            $w = WithdrawalRequest::whereKey($this->withdrawalId)->lockForUpdate()->first();
            if (! $w || $w->status !== 'pending') return null;
            $w->update(['payout_attempted_at' => now()]);
            return $w;
        });
        if (! $w) return;

        $candidats = $router->payoutCandidates($w->load('user'));
        // Un ordre a déjà été tenté chez un prestataire (panne passagère) : on reste chez lui
        if ($w->payout_provider && isset($candidats[$w->payout_provider])) {
            $candidats = [$w->payout_provider => $candidats[$w->payout_provider]];
        }
        if (! $candidats) return;

        foreach ($candidats as $cle => $gateway) {
            $w->update(['payout_provider' => $cle]);
            try {
                $r = $gateway->send($w->refresh()->load('user'));
            } catch (PayoutException $e) {
                $w->update(['payout_error' => mb_substr('['.$cle.'] '.$e->getMessage(), 0, 500)]);
                Log::warning('Retrait : envoi automatique impossible', ['withdrawal' => $w->reference, 'provider' => $cle, 'error' => $e->getMessage(), 'retryable' => $e->retryable]);
                if ($e->retryable) {
                    if ($this->attempts() < $this->tries) { $this->release($this->backoff()[$this->attempts() - 1] ?? 900); }
                    return;   // panne passagère : on réessaiera chez le même prestataire
                }
                // Refus définitif : rien n'est parti chez ce prestataire, on libère le retrait pour le suivant
                $w->update(['payout_provider' => null, 'payout_reference' => null]);
                continue;
            }

            // Accepté par le prestataire : plus aucun autre envoi possible pour ce retrait
            $w->update(['status' => 'processing', 'payout_provider' => $cle, 'payout_reference' => $r['transaction_id'], 'payout_error' => null]);
            if ($r['status'] !== 'pending') $service->settleFromGateway($w, $r['status'], $r['transaction_id']);

            return;
        }
        // Tous ont refusé : reste « pending », visible par l'administrateur avec la raison du dernier refus
    }
}
