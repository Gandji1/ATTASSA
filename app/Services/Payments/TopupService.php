<?php
namespace App\Services\Payments;

use App\Models\PaymentTransaction;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/** Recharge du portefeuille par un paiement réel : création chez le prestataire choisi, puis règlement idempotent. */
class TopupService
{
    public function __construct(private PaymentRouter $router) {}

    public function available(): bool
    {
        return $this->router->topupProviders() !== [];
    }

    /** @return list<array{key: string, label: string}> prestataires proposés à ce membre (le premier est le choix par défaut) */
    public function providersFor(?User $user): array
    {
        return $this->router->topupProviders($user);
    }

    /** Démarre une recharge et renvoie la transaction (avec l'adresse de la page de paiement). */
    public function start(User $user, float $amount, ?string $providerKey = null): PaymentTransaction
    {
        $proposes = array_column($this->router->topupProviders($user), 'key');
        abort_if($proposes === [], 503, 'Recharge indisponible : aucun prestataire de paiement n\'est configuré.');
        $key = $providerKey ?: $proposes[0];
        abort_unless(in_array($key, $proposes, true), 422, 'Ce moyen de recharge n\'est pas disponible.');
        $gateway = $this->router->topupGateway($key);

        $tx = PaymentTransaction::create([
            'user_id'   => $user->id,
            'provider'  => $key,
            'purpose'   => 'wallet_topup',
            // Lettres et chiffres seulement : certains prestataires refusent les caractères spéciaux.
            'reference' => 'TOP'.now()->format('YmdHis').Str::upper(Str::random(8)),
            'amount'    => $amount,
            'currency'  => config('monetization.currency'),
        ]);

        $notify = $key === 'cinetpay'
            ? route('webhooks.cinetpay', ['reference' => $tx->reference])
            : route('webhooks.provider', ['provider' => $key]);

        try {
            $url = $gateway->initialize($tx, $user, $notify, route('wallet.topup.return', ['reference' => $tx->reference]));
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
     *
     * @param string|null $providerRef identifiant de transaction rapporté par le client à son retour (KKiaPay) : seulement
     *                                 retenu s'il n'y en a pas encore, et de toute façon recontrôlé chez le prestataire
     */
    public function settle(PaymentTransaction $tx, ?string $providerRef = null): PaymentTransaction
    {
        if ($tx->credited_at || $tx->status === 'failed') {
            return $tx;
        }

        if ($providerRef && $tx->status === 'pending') {
            $tx->update(['provider_ref' => mb_substr($providerRef, 0, 100)]);
        }

        // L'appel réseau se fait hors transaction SQL pour ne pas garder un verrou pendant l'attente.
        $gateway = $this->router->topupGatewayConfigured($tx->provider)
            ?? throw new PaymentGatewayException('Le prestataire « '.ProviderCatalog::label($tx->provider).' » n\'est plus configuré : vérification impossible pour le moment.');
        $verdict = $gateway->verify($tx);

        return DB::transaction(function () use ($tx, $verdict) {
            $tx = PaymentTransaction::whereKey($tx->id)->lockForUpdate()->firstOrFail();

            if ($tx->credited_at || $tx->status === 'failed') {
                return $tx;   // un autre appel simultané a déjà réglé ce paiement
            }

            $tx->provider_status = $verdict['provider_status'] ?? null;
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

            Wallet::forUser($tx->user)->credit((float) $tx->amount, 'Recharge Attasa Pay ('.($tx->provider_method ?: ProviderCatalog::label($tx->provider)).')', 'TOPUP-'.$tx->reference);

            $tx->status      = 'succeeded';
            $tx->paid_at     = now();
            $tx->credited_at = now();
            $tx->save();

            return $tx;
        });
    }
}
