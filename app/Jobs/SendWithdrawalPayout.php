<?php

namespace App\Jobs;

use App\Models\WithdrawalRequest;
use App\Services\Payments\CinetPayTransferGateway;
use App\Services\Payments\PayoutException;
use App\Services\WithdrawalService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Envoie un retrait Mobile Money par CinetPay. Un retrait n'est envoyé qu'UNE fois (verrou + statut) :
 * panne passagère → nouvel essai ; refus définitif → le retrait reste « à traiter » avec la raison, pour un administrateur.
 */
class SendWithdrawalPayout implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 4;

    public function __construct(public int $withdrawalId) {}

    public function backoff(): array { return [60, 300, 900]; }

    public function handle(CinetPayTransferGateway $gateway, WithdrawalService $service): void
    {
        // Réservation : un seul processus peut faire passer le retrait de « pending » à « processing »
        $w = DB::transaction(function () {
            $w = WithdrawalRequest::whereKey($this->withdrawalId)->lockForUpdate()->first();
            if (! $w || $w->status !== 'pending') return null;
            $w->update(['payout_attempted_at' => now()]);
            return $w;
        });
        if (! $w || ! $gateway->configured()) return;

        try {
            $r = $gateway->send($w->load('user'));
        } catch (PayoutException $e) {
            $w->update(['payout_error' => mb_substr($e->getMessage(), 0, 500)]);
            Log::warning('Retrait : envoi automatique impossible', ['withdrawal' => $w->reference, 'error' => $e->getMessage(), 'retryable' => $e->retryable]);
            if ($e->retryable && $this->attempts() < $this->tries) { $this->release($this->backoff()[$this->attempts() - 1] ?? 900); }
            return;   // refus définitif : reste « pending », visible par l'administrateur avec la raison
        }

        // Accepté par CinetPay : plus aucun autre envoi possible pour ce retrait
        $w->update(['status' => 'processing', 'payout_reference' => $r['transaction_id'], 'payout_error' => null]);
        if ($r['status'] !== 'pending') $service->settleFromGateway($w, $r['status'], $r['transaction_id']);
    }
}
