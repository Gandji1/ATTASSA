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
}
