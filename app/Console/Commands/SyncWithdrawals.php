<?php

namespace App\Console\Commands;

use App\Jobs\SendWithdrawalPayout;
use App\Models\WithdrawalRequest;
use App\Services\Payments\CinetPayTransferGateway;
use App\Services\Payments\PayoutException;
use App\Services\WithdrawalService;
use Illuminate\Console\Command;

/** Filet de sécurité : relit chez CinetPay le statut des retraits « en cours d'envoi » et relance les envois restés en attente. */
class SyncWithdrawals extends Command
{
    protected $signature = 'withdrawals:sync';
    protected $description = 'Vérifie chez CinetPay les retraits Mobile Money en cours et relance ceux qui attendent';

    public function handle(CinetPayTransferGateway $gateway, WithdrawalService $service): int
    {
        if (! $service->autoEnabled()) return self::SUCCESS;

        foreach (WithdrawalRequest::where('status', 'processing')->where('updated_at', '<', now()->subMinutes(2))->limit(100)->get() as $w) {
            try {
                $r = $gateway->check($w);
                if ($r['status'] !== 'pending') $service->settleFromGateway($w, $r['status'], $r['transaction_id']);
            } catch (PayoutException $e) {
                $this->warn($w->reference.' : '.$e->getMessage());
            }
        }

        // Jamais tenté (tâche perdue) et sans erreur définitive : on relance
        WithdrawalRequest::where('status', 'pending')->whereNull('payout_attempted_at')->where('created_at', '<', now()->subMinutes(5))->limit(100)->get()
            ->each(fn ($w) => $gateway->supports($w) ? SendWithdrawalPayout::dispatch($w->id) : null);

        return self::SUCCESS;
    }
}
