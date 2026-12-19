<?php
namespace App\Services\Payments;

use App\Models\PaymentTransaction;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/** Recharge du portefeuille par un paiement réel : création, puis règlement idempotent. */
class TopupService
{
    public function __construct(private CinetPayGateway $gateway) {}

    public function available(): bool
    {
        return $this->gateway->configured();
    }

    /** Démarre une recharge et renvoie la transaction (avec l'adresse de la page de paiement). */
    public function start(User $user, float $amount): PaymentTransaction
    {
        $tx = PaymentTransaction::create([
            'user_id'   => $user->id,
            'provider'  => 'cinetpay',
            'purpose'   => 'wallet_topup',
            // Lettres et chiffres seulement : CinetPay refuse certains caractères spéciaux.
            'reference' => 'TOP'.now()->format('YmdHis').Str::upper(Str::random(8)),
            'amount'    => $amount,
            'currency'  => config('monetization.currency'),
        ]);

        try {
            $url = $this->gateway->initialize(
                $tx, $user,
                route('webhooks.cinetpay', ['reference' => $tx->reference]),
                route('wallet.topup.return', ['reference' => $tx->reference]),
            );
        } catch (\Throwable $e) {
            $tx->update(['status' => 'failed', 'provider_status' => 'INIT_ERROR', 'provider_data' => ['error' => $e->getMessage()]]);
            throw $e;
        }

        $tx->update(['payment_url' => $url]);
        return $tx;
    }

    /**
     * Interroge le prestataire et crédite le portefeuille si, et seulement si, le paiement est confirmé,
     * pour le bon montant, et pas déjà crédité. Peut être appelé plusieurs fois (notification reçue
     * en double, retour du client en même temps) sans jamais créditer deux fois.
     */
    public function settle(PaymentTransaction $tx): PaymentTransaction
    {
        if ($tx->credited_at || $tx->status === 'failed') {
            return $tx;
        }

        // L'appel réseau se fait hors transaction SQL pour ne pas garder un verrou pendant l'attente.
        $verdict = $this->gateway->check($tx->reference);

        return DB::transaction(function () use ($tx, $verdict) {
            $tx = PaymentTransaction::whereKey($tx->id)->lockForUpdate()->firstOrFail();

            if ($tx->credited_at || $tx->status === 'failed') {
                return $tx;   // un autre appel simultané a déjà réglé ce paiement
            }

            $tx->provider_status = $verdict['raw']['data']['status'] ?? ($verdict['raw']['message'] ?? null);
            $tx->provider_method = $verdict['method'];
            $tx->provider_data   = $verdict['raw'];

            if ($verdict['status'] === 'failed') {
                $tx->status = 'failed';
                $tx->save();
                return $tx;
            }

            if ($verdict['status'] !== 'succeeded') {
                $tx->save();
                return $tx;
            }

            // Le montant confirmé doit être celui demandé : jamais créditer une autre somme.
            $montantOk = $verdict['amount'] !== null && abs($verdict['amount'] - (float) $tx->amount) < 0.01
                && ($verdict['currency'] === null || $verdict['currency'] === $tx->currency);

            if (!$montantOk) {
                Log::error('Recharge refusée : montant confirmé différent du montant demandé.', [
                    'reference' => $tx->reference, 'demande' => (string) $tx->amount, 'confirme' => $verdict['amount'],
                ]);
                $tx->status = 'failed';
                $tx->provider_status = 'AMOUNT_MISMATCH';
                $tx->save();
                return $tx;
            }

            Wallet::forUser($tx->user)->credit((float) $tx->amount, 'Recharge Attasa Pay ('.($tx->provider_method ?: 'CinetPay').')', 'TOPUP-'.$tx->reference);

            $tx->status      = 'succeeded';
            $tx->paid_at     = now();
            $tx->credited_at = now();
            $tx->save();

            return $tx;
        });
    }
}
