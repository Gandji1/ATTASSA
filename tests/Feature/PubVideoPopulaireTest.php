<?php

namespace Tests\Feature;

use App\Models\Ad;
use App\Models\AdCampaign;
use App\Models\Post;
use App\Models\PostMedia;
use App\Models\Reel;
use App\Models\User;
use App\Models\Wallet;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/** Publicités vidéo avant les vidéos populaires (Watch) et entre les reels. */
class PubVideoPopulaireTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void { parent::setUp(); $this->seed(RolesSeeder::class); Cache::flush(); }

    private function membre(float $solde = 0, string $role = 'user'): User
    {
        $u = User::factory()->create(); $u->assignRole($role);
        if ($solde > 0) Wallet::forUser($u)->credit($solde, 'Test');
        return $u->fresh();
    }

    private function annonceVideo(): Ad
    {
        $annonceur = $this->membre(20000);
        $r = $this->actingAs($annonceur)->postJson('/ads/campaigns', [
            'name' => 'Clip', 'objective' => 'video_views', 'total_budget' => 5000, 'starts_at' => now()->toDateString(),
            'headline' => 'Découvrez', 'format' => 'video', 'destination_url' => 'https://exemple.test',
        ])->assertCreated();
        $c = AdCampaign::findOrFail($r->json('id'));
        $this->actingAs($this->membre(0, 'admin'))->postJson("/admin/ads/{$c->id}/approve")->assertOk();
        $ad = Ad::whereHas('adSet', fn ($q) => $q->where('campaign_id', $c->id))->firstOrFail();
        $ad->update(['media' => ['ads/2026/12/clip.mp4']]);
        $this->assertContains('video', $ad->adSet->fresh()->placements, 'Une annonce vidéo accepte l\'emplacement vidéo');
        return $ad;
    }

    private function video(User $auteur, array $a = []): Post
    {
        $p = Post::create(array_merge(['user_id' => $auteur->id, 'content' => 'Vidéo', 'type' => 'video', 'privacy' => 'public'], $a));
        PostMedia::create(['post_id' => $p->id, 'type' => 'video', 'path' => 'videos/x.mp4', 'sort_order' => 0]);
        return $p;
    }

    public function test_une_video_populaire_diffuse_une_pub_avant_la_lecture_mais_pas_une_video_ordinaire(): void
    {
        $this->annonceVideo();
        $auteur = $this->membre(); $spectateur = $this->membre();
        $populaire = $this->video($auteur, ['views_count' => 500]);
        $calme = $this->video($auteur, ['views_count' => 3]);

        $this->actingAs($spectateur)->get("/watch/{$calme->id}")->assertOk()->assertDontSee('Ignorer la pub');
        $this->actingAs($spectateur)->get("/watch/{$populaire->id}")->assertOk()->assertSee('Ignorer la pub')->assertSee('Publicité');
    }

    public function test_pas_de_pub_sur_sa_propre_video_et_pas_plus_d_une_pub_par_intervalle(): void
    {
        $this->annonceVideo();
        $auteur = $this->membre(); $spectateur = $this->membre();
        $v1 = $this->video($auteur, ['views_count' => 500]); $v2 = $this->video($auteur, ['views_count' => 500]);

        $this->actingAs($auteur)->get("/watch/{$v1->id}")->assertOk()->assertDontSee('Ignorer la pub');
        $this->actingAs($spectateur)->get("/watch/{$v1->id}")->assertOk()->assertSee('Ignorer la pub');
        $this->actingAs($spectateur)->get("/watch/{$v2->id}")->assertOk()->assertDontSee('Ignorer la pub');
    }

    public function test_l_impression_de_la_pub_video_est_facturee_une_seule_fois_et_exige_une_diffusion(): void
    {
        $ad = $this->annonceVideo();
        $auteur = $this->membre(); $spectateur = $this->membre(); $autre = $this->membre();
        $v = $this->video($auteur, ['views_count' => 500]);

        // Sans diffusion préalable, aucune facturation
        $this->actingAs($autre)->postJson("/ads/ad/{$ad->id}/impression")->assertOk();
        $this->assertSame(0, (int) $ad->fresh()->impressions);

        $this->actingAs($spectateur)->get("/watch/{$v->id}")->assertSee('Ignorer la pub');
        $this->actingAs($spectateur)->postJson("/ads/ad/{$ad->id}/impression")->assertOk();
        $this->actingAs($spectateur)->postJson("/ads/ad/{$ad->id}/impression")->assertOk();
        $this->assertSame(1, (int) $ad->fresh()->impressions);
    }

    public function test_les_reels_populaires_accueillent_une_annonce_video_en_quatrieme_position(): void
    {
        $this->annonceVideo();
        $auteur = $this->membre(); $spectateur = $this->membre();
        for ($i = 0; $i < 5; $i++) {
            $p = $this->video($auteur, ['type' => 'reel', 'views_count' => 500]);
            Reel::create(['user_id' => $auteur->id, 'post_id' => $p->id, 'video_path' => 'reels/x.mp4', 'duration' => 10]);
        }
        $this->actingAs($spectateur)->get('/reels')->assertOk()->assertSee('sponsored-item', false)->assertSee('Sponsorisé');
    }
}
