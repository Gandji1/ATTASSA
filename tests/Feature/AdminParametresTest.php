<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Models\User;
use App\Services\SiteConfig;
use Database\Seeders\RolesSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminParametresTest extends TestCase
{
    use RefreshDatabase;

    private function admin(string $role = 'admin'): User
    {
        $this->seed(RolesSeeder::class);
        $this->seed(SettingsSeeder::class);
        $u = User::factory()->create();
        $u->assignRole($role);
        return $u;
    }

    public function test_page_reservee_aux_administrateurs(): void
    {
        $mod = $this->admin('moderator');
        $this->actingAs($mod)->get('/admin/settings')->assertForbidden();
        $this->actingAs($mod)->putJson('/admin/settings', ['config' => ['star_price' => 40]])->assertForbidden();
        $admin = User::factory()->create(); $admin->assignRole('admin');
        $this->actingAs($admin)->get('/admin/settings')->assertOk()->assertSee('Recharge minimum', false)->assertSee('Mode maintenance', false)->assertSee('Jeux', false);
    }

    public function test_enregistrement_journal_et_remise_a_zero(): void
    {
        $admin = $this->admin();
        $defaut = SiteConfig::defaults()['star_price'];
        $this->actingAs($admin)->putJson('/admin/settings', ['config' => ['star_price' => 40], 'settings' => ['site_name' => 'Mon Réseau', 'cle_inconnue' => 'x']])->assertOk();
        $this->assertSame(40, SiteConfig::current()['star_price']);
        $this->assertSame('Mon Réseau', Setting::where('key', 'site_name')->value('value'));
        $this->assertDatabaseMissing('settings', ['key' => 'cle_inconnue']);
        $this->assertDatabaseHas('activity_logs', ['action' => 'admin_settings_update']);

        SiteConfig::apply();
        $this->assertSame(40, config('monetization.star.price'));
        $this->assertSame('Mon Réseau', config('app.name'));

        $this->actingAs($admin)->postJson('/admin/settings/reset', ['section' => 'monetization'])->assertOk();
        $this->assertSame($defaut, SiteConfig::current()['star_price']);
    }

    public function test_valeurs_hors_limites_refusees_sans_rien_enregistrer(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->putJson('/admin/settings', ['config' => ['star_price' => 999999], 'settings' => ['max_video_size_mb' => 1500]])->assertStatus(422)->assertJsonValidationErrors(['config.star_price', 'settings.max_video_size_mb']);
        $this->actingAs($admin)->putJson('/admin/settings', ['config' => ['topup_min' => 5000, 'topup_max' => 1000]])->assertStatus(422);
        $this->actingAs($admin)->putJson('/admin/settings', ['config' => ['topup_min' => 103]])->assertStatus(422);   // multiple de 5
        $this->assertSame(SiteConfig::defaults()['star_price'], SiteConfig::current()['star_price']);
        $this->assertSame('1000', Setting::where('key', 'max_video_size_mb')->value('value'));
    }

    /** Les montants des créateurs : réglables dans Paramètres comme dans Finances, une seule valeur enregistrée. */
    public function test_le_gain_par_abonne_se_regle_dans_les_parametres(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->get('/admin/settings')->assertOk()->assertSee('Gain par abonné', false)->assertSee('name="config[creator_rate_follower]" value="2"', false);
        $this->actingAs($admin)->putJson('/admin/settings', ['config' => ['creator_rate_follower' => 3, 'creator_rate' => 150]])->assertOk();

        $finance = \App\Services\FinanceRates::current();
        $this->assertEquals([3, 150], [$finance['creator_rate_follower'], $finance['creator_rate_1000_views']]);
        $this->assertSame(3.0, config('monetization.creator.rate_per_follower'));

        // Un changement fait ensuite dans Finances n'est pas écrasé par les Paramètres
        \App\Services\FinanceRates::save(['creator_rate_follower' => 5, 'creator_rate_1000_views' => 200]);
        \App\Services\FinanceRates::apply();
        SiteConfig::apply();
        $this->assertSame([5.0, 200.0], [config('monetization.creator.rate_per_follower'), config('monetization.creator.rate_per_1000_views')]);
        $this->assertSame(5.0, SiteConfig::current()['creator_rate_follower']);
    }

    public function test_maintenance_message_et_equipe(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->putJson('/admin/settings', ['settings' => ['maintenance_mode' => '1', 'maintenance_message' => 'Retour à 18 h pile']])->assertOk();
        $membre = User::factory()->create();
        $this->actingAs($membre)->get('/')->assertStatus(503)->assertSee('Retour à 18 h pile', false);
        $this->actingAs($admin)->get('/')->assertOk();
    }

    public function test_jeux_desactives_et_reglages_decoratifs_supprimes(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->putJson('/admin/settings', ['settings' => ['games_enabled' => '0']])->assertOk();
        $membre = User::factory()->create();
        $this->actingAs($membre)->get('/games')->assertForbidden();
        foreach (['site_description', 'currency', 'currency_symbol', 'min_ad_budget', 'wallet_transfer_fee_pct'] as $k) {
            $this->assertDatabaseMissing('settings', ['key' => $k]);
        }
    }

    public function test_limites_de_medias_appliquees_aux_publications(): void
    {
        $admin = $this->admin();
        $this->actingAs($admin)->putJson('/admin/settings', ['settings' => ['max_files_per_post' => 2, 'max_image_size_mb' => 1]])->assertOk();
        $this->assertSame(2, \App\Services\MediaService::limits()['files']);
        $membre = User::factory()->create();
        $img = fn ($kb) => \Illuminate\Http\UploadedFile::fake()->image('a.jpg', 50, 50)->size($kb);
        $this->actingAs($membre)->postJson('/posts', ['content' => 'x', 'attachments' => [$img(10), $img(10), $img(10)]])->assertStatus(422)->assertJsonValidationErrors('attachments');
        $this->actingAs($membre)->postJson('/posts', ['content' => 'x', 'attachments' => [$img(2048)]])->assertStatus(422)->assertJsonValidationErrors('attachments.0');
        $this->actingAs($membre)->postJson('/posts', ['content' => 'x', 'attachments' => [$img(100)]])->assertSuccessful();
    }
}
