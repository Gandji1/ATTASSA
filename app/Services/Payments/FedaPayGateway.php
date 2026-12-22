<?php

namespace App\Services\Payments;

use App\Models\PaymentProvider;
use App\Models\PaymentTransaction;
use App\Models\User;
use App\Models\WithdrawalRequest;
use App\Services\Payments\Contracts\TopupGateway;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Database\Eloquent\Model;

/**
 * FedaPay (Bénin, Togo, Côte d'Ivoire, Niger, Sénégal + cartes Visa/Mastercard).
 *   1. POST /transactions puis POST /transactions/{id}/token → adresse de la page de paiement ;
 *   2. le statut réel est lu par GET /transactions/{id} (le retour du client et les notifications ne sont JAMAIS crus) ;
 *   3. les notifications portent l'en-tête X-FEDAPAY-SIGNATURE (« t=horodatage,s=HMAC-SHA256(t.corps) ») signé avec
 *      le secret du webhook saisi dans l'administration.
 */
class FedaPayGateway implements TopupGateway
{
    public const KEY = 'fedapay';

    public function key(): string { return self::KEY; }

    public function configured(): bool
    {
        return filled(PaymentProvider::credential(self::KEY, 'secret_key'));
    }

    public static function baseUrl(): string
    {
        return PaymentProvider::modeOf(self::KEY) === 'sandbox' ? 'https://sandbox-api.fedapay.com/v1' : 'https://api.fedapay.com/v1';
    }

    public static function http(): PendingRequest
    {
        return Http::withToken((string) PaymentProvider::credential(self::KEY, 'secret_key'))->acceptJson()->asJson()->timeout(20);
    }

    public function initialize(PaymentTransaction $tx, User $user, string $notifyUrl, string $returnUrl): string
    {
        $customer = array_filter(['firstname' => $user->first_name ?: 'Membre', 'lastname' => $user->last_name ?: 'Attasa']);
        if ($p = PhoneCountry::split($user->phone)) {
            $customer['phone_number'] = ['number' => '+'.$p['dial'].$p['local'], 'country' => strtolower($p['iso'])];
        }

        $r = self::http()->post(self::baseUrl().'/transactions', [
            'description'        => 'Recharge Attasa Pay',
            'amount'             => (int) round((float) $tx->amount),
            'currency'           => ['iso' => $tx->currency],
            'callback_url'       => $returnUrl,
            'merchant_reference' => $tx->reference,
            'custom_metadata'    => ['reference' => $tx->reference, 'user_id' => $user->id],
            'customer'           => $customer,
        ]);
        $t = Json::object($r->json(), 'transaction');
        if ($r->status() === 401 || $r->status() === 403) {
            // Clé refusée : l'administrateur voit la raison probable sur la page « Passerelles de paiement » sans attendre un test
            $hint = self::authHint();
            PaymentProvider::where('key', self::KEY)->update(['last_test_at' => now(), 'last_test_ok' => false, 'last_test_message' => $hint]);
            PaymentProvider::flush();
            throw new PaymentGatewayException('FedaPay a refusé la clé : '.$hint);
        }
        if (! $r->successful() || empty($t['id'])) {
            throw new PaymentGatewayException('FedaPay a refusé la demande : '.Json::error($r->json(), $r->status()));
        }

        $tok = self::http()->post(self::baseUrl().'/transactions/'.$t['id'].'/token');
        $url = $tok->json('url');
        if (! $tok->successful() || ! $url) {
            throw new PaymentGatewayException('FedaPay n\'a pas fourni la page de paiement : '.Json::error($tok->json(), $tok->status()));
        }

        $tx->update(['provider_ref' => (string) $t['id']]);

        return $url;
    }

    public function verify(PaymentTransaction $tx): array
    {
        if (! $tx->provider_ref) {
            return ['status' => 'pending', 'amount' => null, 'currency' => null, 'method' => null, 'raw' => [], 'provider_status' => 'NO_REMOTE_ID'];
        }

        $r = self::http()->get(self::baseUrl().'/transactions/'.$tx->provider_ref);
        if (! $r->successful()) {
            throw new PaymentGatewayException('Vérification FedaPay impossible : '.Json::error($r->json(), $r->status()));
        }
        $t = Json::object($r->json(), 'transaction');
        $statut = strtolower((string) ($t['status'] ?? ''));

        $verdict = match ($statut) {
            'approved', 'transferred' => 'succeeded',
            'declined', 'canceled', 'cancelled', 'refunded', 'expired' => 'failed',
            default => 'pending',
        };

        // La transaction lue doit être celle de CE paiement
        $ref = $t['merchant_reference'] ?? ($t['custom_metadata']['reference'] ?? null);
        if ($verdict === 'succeeded' && $ref !== null && $ref !== $tx->reference) {
            $verdict = 'failed';
            $statut = 'REFERENCE_MISMATCH';
        }

        return [
            'status'          => $verdict,
            'amount'          => isset($t['amount']) ? (float) $t['amount'] : null,
            'currency'        => $t['currency']['iso'] ?? null,
            'method'          => $t['mode'] ?? null,
            'raw'             => $t,
            'provider_status' => $statut ?: null,
        ];
    }

    /**
     * Pourquoi FedaPay refuse la clé : on compare le TYPE de la clé saisie (sk_live_, sk_sandbox_, pk_… : jamais sa valeur) au mode choisi.
     */
    public static function authHint(): string
    {
        $key = trim((string) PaymentProvider::credential(self::KEY, 'secret_key'));
        $mode = PaymentProvider::modeOf(self::KEY);
        $base = 'Clé refusée par FedaPay (erreur d\'authentification). ';
        if (str_starts_with($key, 'pk_')) return $base.'Vous avez saisi la clé PUBLIQUE (pk_…) : il faut la clé SECRÈTE (sk_live_… ou sk_sandbox_…).';
        if (str_starts_with($key, 'sk_sandbox_') && $mode === 'live') return $base.'C\'est une clé d\'essai (sk_sandbox_…) mais le mode est « Production (live) » : passez le mode sur « Essais (sandbox) », ou saisissez la clé sk_live_….';
        if (str_starts_with($key, 'sk_live_') && $mode === 'sandbox') return $base.'C\'est une clé de production (sk_live_…) mais le mode est « Essais (sandbox) » : passez le mode sur « Production (live) ».';
        if (! str_starts_with($key, 'sk_')) return $base.'La clé ne commence pas par sk_live_ ou sk_sandbox_ : recopiez la « Clé secrète » depuis FedaPay → Paramètres → Clés API, sans espace.';
        return $base.'La clé a la bonne forme mais FedaPay la rejette : vérifiez qu\'elle est complète, qu\'elle n\'a pas été régénérée depuis, et que le compte FedaPay est activé (compte entreprise validé pour la production).';
    }

    public function testConnection(): array
    {
        if (! $this->configured()) return ['ok' => false, 'message' => 'Clé secrète FedaPay manquante.'];
        try {
            $r = self::http()->get(self::baseUrl().'/balances');
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => 'FedaPay injoignable : '.$e->getMessage()];
        }
        if ($r->status() === 401 || $r->status() === 403) return ['ok' => false, 'message' => $this->authHint()];
        if (! $r->successful()) return ['ok' => false, 'message' => 'FedaPay a répondu : '.Json::error($r->json(), $r->status())];

        $soldes = array_map(fn ($b) => number_format((float) ($b['amount'] ?? 0), 0, ',', ' ').' XOF', Json::list($r->json(), 'balance'));

        return ['ok' => true, 'message' => 'Connexion réussie (mode '.PaymentProvider::modeOf(self::KEY).')'.($soldes ? ', solde : '.implode(' / ', $soldes) : '').'.'];
    }

    /**
     * Notification FedaPay : signature vérifiée si le secret du webhook est saisi, puis on retrouve le paiement
     * (transaction.*) ou le retrait (payout.*) concerné. Le statut, lui, est relu chez FedaPay.
     */
    public function handleWebhook(Request $request): ?Model
    {
        $secret = PaymentProvider::credential(self::KEY, 'webhook_secret');
        if ($secret) {
            self::assertSignature($request->getContent(), (string) $request->header('X-FEDAPAY-SIGNATURE'), $secret);
        }

        $e = $request->json()->all() ?: $request->all();
        $name = (string) ($e['name'] ?? '');
        $entity = (array) ($e['entity'] ?? []);
        $id = $entity['id'] ?? ($e['object_id'] ?? null);
        if ($id === null) return null;

        if (str_starts_with($name, 'transaction.') || str_contains((string) ($entity['klass'] ?? ''), 'transaction')) {
            return PaymentTransaction::where('provider', self::KEY)->where('provider_ref', (string) $id)->first();
        }
        if (str_starts_with($name, 'payout.') || str_contains((string) ($entity['klass'] ?? ''), 'payout')) {
            return WithdrawalRequest::where('payout_provider', self::KEY)->where('payout_reference', (string) $id)->first();
        }

        return null;
    }

    /** En-tête « t=1700000000,s=abc… » : HMAC-SHA256 de « t.corps » avec le secret du webhook ; horodatage de moins de 10 minutes. */
    public static function assertSignature(string $payload, string $header, string $secret, int $tolerance = 600): void
    {
        $t = null; $sigs = [];
        foreach (explode(',', $header) as $part) {
            [$k, $v] = array_pad(explode('=', trim($part), 2), 2, '');
            if ($k === 't' && ctype_digit($v)) $t = (int) $v;
            if ($k === 's') $sigs[] = $v;
        }
        if ($t === null || ! $sigs) throw new InvalidWebhookException('En-tête de signature FedaPay absent ou illisible.');

        $attendue = hash_hmac('sha256', $t.'.'.$payload, $secret);
        foreach ($sigs as $s) {
            if (hash_equals($attendue, $s)) {
                if (abs(time() - $t) > $tolerance) throw new InvalidWebhookException('Horodatage de la notification hors tolérance.');
                return;
            }
        }
        throw new InvalidWebhookException('Signature FedaPay invalide.');
    }
}
