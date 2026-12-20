<?php
namespace App\Http\Controllers;

use App\Models\PaymentTransaction;
use App\Services\Payments\TopupService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class PaymentWebhookController extends Controller
{
    /**
     * Notification CinetPay (GET ou POST, appelée plusieurs fois pour un même paiement).
     * Son contenu n'est pas cru : il sert uniquement à savoir quel paiement vérifier.
     * Toujours répondre 200 pour que CinetPay cesse de la renvoyer.
     */
    public function cinetpay(Request $request, TopupService $topup)
    {
        $reference = (string) ($request->query('reference') ?: $request->input('cpm_trans_id'));
        $tx = $reference !== '' ? PaymentTransaction::where('reference', $reference)->where('provider', 'cinetpay')->first() : null;

        if (!$tx) {
            Log::warning('Notification CinetPay pour un paiement inconnu.', ['reference' => $reference]);
            return response('OK', 200);
        }

        try {
            $topup->settle($tx);
        } catch (\Throwable $e) {
            // Erreur chez CinetPay ou réseau : on répond 500 pour qu'il renvoie la notification plus tard.
            report($e);
            return response('Vérification impossible, réessayez.', 500);
        }

        return response('OK', 200);
    }

    /**
     * Notification CinetPay d'un TRANSFERT (retrait Mobile Money) : champs client_transaction_id + treatment_status.
     * On ne croit jamais la notification : le statut est relu chez CinetPay avant de verser ou de rembourser.
     */
    public function cinetpayTransfer(Request $request, \App\Services\Payments\CinetPayTransferGateway $gateway, \App\Services\WithdrawalService $withdrawals)
    {
        $ref = (string) ($request->input('client_transaction_id') ?: $request->query('client_transaction_id'));
        $w = $ref !== '' ? \App\Models\WithdrawalRequest::where('reference', $ref)->first() : null;
        if (! $w || ! $gateway->configured()) {
            Log::warning('Notification de transfert CinetPay inconnue.', ['reference' => $ref]);
            return response('OK', 200);
        }

        try {
            $r = $gateway->check($w);
            if ($r['status'] !== 'pending') $withdrawals->settleFromGateway($w, $r['status'], $r['transaction_id']);
        } catch (\Throwable $e) {
            report($e);
            return response('Vérification impossible, réessayez.', 500);   // CinetPay renverra la notification
        }

        return response('OK', 200);
    }
}
