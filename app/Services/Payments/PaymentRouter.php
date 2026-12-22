<?php

namespace App\Services\Payments;

use App\Models\PaymentProvider;
use App\Models\User;
use App\Models\WithdrawalRequest;
use App\Services\Payments\Contracts\PayoutGateway;
use App\Services\Payments\Contracts\TopupGateway;

/**
 * Choisit le prestataire : parmi ceux qui sont ACTIVÉS dans l'administration et dont les identifiants sont saisis,
 * on prend d'abord ceux qui couvrent le pays du membre, par ordre de priorité. Si l'un ne couvre pas une zone
 * (ou refuse un envoi), le suivant prend le relais.
 * Sans ligne en base, CinetPay reste actif s'il est configuré par variables d'environnement (CINETPAY_*).
 */
class PaymentRouter
{
    /** Le prestataire est-il utilisable pour « topup » ou « payout » ? */
    public function active(string $key, string $capability): bool
    {
        if (! ProviderCatalog::exists($key)) return false;
        $row = PaymentProvider::row($key);

        if ($row) {
            if (! $row->enabled) return false;
            if ($capability === 'topup' && ! $row->topup_enabled) return false;
            if ($capability === 'payout' && ! $row->payout_enabled) return false;
        } elseif ($key !== 'cinetpay') {
            return false;   // seul CinetPay fonctionne sans ligne en base (compatibilité)
        }

        $class = ProviderCatalog::get($key)[$capability];
        if (! $class) return false;

        return app($class)->configured();
    }

    /** Pays couverts : réglage de l'administration, sinon couverture par défaut du prestataire. */
    public function countries(string $key): array
    {
        $choisis = PaymentProvider::row($key)?->countries;

        return $choisis ?: ProviderCatalog::get($key)['countries'];
    }

    public function priority(string $key): int
    {
        return PaymentProvider::row($key)?->priority ?? 100;
    }

    /** @return list<string> clés des prestataires actifs, du plus prioritaire au moins prioritaire */
    private function ordered(string $capability): array
    {
        $keys = array_values(array_filter(ProviderCatalog::keys(), fn ($k) => $this->active($k, $capability)));
        usort($keys, fn ($a, $b) => [$this->priority($a), array_search($a, ProviderCatalog::keys())] <=> [$this->priority($b), array_search($b, ProviderCatalog::keys())]);

        return $keys;
    }

    /**
     * Prestataires de recharge proposés à ce membre : ceux qui couvrent son pays d'abord (les cartes marchent partout, donc
     * les autres restent proposés après).
     *
     * @return list<array{key: string, label: string}>
     */
    public function topupProviders(?User $user = null): array
    {
        $keys = $this->ordered('topup');
        $iso = PhoneCountry::iso($user?->phone);
        if ($iso) {
            $couvre = array_values(array_filter($keys, fn ($k) => in_array($iso, $this->countries($k), true)));
            $autres = array_values(array_diff($keys, $couvre));
            $keys = array_merge($couvre, $autres);
        }

        return array_map(fn ($k) => ['key' => $k, 'label' => ProviderCatalog::label($k)], $keys);
    }

    public function topupGateway(string $key): ?TopupGateway
    {
        return ProviderCatalog::exists($key) ? app(ProviderCatalog::get($key)['topup']) : null;
    }

    /** Une passerelle de recharge existe-t-elle ET a-t-elle ses identifiants ? (pour vérifier un paiement déjà commencé) */
    public function topupGatewayConfigured(string $key): ?TopupGateway
    {
        $g = $this->topupGateway($key);

        return $g && $g->configured() ? $g : null;
    }

    public function payoutGateway(string $key): ?PayoutGateway
    {
        $class = ProviderCatalog::exists($key) ? ProviderCatalog::get($key)['payout'] : null;

        return $class ? app($class) : null;
    }

    /** @return array<string, PayoutGateway> prestataires qui peuvent envoyer CE retrait, par ordre d'essai */
    public function payoutCandidates(WithdrawalRequest $w): array
    {
        $iso = PhoneCountry::iso(((array) $w->destination)['phone'] ?? null);
        $out = [];
        foreach ($this->ordered('payout') as $key) {
            if ($iso && ! in_array($iso, $this->countries($key), true)) continue;
            $gw = $this->payoutGateway($key);
            if ($gw && $gw->supports($w)) $out[$key] = $gw;
        }

        return $out;
    }

    /** Au moins un prestataire actif sait-il envoyer de l'argent ? */
    public function payoutAvailable(): bool
    {
        return $this->ordered('payout') !== [];
    }
}
