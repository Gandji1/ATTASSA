<?php

namespace App\Services\Payments;

use App\Models\PaymentProvider;
use App\Models\PaymentTransaction;
use App\Models\User;
use App\Services\Payments\Contracts\TopupGateway;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

/**
 * KKiaPay (Bénin, Côte d'Ivoire, Togo, Sénégal, Niger ; Mobile Money et cartes) — ENCAISSEMENT seulement :
 * KKiaPay n'a pas d'API publique d'envoi d'argent vers les membres (ses reversements vont au compte du marchand).
 *   1. le membre ouvre notre page /wallet/topup/pay/{référence} qui affiche le widget KKiaPay (clé publique) ;
 *   2. au succès, le navigateur revient avec l'identifiant de transaction KKiaPay ;
 *   3. le serveur relit la transaction chez KKiaPay (clés privée + secrète) : statut, montant ET partnerId = notre référence ;
 *   4. une transaction KKiaPay ne peut servir qu'à UN paiement Attasa.
 * Notification : en-tête x-kkiapay-secret = « secret de hachage » saisi dans le tableau de bord KKiaPay.
 */
class KkiapayGateway implements TopupGateway
{
    public const KEY = 'kkiapay';

    public function key(): string { return self::KEY; }

    public function configured(): bool
    {
        return filled(PaymentProvider::credential(self::KEY, 'public_key')) && filled(PaymentProvider::credential(self::KEY, 'private_key'))
            && filled(PaymentProvider::credential(self::KEY, 'secret'));
    }

    public static function sandbox(): bool { return PaymentProvider::modeOf(self::KEY) === 'sandbox'; }

    private function baseUrl(): string
    {
        return self::sandbox() ? 'https://api-sandbox.kkiapay.me' : 'https://api.kkiapay.me';
    }

    /** Pas de page hébergée : on renvoie notre page qui ouvre le widget. */
    public function initialize(PaymentTransaction $tx, User $user, string $notifyUrl, string $returnUrl): string
    {
        return route('wallet.topup.pay', ['reference' => $tx->reference]);
    }

    /** Données de la page du widget (clé publique uniquement). */
    public function widgetConfig(PaymentTransaction $tx, User $user, string $returnUrl): array
    {
        return [
            'amount'    => (int) round((float) $tx->amount),
            'key'       => (string) PaymentProvider::credential(self::KEY, 'public_key'),
            'sandbox'   => self::sandbox(),
            'partnerId' => $tx->reference,
            'name'      => trim(($user->first_name ?? '').' '.($user->last_name ?? '')),
            'phone'     => preg_replace('/\D+/', '', (string) $user->phone),
            'theme'     => '#1877f2',
            'return'    => $returnUrl,
        ];
    }

    public function verify(PaymentTransaction $tx): array
    {
        $id = $tx->provider_ref;
        if (! $id) {
            return ['status' => 'pending', 'amount' => null, 'currency' => null, 'method' => null, 'raw' => [], 'provider_status' => 'NO_REMOTE_ID'];
        }

        $r = $this->call($id);
        if ($r->status() === 404 || ($r->status() >= 400 && $r->status() < 500 && $r->status() !== 429)) {
            // Identifiant inconnu de KKiaPay : le paiement n'existe pas (ou pas encore)
            return ['status' => 'pending', 'amount' => null, 'currency' => null, 'method' => null, 'raw' => (array) $r->json(), 'provider_status' => 'UNKNOWN_TRANSACTION'];
        }
        if (! $r->successful()) {
            throw new PaymentGatewayException('Vérification KKiaPay impossible : '.Json::error($r->json(), $r->status()));
        }
        $t = (array) $r->json();
        $statut = strtoupper((string) ($t['status'] ?? ''));

        $verdict = match ($statut) {
            'SUCCESS', 'SUCCESSFUL', 'COMPLETED' => 'succeeded',
            'FAILED', 'ERROR', 'CANCELED', 'CANCELLED' => 'failed',
            default => 'pending',
        };

        // La transaction KKiaPay doit porter NOTRE référence (partnerId) et ne pas avoir déjà servi à un autre paiement
        if ($verdict === 'succeeded') {
            $deja = PaymentTransaction::where('provider', self::KEY)->where('provider_ref', $id)->where('id', '!=', $tx->id)->exists();
            if (($t['partnerId'] ?? null) !== $tx->reference || $deja) {
                $verdict = 'failed';
                $statut = 'REFERENCE_MISMATCH';
            }
        }

        return [
            'status'          => $verdict,
            'amount'          => isset($t['amount']) ? (float) $t['amount'] : null,
            'currency'        => null,   // KKiaPay ne traite que le XOF
            'method'          => $t['source'] ?? ($t['source_common_name'] ?? null),
            'raw'             => $t,
            'provider_status' => $statut ?: null,
        ];
    }

    private function call(string $transactionId): \Illuminate\Http\Client\Response
    {
        return Http::timeout(20)->acceptJson()->asJson()->withHeaders([
            'x-api-key'     => (string) PaymentProvider::credential(self::KEY, 'public_key'),
            'x-private-key' => (string) PaymentProvider::credential(self::KEY, 'private_key'),
            'x-secret-key'  => (string) PaymentProvider::credential(self::KEY, 'secret'),
        ])->post($this->baseUrl().'/api/v1/transactions/status', ['transactionId' => $transactionId]);
    }

    public function testConnection(): array
    {
        if (! $this->configured()) return ['ok' => false, 'message' => 'Clé publique, clé privée et clé secrète KKiaPay requises.'];
        try {
            $r = $this->call('TESTCONNEXION');
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => 'KKiaPay injoignable : '.$e->getMessage()];
        }
        if (in_array($r->status(), [401, 403], true)) return ['ok' => false, 'message' => 'Clés refusées par KKiaPay (vérifiez le mode test/live et les trois clés).'];
        if ($r->serverError()) return ['ok' => false, 'message' => 'KKiaPay indisponible (HTTP '.$r->status().').'];

        return ['ok' => true, 'message' => 'Clés acceptées par KKiaPay (mode '.PaymentProvider::modeOf(self::KEY).'). Faites un paiement test de 100 XOF en bac à sable avant de passer en live.'];
    }

    public function handleWebhook(Request $request): ?Model
    {
        $secret = PaymentProvider::credential(self::KEY, 'webhook_secret');
        if ($secret && ! hash_equals($secret, (string) $request->header('x-kkiapay-secret'))) {
            throw new InvalidWebhookException('Secret de notification KKiaPay invalide.');
        }

        $reference = (string) $request->input('partnerId');
        $tx = $reference !== '' ? PaymentTransaction::where('provider', self::KEY)->where('reference', $reference)->first() : null;

        // L'identifiant de transaction d'une notification n'est retenu que si elle est authentifiée (secret saisi)
        $tid = (string) $request->input('transactionId');
        if ($tx && $secret && $tid !== '' && $tx->status === 'pending' && ! $tx->provider_ref) {
            $tx->update(['provider_ref' => $tid]);
        }

        return $tx;
    }
}
