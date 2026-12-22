<?php

namespace App\Services\Payments;

use App\Models\PaymentProvider;
use App\Models\PaymentTransaction;
use App\Models\User;
use App\Models\WithdrawalRequest;
use App\Services\Payments\Contracts\TopupGateway;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

/**
 * PayDunya (Sénégal, Côte d'Ivoire, Bénin, Togo, Mali, Burkina Faso, Cameroun) — encaissement « avec redirection ».
 *   1. POST checkout-invoice/create → adresse de la page de paiement + jeton de facture ;
 *   2. le statut réel est lu par GET checkout-invoice/confirm/{jeton} ;
 *   3. la notification (IPN) contient un « hash » = SHA-512 de la clé principale : on le contrôle, puis on relit le statut.
 */
class PayDunyaGateway implements TopupGateway
{
    public const KEY = 'paydunya';

    public function key(): string { return self::KEY; }

    public function configured(): bool
    {
        return filled(PaymentProvider::credential(self::KEY, 'master_key')) && filled(PaymentProvider::credential(self::KEY, 'private_key'))
            && filled(PaymentProvider::credential(self::KEY, 'token'));
    }

    /** Racine des API v1 (encaissement). */
    public static function base(): string
    {
        return PaymentProvider::modeOf(self::KEY) === 'sandbox' ? 'https://app.paydunya.com/sandbox-api/v1' : 'https://app.paydunya.com/api/v1';
    }

    public static function http(): PendingRequest
    {
        return Http::timeout(25)->acceptJson()->asJson()->withHeaders([
            'PAYDUNYA-MASTER-KEY'  => (string) PaymentProvider::credential(self::KEY, 'master_key'),
            'PAYDUNYA-PRIVATE-KEY' => (string) PaymentProvider::credential(self::KEY, 'private_key'),
            'PAYDUNYA-TOKEN'       => (string) PaymentProvider::credential(self::KEY, 'token'),
        ]);
    }

    public function initialize(PaymentTransaction $tx, User $user, string $notifyUrl, string $returnUrl): string
    {
        $r = self::http()->post(self::base().'/checkout-invoice/create', [
            'invoice' => [
                'total_amount' => (int) round((float) $tx->amount),
                'description'  => 'Recharge Attasa Pay',
                'customer'     => array_filter(['name' => trim(($user->first_name ?? '').' '.($user->last_name ?? '')) ?: null, 'email' => $user->email]),
            ],
            'store'       => ['name' => config('app.name', 'Attasa')],
            'custom_data' => ['reference' => $tx->reference],
            'actions'     => ['cancel_url' => $returnUrl, 'return_url' => $returnUrl, 'callback_url' => $notifyUrl],
        ]);
        $j = (array) $r->json();
        if (! $r->successful() || ($j['response_code'] ?? null) !== '00' || empty($j['token']) || ! filter_var($j['response_text'] ?? '', FILTER_VALIDATE_URL)) {
            throw new PaymentGatewayException('PayDunya a refusé la demande : '.Json::error($j, $r->status()));
        }

        $tx->update(['provider_ref' => $j['token']]);

        return $j['response_text'];
    }

    public function verify(PaymentTransaction $tx): array
    {
        if (! $tx->provider_ref) {
            return ['status' => 'pending', 'amount' => null, 'currency' => null, 'method' => null, 'raw' => [], 'provider_status' => 'NO_REMOTE_ID'];
        }

        $r = self::http()->get(self::base().'/checkout-invoice/confirm/'.rawurlencode($tx->provider_ref));
        $j = (array) $r->json();
        if ($r->serverError() || ! is_array($r->json())) {
            throw new PaymentGatewayException('Vérification PayDunya impossible : '.Json::error($j, $r->status()));
        }
        // Facture inconnue ou clés refusées : on ne crédite rien (en attente)
        if (($j['response_code'] ?? '') !== '00') {
            return ['status' => 'pending', 'amount' => null, 'currency' => null, 'method' => null, 'raw' => $j, 'provider_status' => 'NOT_FOUND'];
        }

        $statut = strtolower((string) ($j['status'] ?? ''));
        $verdict = match ($statut) {
            'completed' => 'succeeded',
            'cancelled', 'canceled', 'failed' => 'failed',
            default => 'pending',
        };

        $ref = $j['custom_data']['reference'] ?? null;
        if ($verdict === 'succeeded' && $ref !== null && $ref !== $tx->reference) {
            $verdict = 'failed';
            $statut = 'REFERENCE_MISMATCH';
        }

        return [
            'status'          => $verdict,
            'amount'          => isset($j['invoice']['total_amount']) ? (float) $j['invoice']['total_amount'] : null,
            'currency'        => null,   // PayDunya facture en XOF (FCFA)
            'method'          => 'PayDunya',
            'raw'             => $j,
            'provider_status' => $statut ?: null,
        ];
    }

    public function testConnection(): array
    {
        if (! $this->configured()) return ['ok' => false, 'message' => 'Clé principale, clé privée et token PayDunya requis.'];
        try {
            $r = self::http()->get(self::base().'/checkout-invoice/confirm/test_connexion_attasa');
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => 'PayDunya injoignable : '.$e->getMessage()];
        }
        $j = (array) $r->json();
        $texte = strtolower((string) ($j['response_text'] ?? ''));
        if (in_array($r->status(), [401, 403], true) || str_contains($texte, 'unauthor') || str_contains($texte, 'invalid') && str_contains($texte, 'key')) {
            return ['ok' => false, 'message' => 'Clés refusées par PayDunya : '.($j['response_text'] ?? 'accès refusé').' (mode '.PaymentProvider::modeOf(self::KEY).').'];
        }
        if ($r->serverError()) return ['ok' => false, 'message' => 'PayDunya indisponible (HTTP '.$r->status().').'];

        return ['ok' => true, 'message' => 'Clés acceptées par PayDunya (mode '.PaymentProvider::modeOf(self::KEY).').'];
    }

    /**
     * IPN : paiement (data.invoice.token) ou envoi d'argent (token du déboursement). Le « hash » doit valoir SHA-512(clé principale).
     */
    public function handleWebhook(Request $request): ?Model
    {
        $master = (string) PaymentProvider::credential(self::KEY, 'master_key');
        $data = (array) ($request->input('data') ?? $request->all());
        $hash = (string) ($data['hash'] ?? $request->input('hash', ''));
        if ($master === '' || $hash === '' || ! hash_equals(hash('sha512', $master), $hash)) {
            throw new InvalidWebhookException('Hash PayDunya invalide.');
        }

        $invoice = $data['invoice']['token'] ?? null;
        if ($invoice) {
            return PaymentTransaction::where('provider', self::KEY)->where('provider_ref', (string) $invoice)->first();
        }
        $token = (string) ($data['token'] ?? '');

        return $token !== '' ? WithdrawalRequest::where('payout_provider', self::KEY)->where('payout_reference', $token)->first() : null;
    }
}
