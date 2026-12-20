<?php

namespace Tests\Feature;

use App\Models\AdCampaign;
use App\Models\Post;
use App\Models\PostBoost;
use App\Models\User;
use App\Models\Wallet;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

/** Page Admin → Publicités et boosts : informations de décision, filtres, notification à l'approbation. */
class AdminPubsRevueTest extends TestCase
{
    use RefreshDatabase;

    private function membre(float $solde = 0, string $role = 'user'): User
    {
        $this->seed(RolesSeeder::class);
        $u = User::factory()->create();
        $u->assignRole($role);
        if ($solde > 0) Wallet::forUser($u)->credit($solde, 'Approvisionnement de test');
        return $u->fresh();
    }

    public function test_la_page_montre_le_visuel_le_texte_la_destination_et_le_public(): void
    {
        $admin = $this->membre(0, 'admin'); $annonceur = $this->membre(20000);
        $id = $this->actingAs($annonceur)->postJson('/ads/campaigns', [
            'name' => 'Promo rentrée', 'objective' => 'traffic', 'total_budget' => 5000, 'starts_at' => now()->toDateString(),
            'headline' => 'Cahiers à -50 %', 'body' => 'Offre limitée à la librairie du centre', 'destination_url' => 'http://boutique.test/rentree',
            'audience' => ['gender' => 'female', 'age_min' => 20, 'age_max' => 40, 'cities' => ['Cotonou']],
        ])->assertCreated()->json('id');

        $this->actingAs($admin)->get('/admin/ads')->assertOk()
            ->assertSee('Promo rentrée')->assertSee('Cahiers à -50 %')->assertSee('Offre limitée à la librairie du centre')
            ->assertSee('http://boutique.test/rentree')->assertSee('non sécurisé (http)')
            ->assertSee('Femmes')->assertSee('20–40 ans')->assertSee('Cotonou')->assertSee('Approuver')->assertSee('5 000 XOF');
        $this->actingAs($admin)->get('/admin/ads?status=active')->assertOk()->assertDontSee('Promo rentrée');
        $this->actingAs($admin)->get('/admin/ads?status=pending_review')->assertOk()->assertSee('Promo rentrée');
        $this->actingAs($this->membre(0, 'moderator'))->get('/admin/ads')->assertOk();   // la modération voit la file (comportement inchangé)
    }

    public function test_les_demandes_en_attente_passent_en_premier_et_le_boost_approuve_notifie(): void
    {
        config(['monetization.ads.boost_auto_approve' => false]);
        $admin = $this->membre(0, 'admin'); $a = $this->membre(5000);
        $p1 = Post::create(['user_id' => $a->id, 'content' => 'Première publication', 'type' => 'text', 'privacy' => 'public', 'published_at' => now()]);
        $p2 = Post::create(['user_id' => $a->id, 'content' => 'Seconde publication à booster', 'type' => 'text', 'privacy' => 'public', 'published_at' => now()]);
        $this->actingAs($a)->postJson("/posts/{$p1->id}/boost", ['budget' => 300, 'duration_days' => 3])->assertSuccessful();
        $b1 = PostBoost::where('post_id', $p1->id)->first();
        $b1->update(['status' => 'completed']);                                   // ancien et terminé
        $this->actingAs($a)->postJson("/posts/{$p2->id}/boost", ['budget' => 400, 'duration_days' => 2])->assertSuccessful();
        $b2 = PostBoost::where('post_id', $p2->id)->first();
        $this->assertSame('pending_review', $b2->status);

        $html = $this->actingAs($admin)->get('/admin/ads')->assertOk()->assertSee('Seconde publication à booster')->getContent();
        $this->assertLessThan(strpos($html, 'Première publication'), strpos($html, 'Seconde publication à booster'));   // en attente d'abord

        Notification::fake();
        $this->actingAs($admin)->postJson("/admin/boosts/{$b2->id}/approve")->assertOk();
        Notification::assertSentTo($a, \App\Notifications\BoostStatus::class);
        $this->assertSame('active', $b2->fresh()->status);
    }
}
