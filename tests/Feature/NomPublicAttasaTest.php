<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Le public voit « Attasa » (jamais « Attasa Book ») : pages, manifeste, pied de page, erreurs. */
class NomPublicAttasaTest extends TestCase
{
    use RefreshDatabase;

    public function test_pages_publiques_et_manifeste_sans_book(): void
    {
        $this->seed(RolesSeeder::class);
        Setting::updateOrCreate(['key' => 'site_name'], ['value' => 'Attasa', 'type' => 'string', 'group' => 'general', 'label' => 'Nom du site']);

        foreach (['/', '/login', '/register', '/terms', '/privacy', '/cookies', '/community-standards', '/inexistant-xyz'] as $url) {
            $r = $this->get($url);
            $this->assertStringNotContainsString('Attasa Book', $r->getContent(), $url);
            $this->assertStringNotContainsStringIgnoringCase('>attasabook<', $r->getContent(), $url);
        }
        $m = $this->get('/manifest.webmanifest')->assertOk()->json();
        $this->assertSame('Attasa', $m['name']);
        $this->assertSame('Attasa', $m['short_name']);

        $u = User::factory()->create(); $u->assignRole('user');
        $page = $this->actingAs($u)->get('/')->assertOk()->getContent();
        $this->assertStringNotContainsString('Attasa Book', $page);
        $this->assertStringContainsString('<title>', $page);
    }

    public function test_la_migration_renomme_sans_ecraser_un_nom_personnalise(): void
    {
        $migration = require base_path('database/migrations/2027_01_05_100000_nom_public_attasa.php');

        Setting::updateOrCreate(['key' => 'site_name'], ['value' => 'Attasa Book', 'type' => 'string', 'group' => 'general', 'label' => 'Nom du site']);
        Setting::updateOrCreate(['key' => 'maintenance_message'], ['value' => 'Attasa Book est en maintenance.', 'type' => 'text', 'group' => 'general', 'label' => 'm']);
        $migration->up();
        $this->assertSame('Attasa', Setting::get('site_name'));
        $this->assertSame('Attasa est en maintenance.', Setting::get('maintenance_message'));

        Setting::where('key', 'site_name')->first()->update(['value' => 'Mon Réseau']);
        $migration->up();
        $this->assertSame('Mon Réseau', Setting::get('site_name'));   // un nom choisi par l'administrateur reste
    }
}
