<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Déploiement : adresse WebSocket donnée au navigateur, cohérence des fichiers
 * Docker (rôles du conteneur, absence de reliquats MySQL).
 */
class DeploiementTest extends TestCase
{
    use RefreshDatabase;

    private function connected(): User
    {
        $this->seed(RolesSeeder::class);
        $u = User::factory()->create();
        $u->forceFill(['email_verified_at' => now()])->save();
        return $u;
    }

    public function test_le_navigateur_recoit_l_adresse_publique_de_reverb_et_le_serveur_publie_en_interne(): void
    {
        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => 'cle',
            'broadcasting.connections.reverb.options.host' => 'reverb',
            'broadcasting.connections.reverb.options.port' => 8080,
            'broadcasting.connections.reverb.options.scheme' => 'http',
            'broadcasting.connections.reverb.client.host' => 'ws.exemple.test',
            'broadcasting.connections.reverb.client.port' => 443,
            'broadcasting.connections.reverb.client.scheme' => 'https',
        ]);

        $html = $this->actingAs($this->connected())->get(route('feed.index'))->assertOk()->getContent();

        $this->assertStringContainsString('data-host="ws.exemple.test"', $html);
        $this->assertStringContainsString('data-port="443"', $html);
        $this->assertStringContainsString('data-scheme="https"', $html);
        $this->assertStringNotContainsString('data-host="reverb"', $html);
    }

    public function test_sans_adresse_client_le_navigateur_utilise_celle_du_serveur(): void
    {
        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => 'cle',
            'broadcasting.connections.reverb.options.host' => 'ws.exemple.test',
            'broadcasting.connections.reverb.options.port' => 443,
            'broadcasting.connections.reverb.options.scheme' => 'https',
            'broadcasting.connections.reverb.client.host' => null,
            'broadcasting.connections.reverb.client.port' => null,
            'broadcasting.connections.reverb.client.scheme' => null,
        ]);

        $html = $this->actingAs($this->connected())->get(route('feed.index'))->assertOk()->getContent();

        $this->assertStringContainsString('data-host="ws.exemple.test"', $html);
        $this->assertStringContainsString('data-scheme="https"', $html);
    }

    public function test_sans_cle_reverb_aucune_balise_temps_reel(): void
    {
        config(['broadcasting.default' => 'log']);

        $html = $this->actingAs($this->connected())->get(route('feed.index'))->assertOk()->getContent();

        $this->assertStringNotContainsString('<meta name="reverb"', $html);
    }

    public function test_les_fichiers_docker_declarent_les_quatre_roles_et_pas_de_mysql(): void
    {
        $entry = file_get_contents(base_path('docker/entrypoint.sh'));
        foreach (['web)', 'reverb)', 'queue)', 'scheduler)'] as $role) {
            $this->assertStringContainsString($role, $entry);
        }
        $this->assertStringContainsString('reverb:start', $entry);
        $this->assertStringContainsString('queue:work', $entry);
        $this->assertStringContainsString('schedule:work', $entry);
        $this->assertStringContainsString('migrate --force', $entry);
        // Redémarrage : la configuration mise en cache lors du démarrage précédent est purgée AVANT les migrations,
        // et les commandes ponctuelles tournent sous www-data.
        $this->assertLessThan(strpos($entry, 'artisan migrate --force'), strpos($entry, 'rm -f bootstrap/cache/*.php'));
        $this->assertStringContainsString('exec runuser -u www-data -- "$@"', $entry);

        $docker = file_get_contents(base_path('Dockerfile'));
        $this->assertStringContainsString('pdo_pgsql', $docker);
        $this->assertStringNotContainsString('pdo_mysql', $docker);

        $compose = file_get_contents(base_path('docker-compose.yml'));
        foreach (['CONTAINER_ROLE: web', 'CONTAINER_ROLE: reverb', 'CONTAINER_ROLE: queue', 'CONTAINER_ROLE: scheduler'] as $r) {
            $this->assertStringContainsString($r, $compose);
        }
        $this->assertStringNotContainsString('mysql', strtolower($compose));

        $this->assertFileDoesNotExist(base_path('docker/Dockerfile'));
        $this->assertFileDoesNotExist(base_path('docker/docker-compose.yml'));
    }

    public function test_les_commandes_planifiees_du_readme_existent_vraiment(): void
    {
        $registered = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())
            ->map(fn ($e) => $e->command.' '.$e->description)->implode("\n");

        foreach (['pages:renew-subscriptions', 'events:settle-tickets', 'hashtags:trending', 'ads:settle', 'creator:accrue', 'calls:expire'] as $cmd) {
            $this->assertStringContainsString($cmd, $registered);
        }
    }
}
