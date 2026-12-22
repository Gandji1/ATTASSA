<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PaymentProvider;
use App\Models\PaymentTransaction;
use App\Models\WithdrawalRequest;
use App\Services\Payments\PaymentRouter;
use App\Services\Payments\PhoneCountry;
use App\Services\Payments\ProviderCatalog;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Passerelles de paiement : saisie des clés des prestataires (FedaPay, CinetPay, KKiaPay, PayDunya), activation, mode test/live,
 * pays couverts, priorité, test de connexion. Les clés sont chiffrées en base ; elles ne sont JAMAIS renvoyées à l'écran
 * (seule une version masquée est affichée) ni écrites dans le journal d'audit.
 */
class PaymentProviderController extends Controller
{
    public function index(PaymentRouter $router)
    {
        $providers = [];
        foreach (ProviderCatalog::ALL as $key => $def) {
            $row = PaymentProvider::row($key);
            $fields = [];
            foreach ($def['fields'] as $f) {
                $val = PaymentProvider::credential($key, $f['key']);
                $secret = $f['secret'] ?? true;
                $fields[] = $f + ['set' => filled($val), 'preview' => filled($val) ? ($secret ? $this->mask($val) : $val) : null];
            }
            $topup = app($def['topup']);
            $payout = $def['payout'] ? app($def['payout']) : null;
            $providers[$key] = [
                'def' => $def, 'row' => $row, 'fields' => $fields,
                'legacy' => ! $row && $key === 'cinetpay' && $topup->configured(),
                'configured' => $topup->configured(),
                'payout_configured' => $payout?->configured() ?? false,
                'topup_active' => $router->active($key, 'topup'),
                'payout_active' => $router->active($key, 'payout'),
                'countries' => $router->countries($key),
                'webhooks' => ProviderCatalog::webhookUrls($key),
                'stats' => [
                    'topups' => PaymentTransaction::where('provider', $key)->where('status', 'succeeded')->count(),
                    'topups_amount' => (float) PaymentTransaction::where('provider', $key)->where('status', 'succeeded')->sum('amount'),
                    'payouts' => WithdrawalRequest::where('payout_provider', $key)->where('status', 'paid')->count(),
                    'payouts_amount' => (float) WithdrawalRequest::where('payout_provider', $key)->where('status', 'paid')->sum('net_amount'),
                ],
            ];
        }

        return view('admin.payment-providers.index', [
            'providers' => $providers,
            'countries' => PhoneCountry::NAMES,
            'autoPayout' => (bool) config('monetization.withdrawal.auto'),
            'order' => collect($providers)->filter(fn ($p) => $p['topup_active'])->keys()->all(),
            'serverIp' => $this->outboundIp(),
        ]);
    }

    /**
     * Adresse IP publique avec laquelle CE serveur contacte les prestataires : c'est celle à autoriser chez ceux qui filtrent
     * les envois d'argent par IP (FedaPay : « Adresses IP autorisées »). Lue une fois toutes les 6 heures, jamais bloquante.
     */
    private function outboundIp(): ?string
    {
        return \Illuminate\Support\Facades\Cache::remember('payments.outbound_ip', 6 * 3600, function () {
            foreach (['https://api.ipify.org', 'https://ifconfig.me/ip'] as $url) {
                try {
                    $ip = trim(\Illuminate\Support\Facades\Http::connectTimeout(2)->timeout(4)->get($url)->body());
                    if (filter_var($ip, FILTER_VALIDATE_IP)) return $ip;
                } catch (\Throwable) {
                }
            }
            return null;
        });
    }

    public function update(Request $request, string $provider)
    {
        abort_unless(ProviderCatalog::exists($provider), 404);
        $def = ProviderCatalog::get($provider);
        $fieldKeys = array_column($def['fields'], 'key');

        $data = $request->validate([
            'enabled'        => ['nullable', 'boolean'],
            'mode'           => ['required', Rule::in($def['sandbox'] ? ['sandbox', 'live'] : ['live'])],
            'priority'       => ['required', 'integer', 'min:1', 'max:999'],
            'topup_enabled'  => ['nullable', 'boolean'],
            'payout_enabled' => ['nullable', 'boolean'],
            'countries'      => ['nullable', 'array'],
            'countries.*'    => ['string', Rule::in(array_keys(PhoneCountry::NAMES))],
            'credentials'    => ['nullable', 'array'],
            'credentials.*'  => ['nullable', 'string', 'max:500'],
            'clear'          => ['nullable', 'array'],
            'clear.*'        => ['nullable', 'string'],
        ]);

        $row = PaymentProvider::where('key', $provider)->first() ?? new PaymentProvider(['key' => $provider]);
        $creds = (array) ($row->credentials ?? []);
        $changed = [];

        foreach ($fieldKeys as $f) {
            if (in_array($f, (array) ($data['clear'] ?? []), true) && isset($creds[$f])) {
                unset($creds[$f]); $changed[] = $f.' (supprimée)';
                continue;
            }
            $new = trim((string) ($data['credentials'][$f] ?? ''));
            // Champ laissé vide = on garde la valeur enregistrée ; un « •••• » recopié par erreur n'écrase jamais une clé
            if ($new !== '' && ! str_contains($new, '••••') && ($creds[$f] ?? null) !== $new) {
                $creds[$f] = $new; $changed[] = $f;
            }
        }

        // Activer sans toutes les clés obligatoires n'a aucun sens : on refuse avec le détail
        $enabled = (bool) ($data['enabled'] ?? false);
        if ($enabled) {
            $manque = [];
            foreach ($def['fields'] as $f) {
                if (empty($f['optional']) && ! filled($creds[$f['key']] ?? PaymentProvider::legacyValue($provider, $f['key']))) $manque[] = $f['label'];
            }
            if ($manque) return back()->withInput()->withErrors(['credentials' => ProviderCatalog::label($provider).' : saisissez d\'abord '.implode(', ', $manque).'.']);
        }

        $avant = ['enabled' => $row->enabled, 'mode' => $row->mode, 'priority' => $row->priority];
        $row->fill([
            'enabled'        => $enabled,
            'mode'           => $data['mode'],
            'priority'       => $data['priority'],
            'topup_enabled'  => (bool) ($data['topup_enabled'] ?? false),
            'payout_enabled' => (bool) ($data['payout_enabled'] ?? false),
            'countries'      => array_values($data['countries'] ?? []) ?: null,
            'credentials'    => $creds ?: null,
        ]);
        // Nouveaux identifiants ou nouveau mode : l'ancien résultat de test ne vaut plus rien
        if ($changed || $row->isDirty('mode')) $row->fill(['last_test_at' => null, 'last_test_ok' => null, 'last_test_message' => null]);
        $row->save();

        // Journal : quels champs ont changé, JAMAIS leur valeur
        Audit::log('payment_provider_update', $row, [
            'provider' => $provider, 'enabled' => $avant['enabled'].' → '.($row->enabled ? 'oui' : 'non'),
            'mode' => ($avant['mode'] ?? '—').' → '.$row->mode, 'priority' => $row->priority, 'keys_changed' => implode(', ', $changed) ?: 'aucune',
        ]);

        return back()->with('success', ProviderCatalog::label($provider).' enregistré'.($enabled ? ' et activé.' : ' (désactivé).').($changed ? ' Clés mises à jour : '.implode(', ', $changed).'.' : ''));
    }

    public function test(string $provider)
    {
        abort_unless(ProviderCatalog::exists($provider), 404);
        $gateway = app(ProviderCatalog::get($provider)['topup']);
        $r = $gateway->testConnection();

        $row = PaymentProvider::where('key', $provider)->first();
        $row?->update(['last_test_at' => now(), 'last_test_ok' => $r['ok'], 'last_test_message' => mb_substr($r['message'], 0, 300)]);
        Audit::log('payment_provider_test', $row, ['provider' => $provider, 'ok' => $r['ok'] ? 'oui' : 'non']);

        return back()->with($r['ok'] ? 'success' : 'error', ProviderCatalog::label($provider).' : '.$r['message']);
    }

    private function mask(string $v): string
    {
        return strlen($v) > 10 ? '••••••••'.substr($v, -4) : '••••••••';
    }
}
