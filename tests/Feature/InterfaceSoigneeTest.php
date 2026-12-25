<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/** Régressions visuelles repérées à l'audit : noms absents, code Blade affiché, écrans vides sans suite. */
class InterfaceSoigneeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void { parent::setUp(); $this->seed(RolesSeeder::class); Cache::flush(); }

    private function membre(array $a = []): User { $u = User::factory()->create($a); $u->assignRole('user'); return $u; }

    public function test_les_suggestions_du_fil_affichent_le_nom_des_personnes(): void
    {
        $moi = $this->membre();
        $autre = $this->membre(['first_name' => 'Aminata', 'last_name' => 'Zinsou']);

        $this->actingAs($moi)->get('/')->assertOk()->assertSee('Personnes à connaître')->assertSee('Aminata Zinsou');
    }

    public function test_la_recherche_affiche_le_pseudo_et_jamais_du_code(): void
    {
        $moi = $this->membre();
        $autre = $this->membre(['first_name' => 'Koffi', 'last_name' => 'Mensah', 'username' => 'koffi.m']);

        $r = $this->actingAs($moi)->get('/search?q=Koffi')->assertOk();
        $r->assertSee('@koffi.m');
        $this->assertStringNotContainsString('$u->username', $r->getContent());
    }

    public function test_la_liste_des_conversations_prend_toute_la_largeur_sur_mobile(): void
    {
        $html = $this->actingAs($this->membre())->get('/messages')->assertOk()->getContent();
        $this->assertStringContainsString('w-full md:w-80', $html);
        $this->assertStringContainsString('hidden md:flex', $html);
    }

    public function test_les_ecrans_vides_proposent_une_action(): void
    {
        $moi = $this->membre();
        $this->actingAs($moi)->get('/events')->assertOk()->assertSee('Créer un événement');
        $this->actingAs($moi)->get('/pages')->assertOk()->assertSee('Créer une page');
        $this->actingAs($moi)->get('/notifications')->assertOk()->assertSee('Aucune notification');
    }

    public function test_profile_redirige_vers_mon_profil(): void
    {
        $moi = $this->membre(['username' => 'moi.meme']);
        $this->actingAs($moi)->get('/profile')->assertRedirect('/moi.meme');
    }

    /** Flèche de retour : sur les pages intérieures, jamais sur les onglets principaux ni les écrans immersifs. */
    public function test_une_fleche_de_retour_sur_les_pages_interieures(): void
    {
        $moi = $this->membre();

        foreach (['/settings', '/events', '/groups', '/notifications', '/wallet'] as $page) {
            $this->actingAs($moi)->get($page)->assertOk()->assertSee('data-back', false);
        }
        foreach (['/', '/reels', '/marketplace'] as $onglet) {
            $this->actingAs($moi)->get($onglet)->assertOk()->assertDontSee('data-back', false);
        }

        // Ouverte directement, la flèche remonte d'un cran dans l'adresse ; en venant du site, à la page d'origine.
        $this->actingAs($moi)->get('/settings')->assertSee('href="'.url('/').'" class="btn-retour"', false);
        $this->actingAs($moi)->get('/settings', ['referer' => url('/events')])
            ->assertSee('href="'.url('/events').'" class="btn-retour"', false);
    }

    public function test_la_page_jeux_ne_charge_aucune_image_externe(): void
    {
        $html = $this->actingAs($this->membre())->get('/games')->assertOk()->getContent();
        $this->assertStringNotContainsString('icons8', $html);
    }
}
