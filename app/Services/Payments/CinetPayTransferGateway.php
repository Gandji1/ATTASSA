<?php

namespace App\Services\Payments;

use App\Models\PaymentProvider;
use App\Models\WithdrawalRequest;
use App\Services\Payments\Contracts\PayoutGateway;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Envoi d'argent vers un compte Mobile Money par l'API « Transfert » de CinetPay :
 *   1. connexion (clé API + mot de passe du service de transfert) → jeton valable quelques minutes ;
 *   2. ajout du bénéficiaire dans les contacts CinetPay (obligatoire avant tout envoi) ;
 *   3. envoi (identifiant client = référence du retrait, donc jamais deux envois pour un même retrait) ;
 *   4. le statut final vient de la NOTIFICATION puis, toujours, d'une VÉRIFICATION faite par le serveur
 *      (on ne croit jamais ce que dit une notification reçue).
 * Le solde de transfert du compte CinetPay doit être approvisionné : sinon l'envoi échoue et le retrait reste à traiter à la main.
 */
class CinetPayTransferGateway implements PayoutGateway
{
    public function key(): string { return 'cinetpay'; }

    /** Indicatifs pays pris en charge (du plus long au plus court au moment de la recherche). */
    private const PREFIXES = ['225', '221', '223', '226', '227', '228', '229', '224', '237', '241', '242', '243'];

    public function configured(): bool
    {
        return filled(PaymentProvider::credential('cinetpay', 'api_key')) && filled(PaymentProvider::credential('cinetpay', 'transfer_password'));
    }

    /** Découpe « +2290197441542 » en [indicatif, numéro local], ou null si le pays n'est pas pris en charge. */
    public static function splitPhone(?string $phone): ?array
    {
        $digits = preg_replace('/\D+/', '', (string) $phone);
        if ($digits === '' || strlen($digits) < 8) return null;
        $prefixes = self::PREFIXES;
        usort($prefixes, fn ($a, $b) => strlen($b) <=> strlen($a));
        foreach ($prefixes as $p) {
            if (str_starts_with($digits, $p) && strlen($digits) - strlen($p) >= 8) {
                return [$p, substr($digits, strlen($p))];
            }
        }
        return null;
    }

    /** Un retrait peut-il partir automatiquement ? (Mobile Money, numéro d'un pays pris en charge, montant multiple de 5.) */
    public function supports(WithdrawalRequest $w): bool
    {
        $d = (array) $w->destination;
        return ($d['type'] ?? null) === 'mobile_money' && self::splitPhone($d['phone'] ?? null) !== null
            && ((int) round((float) $w->net_amount)) % 5 === 0 && (float) $w->net_amount > 0;
    }

    /** @return array{transaction_id: ?string, status: string} status : paid | failed | pending */
    public function send(WithdrawalRequest $w): array
    {
        $d = (array) $w->destination;
        [$prefix, $local] = self::splitPhone($d['phone'] ?? null) ?? throw new PayoutException('Numéro Mobile Money non pris en charge pour l\'envoi automatique.');
        $token = $this->token();
        $nom = trim((string) ($w->user->first_name ?? '')) ?: 'Membre';
        $prenom = trim((string) ($w->user->last_name ?? '')) ?: 'Attasa';

        // Bénéficiaire : « déjà dans les contacts » (code 726) est un succès
        $contact = $this->call('post', '/transfer/contact', ['token' => $token, 'lang' => 'fr'], ['data' => json_encode([[
            'prefix' => $prefix, 'phone' => $local, 'name' => $nom, 'surname' => $prenom,
            'email' => $w->user->email ?: 'membre'.$w->user_id.'@attasabook.com',
        ]])]);
        $c = $this->first($contact);
        $codeContact = (int) ($c['code'] ?? $contact['code'] ?? -1);
        if (! in_array($codeContact, [0, 726], true)) {
            throw new PayoutException('Bénéficiaire refusé par CinetPay : '.($c['status'] ?? $contact['message'] ?? 'réponse invalide').' ('.$codeContact.')');
        }

        $envoi = $this->call('post', '/transfer/money/send/contact', ['token' => $token, 'lang' => 'fr'], ['data' => json_encode([[
            'prefix' => $prefix, 'phone' => $local, 'amount' => (int) round((float) $w->net_amount),
            'client_transaction_id' => $w->reference,
            'notify_url' => route('webhooks.cinetpay.transfer'),
        ]])]);
        $e = $this->first($envoi);
        $code = (int) ($e['code'] ?? $envoi['code'] ?? -1);
        if ($code !== 0) {
            throw new PayoutException('Envoi refusé par CinetPay : '.($e['status'] ?? $envoi['message'] ?? 'réponse invalide').' ('.$code.')', retryable: false);
        }

        return ['transaction_id' => $e['transaction_id'] ?? null, 'status' => self::normalize($e['treatment_status'] ?? 'PENDING')];
    }

    /** Statut réel d'un envoi, lu chez CinetPay. @return array{status: string, transaction_id: ?string} */
    public function check(WithdrawalRequest $w): array
    {
        $r = $this->call('get', '/transfer/check/money', ['token' => $this->token(), 'client_transaction_id' => $w->reference, 'lang' => 'fr']);
        $e = $this->first($r);
        if (! $e) throw new PayoutException('Vérification impossible : '.($r['message'] ?? 'réponse vide'), retryable: true);

        return ['status' => self::normalize($e['treatment_status'] ?? 'PENDING'), 'transaction_id' => $e['transaction_id'] ?? null];
    }

    /** Statuts CinetPay → paid | failed | pending. */
    public static function normalize(?string $s): string
    {
        return match (strtoupper(trim((string) $s))) {
            'VAL', 'VALIDATED', 'SUCCESS', 'PAID' => 'paid',
            'REJ', 'REC', 'REJECTED', 'FAILED', 'FAIL', 'ERROR', 'CANCELED', 'CANCELLED' => 'failed',
            default => 'pending',
        };
    }

    private function token(): string
    {
        return Cache::remember('cinetpay:transfer:token', now()->addMinutes(4), function () {
            $r = $this->call('post', '/auth/login', [], [
                'apikey' => PaymentProvider::credential('cinetpay', 'api_key'), 'password' => PaymentProvider::credential('cinetpay', 'transfer_password'),
            ]);
            $token = $r['data']['token'] ?? null;
            if ((int) ($r['code'] ?? -1) !== 0 || ! $token) {
                throw new PayoutException('Connexion au service de transfert CinetPay refusée : '.($r['message'] ?? 'réponse invalide'));
            }
            return $token;
        });
    }

    /** @return array<string, mixed> */
    private function call(string $method, string $path, array $query = [], array $form = []): array
    {
        try {
            $http = Http::timeout(25)->acceptJson();
            $url = rtrim((string) config('services.cinetpay.transfer.base_url'), '/').$path;
            $res = $method === 'get' ? $http->get($url, $query) : $http->asForm()->post($url.($query ? '?'.http_build_query($query) : ''), $form);
        } catch (\Illuminate\Http\Client\ConnectionException $e) {
            throw new PayoutException('CinetPay injoignable : '.$e->getMessage(), retryable: true);
        }
        if ($res->serverError()) throw new PayoutException('CinetPay indisponible (HTTP '.$res->status().').', retryable: true);

        return $res->json() ?? [];
    }

    /** Premier élément « objet » d'une réponse CinetPay (data peut être imbriqué : [[{...}]] ou [{...}]). */
    private function first(array $r): array
    {
        $d = $r['data'] ?? null;
        while (is_array($d) && isset($d[0]) && is_array($d[0])) $d = $d[0];

        return is_array($d) && ! array_is_list($d) ? $d : [];
    }
}
