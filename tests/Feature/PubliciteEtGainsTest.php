<?php

namespace Tests\Feature;

use App\Models\Ad;
use App\Models\AdCampaign;
use App\Models\CreatorProgram;
use App\Models\Post;
use App\Models\PostBoost;
use App\Models\Reel;
use App\Models\User;
use App\Models\Wallet;
use App\Services\Ads\AdService;
use App\Services\CreatorEarningsService;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Publicité prépayée (retenue, diffusion, facturation, remboursement) et gains créateurs. */
class PubliciteEtGainsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
    }

    private function membre(float $solde = 0, string $role = 'user'): User
    {
        $u = User::factory()->create();
        $u->assignRole($role);
        Wallet::forUser($u);
        if ($solde > 0) {
            Wallet::forUser($u)->credit($solde, 'Approvisionnement de test');
        }
        return $u->fresh();
    }

    private function solde(User $u): float
    {
        return (float) Wallet::forUser($u)->fresh()->balance;
    }

    private function creerCampagne(User $annonceur, array $over = []): AdCampaign
    {
        $r = $this->actingAs($annonceur)->postJson('/ads/campaigns', array_merge([
            'name' => 'Promo', 'objective' => 'traffic', 'total_budget' => 5000, 'starts_at' => now()->toDateString(),
            'headline' => 'Soldes', 'body' => 'Tout à -50 %', 'destination_url' => 'https://exemple.test/promo',
        ], $over));
        $r->assertCreated();
        return AdCampaign::findOrFail($r->json('id'));
    }

    private function activer(AdCampaign $c): void
    {
        $admin = $this->membre(0, 'admin');
        $this->actingAs($admin)->postJson("/admin/ads/{$c->id}/approve")->assertOk();
    }

    // ───── Retenue et remboursement ─────

    public function test_la_creation_retient_le_budget_et_demande_validation(): void
    {
        $a = $this->membre(20000);
        $c = $this->creerCampagne($a);

        $this->assertSame('pending_review', $c->status);
        $this->assertEquals(15000, $this->solde($a));
        $this->assertEquals(5000, (float) $c->budget_held);
        $this->assertSame(1, $c->adSets()->count());
        $this->assertSame(1, Ad::count());
    }

    public function test_solde_insuffisant_refuse_la_campagne_sans_rien_creer(): void
    {
        $a = $this->membre(1000);
        $this->actingAs($a)->postJson('/ads/campaigns', ['name' => 'X', 'objective' => 'traffic', 'total_budget' => 5000,
            'starts_at' => now()->toDateString(), 'headline' => 'T', 'destination_url' => 'https://exemple.test'])->assertStatus(400);
        $this->assertSame(0, AdCampaign::count());
        $this->assertEquals(1000, $this->solde($a));
    }

    public function test_destination_javascript_refusee(): void
    {
        $a = $this->membre(20000);
        $this->actingAs($a)->postJson('/ads/campaigns', ['name' => 'X', 'objective' => 'traffic', 'total_budget' => 5000,
            'starts_at' => now()->toDateString(), 'headline' => 'T', 'destination_url' => 'javascript:alert(1)'])->assertStatus(422);
    }

    public function test_le_rejet_rembourse_tout_une_seule_fois(): void
    {
        $a = $this->membre(20000);
        $c = $this->creerCampagne($a);
        $admin = $this->membre(0, 'moderator');

        $this->actingAs($admin)->postJson("/admin/ads/{$c->id}/reject", ['reason' => 'Contenu interdit'])->assertOk();
        $this->actingAs($admin)->postJson("/admin/ads/{$c->id}/reject", ['reason' => 'Encore'])->assertStatus(409);

        $this->assertEquals(20000, $this->solde($a));
        $this->assertSame('rejected', $c->fresh()->status);
    }

    public function test_l_annulation_rembourse_le_reste_non_depense(): void
    {
        $a = $this->membre(20000);
        $c = $this->creerCampagne($a);
        $this->activer($c);

        $this->actingAs($a)->postJson("/ads/campaigns/{$c->id}/action", ['action' => 'cancel'])->assertOk();
        $this->assertEquals(20000, $this->solde($a));
        $this->actingAs($a)->postJson("/ads/campaigns/{$c->id}/action", ['action' => 'cancel'])->assertStatus(409);
        $this->assertEquals(20000, $this->solde($a));
    }

    public function test_on_ne_gere_pas_la_campagne_d_un_autre(): void
    {
        $a = $this->membre(20000);
        $c = $this->creerCampagne($a);
        $this->actingAs($this->membre())->postJson("/ads/campaigns/{$c->id}/action", ['action' => 'cancel'])->assertForbidden();
    }

    // ───── Diffusion et facturation ─────

    public function test_une_campagne_non_approuvee_n_est_pas_diffusee(): void
    {
        $a = $this->membre(20000);
        $this->creerCampagne($a);
        $this->assertNull(app(AdService::class)->pickForFeed($this->membre()));
    }

    public function test_diffusion_clic_cpc_facture_une_fois_par_jour_et_par_membre(): void
    {
        $a = $this->membre(20000);
        $c = $this->creerCampagne($a);   // objectif traffic = CPC, 60 XOF
        $this->activer($c);
        $v = $this->membre();

        $this->actingAs($v);
        $pick = app(AdService::class)->pickForFeed($v);
        $this->assertSame('ad', $pick['kind']);
        $ad = $pick['ad'];

        // Impression : comptée, non facturée en CPC.
        $this->postJson("/ads/ad/{$ad->id}/impression")->assertOk()->assertJsonPath('counted', true);
        $this->postJson("/ads/ad/{$ad->id}/impression")->assertOk()->assertJsonPath('counted', false);
        $this->assertEquals(0, (float) $c->fresh()->total_spent);

        // Clic : facturé une fois, puis redirige vers l'annonceur.
        $this->get("/ads/ad/{$ad->id}/click")->assertRedirect("https://exemple.test/promo?atx={$ad->id}");
        $this->get("/ads/ad/{$ad->id}/click")->assertRedirect("https://exemple.test/promo?atx={$ad->id}");

        $c = $c->fresh();
        $this->assertEquals(60, (float) $c->total_spent);
        $this->assertSame(1, (int) $c->impressions);
        $this->assertSame(1, (int) $c->clicks);
        $this->assertSame(1, \DB::table('ad_daily_stats')->where('campaign_id', $c->id)->count());
        $this->assertEquals(60, (float) \DB::table('ad_daily_stats')->where('campaign_id', $c->id)->value('spent'));
    }

    public function test_impression_sans_diffusion_prealable_n_est_pas_facturee(): void
    {
        $a = $this->membre(20000);
        $c = $this->creerCampagne($a, ['objective' => 'awareness', 'destination_url' => null]);
        $this->activer($c);
        $ad = Ad::firstOrFail();

        $this->actingAs($this->membre())->postJson("/ads/ad/{$ad->id}/impression")->assertOk()->assertJsonPath('counted', false);
        $this->assertEquals(0, (float) $c->fresh()->total_spent);
    }

    public function test_cpm_facture_a_l_impression(): void
    {
        $a = $this->membre(20000);
        $c = $this->creerCampagne($a, ['objective' => 'awareness', 'destination_url' => null]);
        $this->activer($c);

        foreach (range(1, 3) as $i) {
            $v = $this->membre();
            $this->actingAs($v);
            $pick = app(AdService::class)->pickForFeed($v);
            $this->postJson("/ads/ad/{$pick['ad']->id}/impression")->assertJsonPath('counted', true);
        }
        $this->assertEqualsWithDelta(3.0, (float) $c->fresh()->total_spent, 0.0001);   // 3 × 1000 XOF / 1000
        $this->assertEquals(3, $c->fresh()->impressions);
    }

    public function test_l_annonceur_ne_se_voit_pas_sa_propre_annonce(): void
    {
        $a = $this->membre(20000);
        $this->activer($this->creerCampagne($a));
        $this->assertNull(app(AdService::class)->pickForFeed($a));
    }

    public function test_le_budget_epuise_ferme_la_campagne_et_rembourse_le_reste(): void
    {
        $a = $this->membre(20000);
        $c = $this->creerCampagne($a, ['total_budget' => 1000, 'objective' => 'traffic', 'bid_amount' => null]);
        $this->activer($c);
        $c->adSets()->first()->update(['bid_amount' => 400]);   // 1000 / 400 → 3 clics possibles

        $clics = 0;
        foreach (range(1, 5) as $i) {
            $v = $this->membre();
            $this->actingAs($v);
            $pick = app(AdService::class)->pickForFeed($v);
            if (!$pick) break;
            $this->get("/ads/ad/{$pick['ad']->id}/click");
            $clics++;
        }

        $c = $c->fresh();
        $this->assertSame('completed', $c->status);
        $this->assertEquals(1000, (float) $c->total_spent);   // 400 + 400 + 200 (plafonné au reste)
        $this->assertNotNull($c->refunded_at);
        $this->assertEquals(19000, $this->solde($a));         // 20000 − 1000 dépensés, jamais plus
    }

    public function test_plafond_journalier_respecte(): void
    {
        $a = $this->membre(20000);
        $c = $this->creerCampagne($a, ['daily_budget' => 500, 'total_budget' => 5000]);
        $this->activer($c);
        $c->adSets()->first()->update(['bid_amount' => 300]);

        $facture = 0;
        foreach (range(1, 4) as $i) {
            $v = $this->membre();
            $this->actingAs($v);
            if ($pick = app(AdService::class)->pickForFeed($v)) {
                $this->get("/ads/ad/{$pick['ad']->id}/click");
            }
        }
        $this->assertEquals(600, (float) $c->fresh()->total_spent);   // 2 clics acceptés, puis plafond atteint
    }

    public function test_la_tache_planifiee_ferme_les_campagnes_echues(): void
    {
        $a = $this->membre(20000);
        $c = $this->creerCampagne($a, ['ends_at' => now()->addDay()->toDateString()]);
        $this->activer($c);
        $c->update(['ends_at' => now()->subHour()]);

        $this->artisan('ads:settle')->assertSuccessful();
        $this->assertSame('completed', $c->fresh()->status);
        $this->assertEquals(20000, $this->solde($a));
    }

    public function test_stats_quotidiennes(): void
    {
        $a = $this->membre(20000);
        $c = $this->creerCampagne($a);
        $this->activer($c);
        $v = $this->membre();
        $this->actingAs($v);
        $pick = app(AdService::class)->pickForFeed($v);
        $this->get("/ads/ad/{$pick['ad']->id}/click");

        $r = $this->actingAs($a)->getJson("/ads/campaigns/{$c->id}/stats")->assertOk();
        $this->assertSame(1, $r->json('clicks'));
        $this->assertCount(1, $r->json('daily'));
    }

    public function test_le_fil_affiche_l_annonce_apres_le_4e_post(): void
    {
        $a = $this->membre(20000);
        $this->activer($this->creerCampagne($a, ['headline' => 'Offre spéciale XYZ']));
        $v = $this->membre();
        Post::factory()->count(5)->create(['user_id' => $v->id, 'privacy' => 'public']);

        $this->actingAs($v)->get('/')->assertOk()->assertSee('Offre spéciale XYZ')->assertSee('Sponsorisé');
    }

    public function test_page_facturation_et_tableau_de_bord(): void
    {
        $a = $this->membre(20000);
        $this->creerCampagne($a);
        $this->actingAs($a)->get('/ads/billing')->assertOk()->assertSee('Mouvements publicitaires')->assertSee('ADHOLD-C');
        $this->actingAs($a)->get('/ads')->assertOk()->assertSee('Créer une campagne');
    }

    // ───── Boost ─────

    public function test_boost_retient_budget_est_diffuse_puis_rembourse(): void
    {
        $a = $this->membre(20000);
        $post = Post::factory()->create(['user_id' => $a->id, 'privacy' => 'public']);

        $r = $this->actingAs($a)->postJson("/posts/{$post->id}/boost", ['budget' => 2000, 'duration_days' => 5])->assertCreated();
        $boost = PostBoost::findOrFail($r->json('id'));
        $this->assertEquals(18000, $this->solde($a));

        $this->assertSame('active', $boost->status, 'les contrôles automatiques passent : le boost démarre tout de suite');

        $v = $this->membre();
        $this->actingAs($v);
        $pick = app(AdService::class)->pickForFeed($v);
        $this->assertSame('boost', $pick['kind']);
        $this->postJson("/ads/boost/{$boost->id}/impression")->assertJsonPath('counted', true);
        $this->assertEqualsWithDelta(1.0, (float) $boost->fresh()->spent, 0.0001);
        $this->assertSame(1, (int) $boost->fresh()->reach);

        $this->actingAs($a)->postJson("/ads/boosts/{$boost->id}/cancel")->assertOk();
        $this->assertEqualsWithDelta(19999.0, $this->solde($a), 0.01);   // 20000 − 1 XOF réellement dépensé
    }

    public function test_boost_d_une_publication_privee_ou_d_autrui_refuse(): void
    {
        $a = $this->membre(20000);
        $privee = Post::factory()->create(['user_id' => $a->id, 'privacy' => 'only_me']);
        $this->actingAs($a)->postJson("/posts/{$privee->id}/boost", ['budget' => 2000, 'duration_days' => 5])->assertStatus(422);

        $autrui = Post::factory()->create(['user_id' => $this->membre()->id, 'privacy' => 'public']);
        $this->actingAs($a)->postJson("/posts/{$autrui->id}/boost", ['budget' => 2000, 'duration_days' => 5])->assertForbidden();
    }

    // ───── Gains créateurs ─────

    private function reel(User $u, int $vues): Reel
    {
        $post = Post::factory()->create(['user_id' => $u->id, 'privacy' => 'public']);
        return Reel::create(['user_id' => $u->id, 'post_id' => $post->id, 'video_path' => 'reels/x.mp4', 'views_count' => $vues]);
    }

    private function createur(int $reelViews = 0): array
    {
        $c = $this->membre();
        $p = CreatorProgram::create(['user_id' => $c->id, 'status' => 'active', 'approved_at' => now(), 'total_earnings' => 0]);
        $reel = $this->reel($c, $reelViews);
        return [$c, $p, $reel];
    }

    public function test_les_vues_sont_comptees_une_fois_par_membre_et_par_jour_hors_auteur(): void
    {
        [$c, , $reel] = $this->createur();
        $v = $this->membre();

        $this->actingAs($v)->postJson("/reels/{$reel->id}/view")->assertOk();
        $this->actingAs($v)->postJson("/reels/{$reel->id}/view")->assertOk();
        $this->actingAs($c)->postJson("/reels/{$reel->id}/view")->assertOk();
        $this->actingAs($this->membre())->postJson("/reels/{$reel->id}/view")->assertOk();

        $this->assertSame(2, (int) $reel->fresh()->views_count);
    }

    /** Rémunération par abonné : virtuelle jusqu'à la validation, et seulement avec les deux seuils. */
    public function test_les_gains_d_abonnes_restent_virtuels_jusqu_a_la_validation(): void
    {
        // La migration applique la décision du propriétaire : 2 XOF, 1000 abonnés, 4000 minutes éligibles
        $r = \App\Services\FinanceRates::current();
        $this->assertEquals([2, 1000, 4000], [$r['creator_rate_follower'], $r['creator_follower_min'], $r['creator_watch_minutes']]);
        // Seuils abaissés pour le test, comme le ferait l'administration
        \App\Services\FinanceRates::save(['creator_follower_min' => 3, 'creator_watch_minutes' => 2]);
        \App\Services\FinanceRates::apply();
        $c = $this->membre();                        // aucun programme créateur nécessaire
        $admin = $this->membre(0, 'admin');
        $svc = app(CreatorEarningsService::class);
        $suivre = fn () => \DB::table('follows')->insert(['follower_id' => $this->membre()->id, 'following_id' => $c->id, 'created_at' => now(), 'updated_at' => now()]);
        for ($i = 0; $i < 3; $i++) $suivre();

        // Trois abonnés, aucune minute : le montant s'affiche en virtuel mais ne peut pas être demandé
        $this->actingAs($c)->get('/creator')->assertOk()->assertSee('6 XOF')->assertSee('Visionnage éligible')->assertSee('Visionnage total');
        $this->actingAs($c)->postJson('/creator/follower-payout')->assertStatus(422);

        // Le temps d'un visiteur sans compte compte au total, pas au visionnage éligible
        $video = Post::factory()->create(['user_id' => $c->id, 'type' => 'video', 'privacy' => 'public']);
        auth()->logout();
        $this->postJson('/temps-de-lecture', ['temps' => [['post_id' => $video->id, 'seconds' => 300, 'debut' => true]]])->assertOk();
        $this->assertSame([5, 0], [$svc->followerProgress($c->id, 3)['total_minutes'], $svc->followerProgress($c->id, 3)['minutes']]);
        $this->actingAs($this->membre())->postJson('/temps-de-lecture', ['temps' => [['post_id' => $video->id, 'seconds' => 180, 'debut' => true]]])->assertOk();

        $this->actingAs($c)->postJson('/creator/follower-payout')->assertCreated()->assertJson(['amount' => 6]);
        $this->actingAs($c)->postJson('/creator/follower-payout')->assertStatus(422);      // une seule demande à la fois
        $this->assertEquals(0, $this->solde($c));                                          // rien sur le portefeuille
        $this->actingAs($this->membre())->post('/admin/finance/abonnes/'.\App\Models\FollowerPayoutRequest::first()->id.'/valider')->assertForbidden();

        $demande = \App\Models\FollowerPayoutRequest::first();
        $this->actingAs($admin)->get('/admin/finance')->assertOk()->assertSee('Gains d&#039;abonnés à valider', false);
        $this->actingAs($admin)->postJson("/admin/finance/abonnes/{$demande->id}/valider")->assertOk();
        $this->actingAs($admin)->postJson("/admin/finance/abonnes/{$demande->id}/valider")->assertStatus(422);
        $this->assertEquals(6, $this->solde($c));

        // Un nouvel abonné : seul celui-là est à payer ; un refus ne verse rien
        $suivre();
        $this->actingAs($c->fresh())->postJson('/creator/follower-payout')->assertCreated()->assertJson(['amount' => 2]);
        $seconde = \App\Models\FollowerPayoutRequest::latest('id')->first();
        $this->actingAs($admin)->postJson("/admin/finance/abonnes/{$seconde->id}/refuser", ['reason' => 'Comptes douteux'])->assertOk();
        $this->assertEquals(6, $this->solde($c));
        $this->assertEquals(2, $svc->followerProgress($c->id, 4)['pending_amount']);
    }

    public function test_versement_des_gains_une_fois_sans_doublon(): void
    {
        [$c, $p, $reel] = $this->createur(5000);   // 5000 vues acquises après l'inscription
        $svc = app(CreatorEarningsService::class);

        $this->assertEquals(500, $svc->accrue($p->fresh()));           // 5 × 100 XOF
        $this->assertEquals(500, $this->solde($c));
        $this->assertEquals(0, $svc->accrue($p->fresh()));             // rien de nouveau : aucun doublon
        $this->assertEquals(500, $this->solde($c));

        $reel->update(['views_count' => 7000]);
        $this->assertEquals(200, $svc->accrue($p->fresh()));
        $this->assertEquals(700, $this->solde($c));
        $this->assertEquals(700, (float) $p->fresh()->total_earnings);
        $this->assertDatabaseHas('creator_earnings', ['user_id' => $c->id, 'source' => 'reels', 'views' => 7000, 'amount' => 700]);
    }

    public function test_les_vues_anterieures_a_l_inscription_ne_sont_pas_payees(): void
    {
        $c = $this->membre();
        $this->reel($c, 50000);
        $this->actingAs($c);
        $svc = app(CreatorEarningsService::class);
        $vues = $svc->currentViews($c->id);
        $p = CreatorProgram::create(['user_id' => $c->id, 'status' => 'active', 'approved_at' => now(), 'total_earnings' => 0,
            'reel_views_paid' => $vues['reels'], 'watch_views_paid' => $vues['watch']]);

        $this->assertEquals(0, $svc->accrue($p));
    }

    public function test_la_commande_verse_et_active_les_inscriptions_eligibles(): void
    {
        [$c, $p, $reel] = $this->createur(2000);
        $this->artisan('creator:accrue')->assertSuccessful();
        $this->assertEquals(200, $this->solde($c));

        $pending = $this->membre();
        CreatorProgram::create(['user_id' => $pending->id, 'status' => 'pending', 'total_earnings' => 0]);
        $this->artisan('creator:accrue')->assertSuccessful();
        $this->assertSame('pending', $pending->creatorProgram->fresh()->status);   // pas encore éligible
    }

    public function test_tableau_de_bord_createur(): void
    {
        [$c] = $this->createur(3000);
        app(CreatorEarningsService::class)->accrue($c->creatorProgram);
        $this->actingAs($c)->get('/creator')->assertOk()->assertSee('Solde créateur');
    }

    /** Le studio est ouvert à tous ; l'argent affiché est celui réellement reçu, pas la somme payée par le public. */
    public function test_studio_createur_ouvert_a_tous_avec_montants_nets(): void
    {
        [$c, $fan] = [$this->membre(), $this->membre(5000)];
        $post = Post::create(['user_id' => $c->id, 'type' => 'video', 'content' => 'Ma première vidéo', 'privacy' => 'public', 'views_count' => 12]);
        $post->media()->create(['type' => 'video', 'path' => 'videos/essai.mp4']);
        Wallet::transfer(Wallet::forUser($fan), Wallet::forUser($c), 1000, 800, 'Cadeau', 'Cadeau reçu', 'BADGE-ESSAI', 'cadeau_live');
        Wallet::transfer(Wallet::forUser($fan), Wallet::forUser($c), 200, 190, 'Pourboire', 'Pourboire reçu', 'TIP-ESSAI', 'pourboire');

        $page = $this->actingAs($c)->get('/creator')->assertOk();
        $page->assertSee('Pas encore inscrit')->assertSee('Ma première vidéo')->assertSee('Total reçu : 990 XOF');
        $this->assertEquals([800, 190], [$page->viewData('earnings')['badges'], $page->viewData('earnings')['tips']]);

        CreatorProgram::create(['user_id' => $c->id, 'status' => 'pending', 'total_earnings' => 0]);
        $this->actingAs($c->fresh())->get('/creator')->assertOk()->assertSee('En attente')->assertDontSee('Pending');
    }
}
