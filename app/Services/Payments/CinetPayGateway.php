<?php
namespace App\Services\Payments;

use App\Models\PaymentTransaction;
use App\Models\User;
use Illuminate\Support\Facades\Http;

/**
 * Passerelle CinetPay (API « checkout » v2) : Mobile Money et cartes.
 *
 * Principe de sécurité : on ne croit jamais ce que dit la notification reçue.
 * Le statut et le montant d'un paiement viennent uniquement de l'appel
 * « vérification » fait par le serveur à CinetPay (check()).
 */
class CinetPayGateway
{
    public function configured(): bool
    {
        return filled(config('services.cinetpay.api_key')) && filled(config('services.cinetpay.site_id'));
    }

    /** Crée le paiement chez CinetPay et renvoie l'adresse de la page de paiement. */
    public function initialize(PaymentTransaction $tx, User $user, string $notifyUrl, string $returnUrl): string
    {
        $reponse = Http::timeout(20)->acceptJson()->asJson()
            ->post($this->url('/payment'), [
                'apikey'         => config('services.cinetpay.api_key'),
                'site_id'        => config('services.cinetpay.site_id'),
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
    public function check(string $reference): array
    {
        $reponse = Http::timeout(20)->acceptJson()->asJson()
            ->post($this->url('/payment/check'), [
                'apikey'         => config('services.cinetpay.api_key'),
                'site_id'        => config('services.cinetpay.site_id'),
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

    private function url(string $chemin): string
    {
        return rtrim(config('services.cinetpay.base_url'), '/').$chemin;
    }
}
