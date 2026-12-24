<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\PostBoost;
use App\Models\Report;
use App\Models\User;
use App\Models\Wallet;
use App\Services\Ads\AdService;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/** Boost en libre-service dès 25 XOF, dès 30 minutes : démarrage automatique, pause/reprise, arrêt remboursé, résultats, contrôle admin. */
class BoostLibreServiceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void { parent::setUp(); $this->seed(RolesSeeder::class); Cache::flush(); }

    private function membre(float $solde = 0, string $role = 'user'): User
    {
        $u = User::factory()->create(); $u->assignRole($role);
        if ($solde > 0) Wallet::forUser($u)->credit($solde, 'Recharge de test');
        return $u;
    }
    private function solde(User $u): float { return (float) Wallet::forUser($u)->fresh()->balance; }
    private function publi(User $u, array $o = []): Post { return Post::factory()->create(['user_id' => $u->id, 'privacy' => 'public'] + $o); }
    private function booster(User $u, Post $p, array $o = [])
    {
        return $this->actingAs($u)->postJson("/posts/{$p->id}/boost", $o + ['budget' => 200, 'duration_days' => 3]);
    }

    public function test_le_minimum_est_25_francs(): void
    {
        $a = $this->membre(5000); $p = $this->publi($a);
        $this->booster($a, $p, ['budget' => 24])->assertStatus(422);
        $this->assertEquals(5000, $this->solde($a));
        $r = $this->booster($a, $p, ['budget' => 25])->assertCreated();
        $this->assertSame('active', $r->json('status'));
        $this->assertEquals(4975, $this->solde($a));
    }

    public function test_un_boost_peut_durer_30_minutes_et_se_termine_a_l_heure(): void
    {
        $a = $this->membre(1000); $p = $this->publi($a);
        $this->booster($a, $p, ['budget' => 50, 'duration_days' => null, 'duration_minutes' => 29])->assertStatus(422);
        $r = $this->booster($a, $p, ['budget' => 50, 'duration_days' => null, 'duration_minutes' => 30])->assertCreated();
        $b = PostBoost::findOrFail($r->json('id'));
        $this->assertSame(30, $b->durationMinutes());
        $this->assertSame('30 min', $b->durationLabel());
        $this->assertSame(1, (int) $b->duration_days);
        $this->assertEqualsWithDelta(1800, $b->starts_at->diffInSeconds($b->ends_at), 5);
        $this->assertEquals(950, $this->solde($a));
        $this->assertTrue($a->notifications()->where('data->type', 'boost_started')->get()->contains(fn ($n) => str_contains($n->data['message'], '30 min')));
        // La durée écoulée : le boost est clôturé et le non-dépensé remboursé
        PostBoost::whereKey($b->id)->update(['ends_at' => now()->subMinute()]);
        app(AdService::class)->settleFinished();
        $this->assertSame('completed', $b->fresh()->status);
        $this->assertEquals(1000, $this->solde($a));
    }

    public function test_les_durees_en_jours_restent_acceptees_et_libelles(): void
    {
        $a = $this->membre(5000); $p = $this->publi($a);
        $b = PostBoost::findOrFail($this->booster($a, $p, ['budget' => 100, 'duration_days' => 3])->json('id'));
        $this->assertSame(4320, $b->durationMinutes());
        $this->assertSame('3 jours', $b->durationLabel());
        $this->assertSame('3 h', (new PostBoost(['duration_minutes' => 180]))->durationLabel());
        $this->assertSame('1,5 h', (new PostBoost(['duration_minutes' => 90]))->durationLabel());
        $this->assertSame('2 jours', (new PostBoost(['duration_days' => 2]))->durationLabel());
    }

    public function test_le_boost_demarre_tout_de_suite_et_previent_l_annonceur(): void
    {
        $a = $this->membre(5000); $p = $this->publi($a);
        $r = $this->booster($a, $p, ['budget' => 500, 'duration_days' => 7])->assertCreated();
        $b = PostBoost::findOrFail($r->json('id'));
        $this->assertSame('active', $b->status);
        $this->assertTrue($b->auto_approved);
        $this->assertNotNull($b->starts_at);
        $this->assertEqualsWithDelta(7 * 86400, $b->starts_at->diffInSeconds($b->ends_at), 5);
        $this->assertTrue($a->notifications()->where('data->type', 'boost_started')->exists());
    }

    public function test_publication_signalee_ou_demarrage_automatique_coupe_passent_par_l_examen(): void
    {
        $a = $this->membre(5000); $p = $this->publi($a);
        Report::create(['reporter_id' => $this->membre()->id, 'reportable_type' => Post::class, 'reportable_id' => $p->id, 'reason' => 'spam', 'status' => 'pending']);
        $this->assertSame('pending_review', $this->booster($a, $p)->assertCreated()->json('status'));

        $b = $this->membre(5000); $q = $this->publi($b);
        config(['monetization.ads.boost_auto_approve' => false]);
        $this->assertSame('pending_review', $this->booster($b, $q)->assertCreated()->json('status'));
    }

    public function test_rebooster_une_publication_ajoute_le_budget_et_la_duree_au_boost_en_cours(): void
    {
        $a = $this->membre(5000); $p = $this->publi($a);
        // 48 h lancées…
        $this->booster($a, $p, ['budget' => 500, 'duration_minutes' => 2880])->assertCreated();
        $b = PostBoost::where('post_id', $p->id)->firstOrFail();
        $this->assertEquals('active', $b->status);

        // … il en reste 24 quand l'annonceur rajoute 48 h et 800 XOF
        $b->forceFill(['ends_at' => now()->addDay()])->save();
        $fin = $b->ends_at->copy();
        $r = $this->booster($a, $p, ['budget' => 800, 'duration_minutes' => 2880])->assertCreated();

        $this->assertEquals($b->id, $r->json('id'), 'c\'est le même boost qui continue, pas un second');
        $this->assertEquals(1, $r->json('topups_count'));
        $this->assertEquals(1, PostBoost::where('post_id', $p->id)->count(), 'un seul boost sur la publication');

        $b->refresh();
        $this->assertEquals(1300, (float) $b->budget_held, 'le budget s\'additionne');
        $this->assertEquals(5760, $b->durationMinutes(), 'la durée s\'additionne');
        $this->assertEquals($fin->addMinutes(2880)->timestamp, $b->ends_at->timestamp, 'la fin est repoussée de 48 h');
        $this->assertEquals(3700, $this->solde($a), 'les deux paiements sont prélevés');
        $this->assertEquals('active', $b->status, 'la diffusion n\'a pas été interrompue');

        // La recette suit le total encaissé
        $this->assertEqualsWithDelta(1300, (float) \App\Models\PlatformRevenue::where('reference', 'BOOST-B'.$b->id)->value('gross'), 0.01);
    }

    public function test_un_boost_termine_ne_se_recharge_pas_mais_un_nouveau_demarre(): void
    {
        $a = $this->membre(5000); $p = $this->publi($a);
        $this->booster($a, $p, ['budget' => 300, 'duration_minutes' => 60])->assertCreated();
        $premier = PostBoost::where('post_id', $p->id)->firstOrFail();
        $premier->forceFill(['status' => 'completed'])->save();

        $this->booster($a, $p, ['budget' => 300, 'duration_minutes' => 60])->assertCreated();
        $this->assertEquals(2, PostBoost::where('post_id', $p->id)->count(), 'un boost terminé laisse place à un nouveau');
    }

    public function test_le_ciblage_est_nettoye(): void
    {
        $a = $this->membre(5000); $p = $this->publi($a);
        $r = $this->booster($a, $p, ['audience' => ['gender' => 'all', 'age_min' => 40, 'age_max' => 20, 'cities' => ['Cotonou', '']]])->assertCreated();
        $aud = PostBoost::find($r->json('id'))->audience;
        $this->assertSame(['age_min' => 20, 'age_max' => 40, 'cities' => ['Cotonou']], $aud);
        $this->booster($a, $this->publi($a), ['audience' => ['age_min' => 5]])->assertStatus(422);
    }

    public function test_pause_et_reprise_rendent_la_duree_et_arretent_la_diffusion(): void
    {
        $a = $this->membre(5000); $p = $this->publi($a);
        $id = $this->booster($a, $p, ['budget' => 500])->json('id');
        $fin = PostBoost::find($id)->ends_at;

        $this->actingAs($a)->postJson("/ads/boosts/{$id}/pause")->assertOk()->assertJsonPath('status', 'paused');
        $this->assertNull(app(AdService::class)->pickForFeed($this->membre()), 'un boost en pause n\'est pas diffusé');
        $this->actingAs($a)->postJson("/ads/boosts/{$id}/pause")->assertStatus(409);

        $this->travel(2)->hours();
        $this->actingAs($a)->postJson("/ads/boosts/{$id}/resume")->assertOk()->assertJsonPath('status', 'active');
        $this->assertEqualsWithDelta(7200, $fin->diffInSeconds(PostBoost::find($id)->ends_at), 5);

        $autre = $this->membre();
        $this->actingAs($autre)->postJson("/ads/boosts/{$id}/pause")->assertForbidden();
    }

    public function test_arret_rembourse_le_reliquat_et_envoie_le_bilan(): void
    {
        $a = $this->membre(5000); $p = $this->publi($a);
        $id = $this->booster($a, $p, ['budget' => 500])->json('id');
        $v = $this->membre(); $this->actingAs($v);
        $this->assertSame('boost', app(AdService::class)->pickForFeed($v)['kind']);
        $this->postJson("/ads/boost/{$id}/impression")->assertJsonPath('counted', true);

        $this->actingAs($a)->postJson("/ads/boosts/{$id}/cancel")->assertOk();
        $this->assertEqualsWithDelta(4999.0, $this->solde($a), 0.01);   // 1 XOF réellement dépensé
        $n = $a->notifications()->where('data->type', 'boost_cancelled')->first();
        $this->assertNotNull($n);
        $this->assertStringContainsString('1 personne', $n->data['message']);
    }

    public function test_la_publication_boostee_est_marquee_sponsorisee_et_les_frais_sont_une_recette(): void
    {
        $a = $this->membre(5000); $p = $this->publi($a);
        $id = $this->booster($a, $p, ['budget' => 500])->json('id');
        $this->assertTrue((bool) $p->fresh()->is_sponsored, 'la publication doit porter la mention Sponsorisé');
        $this->actingAs($a)->get("/posts/{$p->id}")->assertOk()->assertSee('Sponsorisé', false);

        // Pause : la mention disparaît, elle revient à la reprise
        $this->actingAs($a)->postJson("/ads/boosts/{$id}/pause")->assertOk();
        $this->assertFalse((bool) $p->fresh()->is_sponsored);
        $this->actingAs($a)->postJson("/ads/boosts/{$id}/resume")->assertOk();
        $this->assertTrue((bool) $p->fresh()->is_sponsored);

        // Le paiement EST la recette : la totalité du budget, dès le lancement, sans attendre la diffusion
        $r = \App\Models\PlatformRevenue::where('reference', 'BOOST-B'.$id)->firstOrFail();
        $this->assertSame('boost_publication', $r->source);
        $this->assertSame($a->id, $r->payer_id);
        $this->assertEqualsWithDelta(500.0, (float) $r->gross, 0.01);
        $this->assertEqualsWithDelta(500.0, (float) $r->commission, 0.01);
        $this->assertEqualsWithDelta(0.0, (float) $r->payee_amount, 0.01);

        $v = $this->membre(); $this->actingAs($v);
        app(AdService::class)->pickForFeed($v);
        $this->postJson("/ads/boost/{$id}/impression")->assertJsonPath('counted', true);
        PostBoost::whereKey($id)->update(['spent' => 120]);
        app(AdService::class)->inscrireRecette('boost', PostBoost::find($id));

        // La diffusion ne change pas la recette : elle était déjà acquise en entier
        $r->refresh();
        $this->assertEqualsWithDelta(500.0, (float) $r->commission, 0.01);
        app(AdService::class)->inscrireRecette('boost', PostBoost::find($id));
        $this->assertSame(1, \App\Models\PlatformRevenue::where('reference', 'BOOST-B'.$id)->count());

        // Arrêt : la mention tombe, le reliquat est rendu et vient EN DÉDUCTION de la recette
        $this->actingAs($a)->postJson("/ads/boosts/{$id}/cancel")->assertOk();
        $this->assertFalse((bool) $p->fresh()->is_sponsored);
        $this->assertEqualsWithDelta(4880.0, $this->solde($a), 0.01);
        $r->refresh();
        $this->assertEqualsWithDelta(380.0, (float) $r->payee_amount, 0.01);     // rendu à l'annonceur
        $this->assertEqualsWithDelta(120.0, (float) $r->commission, 0.01);       // réellement gardé
    }

    public function test_un_boost_arrive_a_terme_garde_la_recette_et_rend_le_reliquat(): void
    {
        $a = $this->membre(5000); $p = $this->publi($a);
        $id = $this->booster($a, $p, ['budget' => 500])->json('id');
        // L'écriture existe dès le lancement, recette intégrale : l'argent a quitté le portefeuille
        $ligne = \App\Models\PlatformRevenue::where('reference', 'BOOST-B'.$id)->firstOrFail();
        $this->assertEqualsWithDelta(500.0, (float) $ligne->gross, 0.01);
        $this->assertEqualsWithDelta(500.0, (float) $ligne->commission, 0.01);

        // Le boost atteint sa fin après avoir diffusé 275 : le passage périodique le clôt
        PostBoost::whereKey($id)->update(['spent' => 275, 'ends_at' => now()->subMinute()]);
        app(AdService::class)->settleFinished();

        $ligne->refresh();
        $this->assertSame('completed', PostBoost::find($id)->status);
        $this->assertEqualsWithDelta(225.0, (float) $ligne->payee_amount, 0.01);   // reliquat rendu
        $this->assertEqualsWithDelta(275.0, (float) $ligne->commission, 0.01);     // recette réellement gardée
        $this->assertEqualsWithDelta(4725.0, $this->solde($a), 0.01);              // 5000 − 500 + 225

        app(AdService::class)->settleFinished();                                   // deuxième passage : pas de doublon
        $this->assertSame(1, \App\Models\PlatformRevenue::where('reference', 'BOOST-B'.$id)->count());
    }

    public function test_l_administration_montre_les_recettes_de_boost_et_les_references(): void
    {
        $a = $this->membre(5000); $p = $this->publi($a);
        $id = $this->booster($a, $p, ['budget' => 500])->json('id');
        PostBoost::whereKey($id)->update(['spent' => 300]);
        app(AdService::class)->inscrireRecette('boost', PostBoost::find($id));

        $admin = $this->membre(0, 'super-admin');
        $this->actingAs($admin)->get('/admin/finance')->assertOk()
            ->assertSee('Boosts et publicités')
            ->assertSee('ADHOLD-B')
            ->assertSee('300');                                   // recette inscrite ce mois
        $this->actingAs($admin)->get('/admin/ads')->assertOk()
            ->assertSee('Recette inscrite', false)
            ->assertSee('ADHOLD-B'.$id);
    }

    public function test_le_budget_epuise_termine_le_boost_avec_bilan_et_sans_reliquat(): void
    {
        $a = $this->membre(5000); $p = $this->publi($a);
        $id = $this->booster($a, $p, ['budget' => 200, 'duration_days' => 1])->json('id');
        PostBoost::whereKey($id)->update(['spent' => 199.5]);   // presque épuisé
        $v = $this->membre(); $this->actingAs($v);
        app(AdService::class)->pickForFeed($v);
        $this->postJson("/ads/boost/{$id}/impression")->assertJsonPath('counted', true);
        $this->assertSame('completed', PostBoost::find($id)->status);
        $this->assertTrue($a->notifications()->where('data->type', 'boost_finished')->exists());
        $this->assertEqualsWithDelta(4800.0, $this->solde($a), 0.01);
    }

    public function test_mes_boosts_affiche_les_resultats_et_le_detail_est_prive(): void
    {
        $a = $this->membre(5000); $p = $this->publi($a);
        $id = $this->booster($a, $p, ['budget' => 500])->json('id');
        $this->actingAs($a)->get('/ads/boosts')->assertOk()->assertSee('Mes boosts')->assertSee('En diffusion');
        $this->actingAs($a)->getJson("/ads/boosts/{$id}/stats")->assertOk()->assertJsonPath('status', 'active');
        $this->actingAs($this->membre())->getJson("/ads/boosts/{$id}/stats")->assertForbidden();
    }

    public function test_un_administrateur_peut_arreter_un_boost_et_l_annonceur_est_rembourse(): void
    {
        $a = $this->membre(5000); $p = $this->publi($a);
        $id = $this->booster($a, $p, ['budget' => 1000])->json('id');
        $admin = $this->membre(0, 'admin');
        $this->actingAs($admin)->postJson("/admin/boosts/{$id}/stop", [])->assertStatus(422);
        $this->actingAs($admin)->postJson("/admin/boosts/{$id}/stop", ['reason' => 'Contenu trompeur'])->assertOk();
        $this->assertSame('rejected', PostBoost::find($id)->status);
        $this->assertEquals(5000, $this->solde($a));
        $n = $a->notifications()->where('data->type', 'boost_rejected')->first();
        $this->assertStringContainsString('Contenu trompeur', $n->data['message']);
        $this->actingAs($this->membre())->postJson("/admin/boosts/{$id}/stop", ['reason' => 'x'])->assertForbidden();
    }

    public function test_l_administrateur_regle_le_minimum_du_boost(): void
    {
        $admin = $this->membre(0, 'admin');
        $base = ['live_gift' => 20, 'stars' => 20, 'page_subscription' => 15, 'event_ticket' => 5, 'tip' => 5, 'withdrawal_fee' => 0, 'withdrawal_min' => 5000];
        $this->actingAs($admin)->post('/admin/finance/rates', $base + ['boost_min' => 300, 'boost_auto' => 0, 'ads_cpm' => 800, 'ads_cpc' => 50, 'ads_min_budget' => 1000])->assertSessionHasNoErrors();
        \App\Services\FinanceRates::apply();
        $this->assertSame(300, (int) config('monetization.ads.boost_min_budget'));
        $this->assertFalse((bool) config('monetization.ads.boost_auto_approve'));
        $this->assertEquals(800, config('monetization.ads.cpm'));
        $a = $this->membre(5000); $p = $this->publi($a);
        $this->booster($a, $p, ['budget' => 250])->assertStatus(422);
        $this->assertSame('pending_review', $this->booster($a, $p, ['budget' => 300])->assertCreated()->json('status'));
    }
    public function test_le_formulaire_de_boost_enregistre_un_numero_whatsapp_et_le_bouton_apparait(): void
    {
        $a = $this->membre(5000); $p = $this->publi($a);
        $r = $this->booster($a, $p, ['budget' => 500, 'whatsapp_number' => '97 00 00 11', 'whatsapp_message' => 'Bonjour, quel est le prix ?'])->assertCreated();
        $b = PostBoost::findOrFail($r->json('id'));
        $this->assertSame('+22997000011', $b->whatsapp_number);
        $this->assertStringStartsWith('https://wa.me/22997000011?text=', $b->whatsappUrl());
        $this->assertStringContainsString(rawurlencode('Bonjour, quel est le prix ?'), $b->whatsappUrl());
        // Sous la publication sponsorisée et sur la page de la publication
        $this->actingAs($this->membre())->get('/posts/'.$p->id)->assertOk()->assertSee('Écrire sur WhatsApp')->assertSee('/boosts/'.$b->id.'/whatsapp', false);
        $this->get('/boosts/'.$b->id.'/whatsapp')->assertRedirect($b->whatsappUrl());
        $this->assertSame(1, $b->fresh()->whatsapp_clicks);
    }

    public function test_numero_whatsapp_invalide_refuse_sans_debiter_et_sans_numero_pas_de_bouton(): void
    {
        $a = $this->membre(5000); $p = $this->publi($a);
        $this->booster($a, $p, ['budget' => 500, 'whatsapp_number' => 'abc'])->assertStatus(422);
        $this->assertEquals(5000, $this->solde($a));
        $b = PostBoost::findOrFail($this->booster($a, $p, ['budget' => 500])->assertCreated()->json('id'));
        $this->assertNull($b->whatsappUrl());
        $this->actingAs($this->membre())->get('/posts/'.$p->id)->assertOk()->assertDontSee('Écrire sur WhatsApp');
        $this->get('/boosts/'.$b->id.'/whatsapp')->assertNotFound();
    }

    public function test_l_annonceur_modifie_ou_retire_son_numero_whatsapp_et_seul_lui(): void
    {
        $a = $this->membre(5000); $p = $this->publi($a);
        $id = $this->booster($a, $p, ['budget' => 500])->json('id');
        $this->actingAs($a)->postJson("/ads/boosts/{$id}/whatsapp", ['whatsapp_number' => '+22961000000'])->assertOk()->assertJsonPath('whatsapp_number', '+22961000000');
        $this->actingAs($a)->postJson("/ads/boosts/{$id}/whatsapp", ['whatsapp_number' => 'xx'])->assertStatus(422);
        $this->actingAs($this->membre())->postJson("/ads/boosts/{$id}/whatsapp", ['whatsapp_number' => '+22961000001'])->assertForbidden();
        $this->actingAs($a)->postJson("/ads/boosts/{$id}/whatsapp", ['whatsapp_number' => ''])->assertOk();
        $this->assertNull(PostBoost::find($id)->whatsapp_number);
    }

    public function test_le_bouton_booster_est_visible_sous_ses_publications_publiques_seulement(): void
    {
        $a = $this->membre(5000); $p = $this->publi($a); $autre = $this->membre();
        $this->actingAs($a)->get('/posts/'.$p->id)->assertOk()->assertSee('post-action-boost', false)->assertSee('Booster');
        $this->actingAs($autre)->get('/posts/'.$p->id)->assertOk()->assertDontSee('post-action-boost', false);
        $privee = Post::factory()->create(['user_id' => $a->id, 'privacy' => 'only_me']);
        $this->actingAs($a)->get('/posts/'.$privee->id)->assertOk()->assertDontSee('post-action-boost', false);
    }
}
