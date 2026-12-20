<?php

namespace Tests\Feature;

use App\Models\Friendship;
use App\Models\Story;
use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Icône « Amis » dans les menus du fil (à côté de Marketplace) et bande de stories en cartes arrondies. */
class MenusAmisEtStoriesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
    }

    private function membre(): User { $u = User::factory()->create(); $u->assignRole('user'); return $u; }

    public function test_l_icone_amis_est_dans_la_barre_du_haut_et_celle_du_bas_apres_marketplace(): void
    {
        $html = $this->actingAs($this->membre())->get('/')->assertOk()->getContent();
        $haut = strpos($html, 'navbar-nav hidden md:flex');
        $this->assertNotFalse($haut);
        $barre = substr($html, $haut, 6000);
        $this->assertLessThan(strpos($barre, route('friends.index')), strpos($barre, route('marketplace.index')), 'Amis vient juste après Marketplace');

        $bas = substr($html, strpos($html, 'id="bottom-nav"'), 3000);
        $this->assertStringContainsString(route('friends.index'), $bas);
        $this->assertLessThan(strpos($bas, route('friends.index')), strpos($bas, route('marketplace.index')));
    }

    public function test_la_pastille_compte_les_demandes_d_amis_en_attente(): void
    {
        $moi = $this->membre();
        $this->actingAs($moi)->get('/')->assertDontSee('demande(s) d\'ami', false);

        Friendship::create(['sender_id' => $this->membre()->id, 'receiver_id' => $moi->id, 'status' => 'pending']);
        Friendship::create(['sender_id' => $this->membre()->id, 'receiver_id' => $moi->id, 'status' => 'pending']);
        Friendship::create(['sender_id' => $moi->id, 'receiver_id' => $this->membre()->id, 'status' => 'pending']);   // envoyée : ne compte pas

        $this->actingAs($moi)->get('/')->assertSee('2 demande(s) d\'ami', false)->assertSee('bottom-nav-badge', false);
    }

    public function test_la_bande_de_stories_affiche_photo_video_et_texte_en_cartes(): void
    {
        $moi = $this->membre(); $ami = $this->membre();
        Friendship::create(['sender_id' => $moi->id, 'receiver_id' => $ami->id, 'status' => 'accepted']);
        foreach ([['photo', 'stories/a.jpg'], ['video', 'stories/b.mp4']] as [$type, $path]) {
            Story::create(['user_id' => $ami->id, 'type' => $type, 'media_path' => $path, 'privacy' => 'friends', 'expires_at' => now()->addHours(5)]);
        }
        $this->actingAs($moi)->get('/')->assertOk()->assertSee('story-card story-card-create', false)->assertSee('Créer une story');
        $this->actingAs($moi)->get('/')->assertSee('story-media', false)->assertSee('story-play', false);

        $sans = $this->membre();
        $this->actingAs($sans)->get('/')->assertSee('story-card-hint', false);
    }
}
