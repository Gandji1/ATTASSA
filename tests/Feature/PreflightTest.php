<?php

namespace Tests\Feature;

use Database\Seeders\RolesSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Contrôle de mise en ligne : détecte une mauvaise configuration, valide une bonne. */
class PreflightTest extends TestCase
{
    use RefreshDatabase;

    private function rapport(array $options = []): array
    {
        Artisan::call('app:preflight', ['--json' => true, '--skip-network' => true] + $options);
        return json_decode(Artisan::output(), true);
    }

    private function statut(array $rapport, string $nom): ?string
    {
        foreach ($rapport['rows'] as $r) {
            if (str_starts_with($r['name'], $nom)) return $r['status'];
        }
        return null;
    }

    public function test_une_configuration_de_production_incorrecte_est_refusee_avec_le_detail(): void
    {
        config([
            'app.env' => 'production', 'app.debug' => true, 'app.url' => 'http://exemple.test',
            'mail.default' => 'log', 'filesystems.media' => 'public', 'filesystems.private' => 'public',
            'broadcasting.default' => 'reverb', 'broadcasting.connections.reverb.key' => 'k',
            'broadcasting.connections.reverb.secret' => 's', 'broadcasting.connections.reverb.app_id' => 'i',
            'broadcasting.connections.reverb.options.host' => 'localhost',
            'services.cinetpay.api_key' => 'abc', 'services.cinetpay.site_id' => null, 'services.cinetpay.secret_key' => null,
            'services.livekit.url' => 'https://pas-un-wss.test', 'services.livekit.api_key' => 'k', 'services.livekit.api_secret' => 's',
        ]);
        $this->app['env'] = 'production';

        $r = $this->rapport();
        foreach (['APP_DEBUG', 'APP_URL', 'Transport', 'Séparation public/privé', 'Adresse publique', 'CinetPay', 'LIVEKIT_URL'] as $nom) {
            $this->assertSame('fail', $this->statut($r, $nom), "{$nom} devrait être bloquant");
        }
        $this->assertGreaterThanOrEqual(7, $r['failures']);

        $this->assertSame(1, Artisan::call('app:preflight', ['--skip-network' => true]));
    }

    public function test_une_base_amorcee_et_un_planificateur_actif_ne_laissent_aucun_point_bloquant(): void
    {
        $this->seed(RolesSeeder::class);
        $this->seed(SettingsSeeder::class);
        Cache::put('scheduler:heartbeat', now()->toIso8601String(), 600);
        config(['app.url' => 'https://attasabook.test', 'app.debug' => false, 'mail.default' => 'smtp', 'mail.mailers.smtp.username' => 'u']);

        $r = $this->rapport();
        $this->assertSame(0, $r['failures'], collect($r['rows'])->where('status', 'fail')->pluck('name')->implode(', '));
        $this->assertSame('ok', $this->statut($r, 'Migrations'));
        $this->assertSame('ok', $this->statut($r, 'Rôles'));
        $this->assertSame('ok', $this->statut($r, 'Planificateur actif'));
        $this->assertSame('ok', $this->statut($r, 'Disque média'));
        $this->assertSame(0, Artisan::call('app:preflight', ['--skip-network' => true]));
    }

    public function test_un_planificateur_arrete_est_signale(): void
    {
        Cache::put('scheduler:heartbeat', now()->subMinutes(10)->toIso8601String(), 600);
        $this->assertSame('fail', $this->statut($this->rapport(), 'Planificateur'));
        Cache::forget('scheduler:heartbeat');
        $this->assertSame('warn', $this->statut($this->rapport(), 'Planificateur'));
    }

    public function test_reverb_et_livekit_injoignables_sont_signales_quand_le_reseau_est_controle(): void
    {
        Http::fake(['*' => Http::response('boom', 502)]);
        config([
            'broadcasting.default' => 'reverb', 'broadcasting.connections.reverb.key' => 'k',
            'broadcasting.connections.reverb.secret' => 's', 'broadcasting.connections.reverb.app_id' => 'i',
            'broadcasting.connections.reverb.options.host' => 'ws.exemple.test',
            'services.livekit.url' => 'wss://lk.exemple.test', 'services.livekit.api_key' => 'k', 'services.livekit.api_secret' => 's',
        ]);
        Artisan::call('app:preflight', ['--json' => true]);
        $r = json_decode(Artisan::output(), true);
        $this->assertSame('fail', $this->statut($r, 'Service Reverb'));
        $this->assertSame('fail', $this->statut($r, 'Serveur LiveKit'));

    }

    public function test_reverb_et_livekit_joignables_sont_valides(): void
    {
        Http::fake(['*' => Http::response('OK', 200)]);
        config([
            'broadcasting.default' => 'reverb', 'broadcasting.connections.reverb.key' => 'k',
            'broadcasting.connections.reverb.secret' => 's', 'broadcasting.connections.reverb.app_id' => 'i',
            'broadcasting.connections.reverb.options.host' => 'ws.exemple.test',
            'services.livekit.url' => 'wss://lk.exemple.test', 'services.livekit.api_key' => 'k', 'services.livekit.api_secret' => 's',
        ]);
        Artisan::call('app:preflight', ['--json' => true]);
        $r = json_decode(Artisan::output(), true);
        $this->assertSame('ok', $this->statut($r, 'Service Reverb'));
        $this->assertSame('ok', $this->statut($r, 'Serveur LiveKit'));
    }
}
