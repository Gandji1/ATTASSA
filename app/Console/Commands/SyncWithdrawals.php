<?php

namespace App\Console\Commands;

use App\Jobs\SendWithdrawalPayout;
use App\Models\WithdrawalRequest;
use App\Services\Payments\PaymentRouter;
use App\Services\Payments\PayoutException;
use App\Services\WithdrawalService;
use Illuminate\Console\Command;

/** Filet de sécurité : relit chez le prestataire le statut des retraits « en cours d'envoi » et relance les envois restés en attente. */
class SyncWithdrawals extends Command
{
    protected $signature = 'withdrawals:sync';
    protected $description = 'Vérifie chez les prestataires les retraits Mobile Money en cours et relance ceux qui attendent';

    public function handle(PaymentRouter $router, WithdrawalService $service): int
    {
        if (! $service->autoEnabled()) return self::SUCCESS;

        foreach (WithdrawalRequest::where('status', 'processing')->where('updated_at', '<', now()->subMinutes(2))->limit(100)->get() as $w) {
            // Retraits d'avant les passerelles multiples : toujours CinetPay
            $gateway = $router->payoutGateway($w->payout_provider ?: 'cinetpay');
            if (! $gateway || ! $gateway->configured()) continue;
            try {
                $r = $gateway->check($w);
                if ($r['status'] !== 'pending') $service->settleFromGateway($w, $r['status'], $r['transaction_id']);
            } catch (PayoutException $e) {
                $this->warn($w->reference.' : '.$e->getMessage());
            }
        }

        // Jamais tenté (tâche perdue) et sans erreur définitive : on relance
        WithdrawalRequest::where('status', 'pending')->whereNull('payout_attempted_at')->where('created_at', '<', now()->subMinutes(5))->limit(100)->get()
            ->each(fn ($w) => $router->payoutCandidates($w) !== [] ? SendWithdrawalPayout::dispatch($w->id) : null);

        return self::SUCCESS;
    }
}
