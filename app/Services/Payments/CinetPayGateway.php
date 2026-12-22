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
 * Passerelle CinetPay (API « checkout » v2) : Mobile Money et cartes.
 *
 * Principe de sécurité : on ne croit jamais ce que dit la notification reçue.
 * Le statut et le montant d'un paiement viennent uniquement de l'appel
 * « vérification » fait par le serveur à CinetPay (check()).
 */
class CinetPayGateway implements TopupGateway
{
    public function key(): string { return 'cinetpay'; }

    public function configured(): bool
    {
        return filled(PaymentProvider::credential('cinetpay', 'api_key')) && filled(PaymentProvider::credential('cinetpay', 'site_id'));
    }

    /** Crée le paiement chez CinetPay et renvoie l'adresse de la page de paiement. */
    public function initialize(PaymentTransaction $tx, User $user, string $notifyUrl, string $returnUrl): string
    {
        $reponse = Http::timeout(20)->acceptJson()->asJson()
            ->post($this->url('/payment'), [
                'apikey'         => PaymentProvider::credential('cinetpay', 'api_key'),
                'site_id'        => PaymentProvider::credential('cinetpay', 'site_id'),
                'transaction_id' => $tx->reference,
                'amount'         => (int) round((float) $tx->amount),
                'currency'       => $tx->currency,
                'description'    => 'Recharge Attasa Pay',
                'notify_url'     => $notifyUrl,
                'return_url'     => $returnUrl,
                'channels'       => config('services.cinetpay.channels', 'ALL'),
                'lang'           => 'fr',
                'metadata'       => (string) $user->id,
                // Champs exigés par CinetPay pour le paiement par carte.
                'customer_id'           => (string) $user->id,
                'customer_name'         => $user->first_name ?: 'Membre',
                'customer_surname'      => $user->last_name ?: 'Attasa',
                'customer_email'        => $user->email ?: 'membre'.$user->id.'@attasabook.com',
                'customer_phone_number' => $user->phone ?: '+2250000000000',
                'customer_address'      => $user->current_city ?: 'Abidjan',
                'customer_city'         => $user->current_city ?: 'Abidjan',
                'customer_country'      => 'CI',
                'customer_state'        => 'CI',
                'customer_zip_code'     => '00225',
            ]);

        $corps = $reponse->json() ?? [];
        $url   = $corps['data']['payment_url'] ?? null;

        if (!$reponse->successful() || ($corps['code'] ?? null) !== '201' || !$url) {
            throw new PaymentGatewayException(
                'CinetPay a refusé la demande : '.($corps['description'] ?? $corps['message'] ?? 'réponse invalide')
            );
        }

        return $url;
    }

    /**
     * Interroge CinetPay sur l'état réel d'un paiement.
     *
     * @return array{status: string, amount: ?float, currency: ?string, method: ?string, raw: array}
     *         status : succeeded | failed | pending
     */
    public function verify(PaymentTransaction $tx): array
    {
        $v = $this->check($tx->reference);
        $v['provider_status'] = $v['raw']['data']['status'] ?? ($v['raw']['message'] ?? null);

        return $v;
    }

    public function check(string $reference): array
    {
        $reponse = Http::timeout(20)->acceptJson()->asJson()
            ->post($this->url('/payment/check'), [
                'apikey'         => PaymentProvider::credential('cinetpay', 'api_key'),
                'site_id'        => PaymentProvider::credential('cinetpay', 'site_id'),
                'transaction_id' => $reference,
            ]);

        $corps = $reponse->json();
        if (!is_array($corps)) {
            throw new PaymentGatewayException('Réponse illisible de CinetPay (HTTP '.$reponse->status().').');
        }

        $code   = (string) ($corps['code'] ?? '');
        $statut = strtoupper((string) ($corps['data']['status'] ?? ''));

        $resultat = match (true) {
            $code === '00' && $statut === 'ACCEPTED' => 'succeeded',
            $code === '627', $code === '600', $statut === 'REFUSED' => 'failed',
            default => 'pending',   // en attente du client (662), transaction inconnue (625)...
        };

        return [
            'status'   => $resultat,
            'amount'   => isset($corps['data']['amount']) ? (float) $corps['data']['amount'] : null,
            'currency' => $corps['data']['currency'] ?? null,
            'method'   => $corps['data']['payment_method'] ?? null,
            'raw'      => $corps,
        ];
    }

    public function testConnection(): array
    {
        if (! $this->configured()) return ['ok' => false, 'message' => 'Clé API et identifiant du site CinetPay requis.'];
        try {
            $r = $this->check('TESTCONNEXION'.now()->timestamp);
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => 'CinetPay injoignable : '.$e->getMessage()];
        }
        $code = (string) ($r['raw']['code'] ?? '');
        // 625 « transaction inconnue » = les identifiants sont acceptés ; 624/609 etc. = clé ou site refusés
        return in_array($code, ['625', '662', '00'], true)
            ? ['ok' => true, 'message' => 'Identifiants acceptés par CinetPay.']
            : ['ok' => false, 'message' => 'CinetPay a répondu : '.($r['raw']['message'] ?? $r['raw']['description'] ?? 'identifiants refusés').' (code '.($code ?: '?').')'];
    }

    /** Notification CinetPay : seule la référence compte (query ?reference= ou cpm_trans_id) ; le statut est relu chez CinetPay. */
    public function handleWebhook(Request $request): ?Model
    {
        $reference = (string) ($request->query('reference') ?: $request->input('cpm_trans_id'));

        return $reference !== '' ? PaymentTransaction::where('reference', $reference)->where('provider', 'cinetpay')->first() : null;
    }

    private function url(string $chemin): string
    {
        return rtrim(config('services.cinetpay.base_url'), '/').$chemin;
    }
}
