<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Régressions constatées en production :
 *  - les thèmes (sombre, vert, violet…) n'étaient pas mémorisés : la colonne users.theme était un enum orange|blue ;
 *  - sur téléphone, aucune fonction n'était accessible (barre latérale et navigation masquées) ;
 *  - le changement de photo de profil / couverture échouait sans message.
 */
class ThemesEtNavigationMobileTest extends TestCase
{
    use RefreshDatabase;

    private function membre(): User
    {
        $this->seed(RolesSeeder::class);

        return User::factory()->create();
    }

    public function test_chaque_theme_est_declare_en_css_et_en_js(): void
    {
        $css = file_get_contents(resource_path('css/app.css'));
        $js  = file_get_contents(resource_path('js/app.js'));

        foreach (array_keys(config('themes.themes')) as $theme) {
            if ($theme !== 'orange') {   // l'orange est le thème par défaut (:root)
                $this->assertStringContainsString('[data-theme="'.$theme.'"]', $css, "CSS manquant pour le thème $theme");
            }
            $this->assertMatchesRegularExpression('/[\'"]?'.preg_quote($theme, '/').'[\'"]?\s*:\s*\'#[0-9A-Fa-f]{6}\'/', $js, "Couleur JS manquante pour le thème $theme");
        }
        $this->assertGreaterThanOrEqual(10, count(config('themes.themes')));
    }

    public function test_tous_les_themes_sont_enregistres_sur_le_compte(): void
    {
        $u = $this->membre();

        foreach (array_keys(config('themes.themes')) as $theme) {
            $this->actingAs($u)->postJson('/settings/theme', ['theme' => $theme])->assertOk()->assertJson(['theme' => $theme]);
            $this->assertSame($theme, $u->fresh()->theme, "Le thème $theme n'est pas mémorisé");
            $this->actingAs($u)->getJson('/settings/theme-get')->assertJson(['theme' => $theme]);
        }
    }

    public function test_un_theme_inconnu_est_refuse(): void
    {
        $u = $this->membre();
        $this->actingAs($u)->postJson('/settings/theme', ['theme' => 'fluo'])->assertStatus(422);
        $this->assertSame('orange', $u->fresh()->theme);
    }

    public function test_la_page_charge_avec_le_theme_du_compte(): void
    {
        $u = $this->membre();
        $u->update(['theme' => 'dark-purple']);

        $this->actingAs($u)->get('/')->assertOk()->assertSee('data-theme="dark-purple"', false);
    }

    public function test_les_bandes_du_telephone_restent_neutres_quelle_que_soit_la_couleur(): void
    {
        $u = $this->membre();
        foreach (['blue' => '#FFFFFF', 'orange' => '#FFFFFF', 'dark-green' => '#000000'] as $theme => $bande) {
            $u->update(['theme' => $theme]);
            $this->actingAs($u)->get('/')->assertSee('<meta name="theme-color" content="'.$bande.'">', false);
        }
        $this->getJson('/manifest.webmanifest')->assertJsonPath('theme_color', '#FFFFFF');
    }

    public function test_les_parametres_proposent_toutes_les_couleurs(): void
    {
        $r = $this->actingAs($this->membre())->get('/settings')->assertOk();
        foreach (array_keys(config('themes.themes')) as $theme) {
            $r->assertSee('data-theme-choice="'.$theme.'"', false);
        }
    }

    public function test_le_menu_mobile_expose_toutes_les_fonctions_et_les_couleurs(): void
    {
        $r = $this->actingAs($this->membre())->get('/')->assertOk();

        $r->assertSee('id="bottom-nav"', false)->assertSee('id="menu-root"', false);
        foreach (['friends', 'groups', 'pages', 'events', 'lives', 'stories', 'reels', 'marketplace', 'jobs', 'watch', 'birthdays', 'games', 'wallet', 'ads', 'settings'] as $zone) {
            $r->assertSee('href="'.route($zone === 'wallet' ? 'wallet.index' : ($zone === 'ads' ? 'ads.dashboard' : ($zone === 'settings' ? 'settings.index' : $zone.'.index'))).'"', false);
        }
        $r->assertSee('data-theme-choice="green"', false)->assertSee('data-theme-choice="dark"', false);
    }

    public function test_la_barre_du_bas_est_masquee_dans_une_conversation(): void
    {
        $r = $this->actingAs($this->membre())->get('/messages')->assertOk();
        $r->assertDontSee('id="bottom-nav"', false)->assertDontSee('has-bottom-nav', false);
    }

    public function test_la_page_profil_utilise_le_televersement_robuste(): void
    {
        $u = $this->membre();
        $this->actingAs($u)->get(route('profile.show', $u->username))->assertOk()
            ->assertSee("uploadProfileImage(this, 'avatar')", false)
            ->assertSee("uploadProfileImage(this, 'cover')", false)
            ->assertSee('data-profile-cover', false)
            ->assertSee('data-profile-avatar', false);
    }

    public function test_un_fichier_non_image_donne_une_erreur_json_claire(): void
    {
        $u = $this->membre();
        $r = $this->actingAs($u)->post('/profile/avatar', ['avatar' => UploadedFile::fake()->create('doc.pdf', 20, 'application/pdf')], ['Accept' => 'application/json']);
        $r->assertStatus(422)->assertJsonValidationErrors('avatar');
    }

    public function test_photo_de_profil_et_couverture_changent_et_renvoient_la_nouvelle_adresse(): void
    {
        config(['filesystems.media' => 's3']);
        Storage::fake('s3', ['url' => 'https://media.attasabook.test']);
        $u = $this->membre();

        $a = $this->actingAs($u)->post('/profile/avatar', ['avatar' => UploadedFile::fake()->image('a.jpg', 800, 800)], ['Accept' => 'application/json'])->assertOk()->json('avatar_url');
        $c = $this->actingAs($u)->post('/profile/cover', ['cover' => UploadedFile::fake()->image('c.jpg', 1600, 600)], ['Accept' => 'application/json'])->assertOk()->json('cover_url');

        // Adresses d'aperçu (image allégée à la taille affichée) ; l'original reste sur le disque média.
        $this->assertStringContainsString('/apercu/avatar/avatars/', $a);
        $this->assertStringContainsString('/apercu/moyen/covers/', $c);
        $this->assertStringStartsWith('https://media.attasabook.test/avatars/', $u->fresh()->avatar_complet_url);

        // Un second envoi remplace le premier (nouvelle adresse, ancien fichier supprimé)
        $old = $u->fresh()->avatar;
        $a2 = $this->actingAs($u)->post('/profile/avatar', ['avatar' => UploadedFile::fake()->image('b.jpg', 600, 600)], ['Accept' => 'application/json'])->assertOk()->json('avatar_url');
        $this->assertNotSame($a, $a2);
        Storage::disk('s3')->assertMissing($old);
    }

    public static function adressesAvecIdentifiantInvalide(): array
    {
        return ['annonce' => ['/marketplace/abc'], 'live' => ['/live/abc'], 'événement' => ['/events/abc'], 'emploi' => ['/jobs/abc']];
    }

    // Une adresse par test : après une erreur SQL, PostgreSQL abandonne la transaction du test.
    #[\PHPUnit\Framework\Attributes\DataProvider('adressesAvecIdentifiantInvalide')]
    public function test_un_identifiant_non_numerique_donne_404_et_non_500(string $url): void
    {
        $this->actingAs($this->membre())->getJson($url)->assertNotFound();
    }
}
