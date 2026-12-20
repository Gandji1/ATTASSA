<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\PostBoost;
use App\Models\User;
use App\Models\Wallet;
use App\Services\Ads\AdService;
use App\Services\Ads\AudienceTargeting;
use App\Services\Ads\InterestClassifier;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Ciblage d'un boost façon Facebook : pays, région, ville, catégorie de personnes, centres d'intérêt, genre, âge. */
class BoostCiblageTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void { parent::setUp(); $this->seed(RolesSeeder::class); Cache::flush(); }

    private function membre(array $o = []): User
    {
        $u = User::factory()->create($o + ['ad_personalization' => true]); $u->assignRole('user'); return $u;
    }

    public function test_le_classeur_devine_les_interets_d_un_texte(): void
    {
        $this->assertContains('football', InterestClassifier::classify('Quel match hier soir ! Le gardien a sauvé le foot béninois'));
        $this->assertContains('cuisine', InterestClassifier::classify('Ma recette de sauce arachide avec du riz'));
        $this->assertSame([], InterestClassifier::classify('xyz'));
    }

    public function test_nettoyage_du_ciblage_ne_garde_que_des_valeurs_valides(): void
    {
        $a = AudienceTargeting::clean(['countries' => ['BJ', 'XX'], 'regions' => ['bj-zou', 'nope'], 'categories' => ['students', 'zzz'], 'interests' => ['musique', 'inconnu'], 'gender' => 'all', 'age_min' => 5, 'age_max' => 40]);
        $this->assertSame(['BJ'], $a['countries']);
        $this->assertSame(['bj-zou'], $a['regions']);
        $this->assertSame(['students'], $a['categories']);
        $this->assertSame(['musique'], $a['interests']);
        $this->assertArrayNotHasKey('gender', $a);
        $this->assertArrayNotHasKey('age_min', $a);
        $this->assertSame(40, $a['age_max']);
        $this->assertNull(AudienceTargeting::clean(['countries' => ['XX']]));
        $this->assertSame('Tout le monde', AudienceTargeting::summary(null));
        $this->assertStringContainsString('Bénin', AudienceTargeting::summary(['countries' => ['BJ'], 'interests' => ['musique']]));
    }

    public function test_pays_region_et_ville_sont_reconnus_depuis_le_profil(): void
    {
        $t = app(AudienceTargeting::class);
        $cotonou = $this->membre(['phone' => '+22997000001', 'current_city' => 'Cotonou']);
        $parakou = $this->membre(['phone' => '+22997000002', 'current_city' => 'Parakou, Bénin']);
        $lome = $this->membre(['phone' => '+22890000003', 'current_city' => 'Lomé']);
        $this->assertTrue($t->matches(['countries' => ['BJ']], $cotonou));
        $this->assertFalse($t->matches(['countries' => ['BJ']], $lome));
        $this->assertTrue($t->matches(['countries' => ['BJ', 'TG']], $lome));
        $this->assertTrue($t->matches(['regions' => ['bj-littoral']], $cotonou));
        $this->assertFalse($t->matches(['regions' => ['bj-littoral']], $parakou));
        $this->assertTrue($t->matches(['regions' => ['bj-borgou']], $parakou));
        $this->assertTrue($t->matches(['cities' => ['lome']], $lome));   // sans accent ni majuscule
    }

    public function test_categories_de_personnes(): void
    {
        $t = app(AudienceTargeting::class);
        $etu = $this->membre(['relationship_status' => 'Célibataire']);
        DB::table('user_work_education')->insert(['user_id' => $etu->id, 'type' => 'education', 'organization' => 'UAC', 'is_current' => true, 'privacy' => 'public', 'created_at' => now(), 'updated_at' => now()]);
        $couple = $this->membre(['relationship_status' => 'Marié(e)']);
        $this->assertTrue($t->matches(['categories' => ['students']], $etu));
        $this->assertTrue($t->matches(['categories' => ['single']], $etu));
        $this->assertFalse($t->matches(['categories' => ['students']], $couple));
        $this->assertTrue($t->matches(['categories' => ['couples']], $couple));
        $this->assertTrue($t->matches(['categories' => ['new_members']], $couple));   // compte créé à l'instant
        $this->assertFalse($t->matches(['categories' => ['entrepreneurs']], $couple));
        DB::table('pages')->insert(['user_id' => $couple->id, 'name' => 'Ma boutique', 'slug' => 'ma-boutique', 'category' => 'Commerce', 'created_at' => now(), 'updated_at' => now()]);
        Cache::flush();
        $this->assertTrue($t->matches(['categories' => ['entrepreneurs']], $couple));
    }

    public function test_interets_choisis_ou_devines_et_regles_ou_et(): void
    {
        $t = app(AudienceTargeting::class);
        $fan = $this->membre(['interests' => ['football', 'musique'], 'phone' => '+22997000010']);
        $curieux = $this->membre(['phone' => '+22997000011']);
        DB::table('user_interests')->insert(['user_id' => $curieux->id, 'interest' => 'cuisine', 'score' => 9]);
        DB::table('user_interests')->insert(['user_id' => $curieux->id, 'interest' => 'tech', 'score' => 2]);   // trop faible : ignoré
        $this->assertTrue($t->matches(['interests' => ['football']], $fan));
        $this->assertTrue($t->matches(['interests' => ['cuisine', 'agriculture']], $curieux));   // OU dans une rubrique
        $this->assertFalse($t->matches(['interests' => ['tech']], $curieux));
        $this->assertFalse($t->matches(['interests' => ['football'], 'countries' => ['TG']], $fan));   // ET entre rubriques
        $this->assertTrue($t->matches(['interests' => ['football'], 'countries' => ['BJ']], $fan));
    }

    public function test_sans_consentement_aucun_ciblage_n_atteint_le_membre_mais_le_non_cible_oui(): void
    {
        $t = app(AudienceTargeting::class);
        $refus = $this->membre(['ad_personalization' => false, 'interests' => ['football'], 'phone' => '+22997000020']);
        $this->assertFalse($t->matches(['interests' => ['football']], $refus));
        $this->assertFalse($t->matches(['countries' => ['BJ']], $refus));
        $this->assertTrue($t->matches(null, $refus));
        $this->assertTrue($t->matches(['countries' => []], $refus));
    }

    public function test_un_boost_cible_n_est_servi_qu_aux_membres_correspondants(): void
    {
        $annonceur = $this->membre(); Wallet::forUser($annonceur)->credit(5000, 'Recharge');
        $p = Post::factory()->create(['user_id' => $annonceur->id, 'privacy' => 'public']);
        $r = $this->actingAs($annonceur)->postJson("/posts/{$p->id}/boost", ['budget' => 500, 'duration_minutes' => 60, 'audience' => ['interests' => ['football'], 'countries' => ['BJ', 'ZZ']]])->assertCreated();
        $b = PostBoost::findOrFail($r->json('id'));
        $this->assertEqualsCanonicalizing(['interests' => ['football'], 'countries' => ['BJ']], $b->audience);
        $this->assertSame(['BJ'], $b->audience['countries']);
        $fan = $this->membre(['interests' => ['football'], 'phone' => '+22997000030']);
        $autre = $this->membre(['interests' => ['cuisine'], 'phone' => '+22997000031']);
        $svc = app(AdService::class);
        $this->assertSame('boost', $svc->pickForFeed($fan)['kind'] ?? null);
        Cache::flush();
        $this->assertNull($svc->pickForFeed($autre));
    }

    public function test_estimation_en_direct_masque_les_tout_petits_chiffres(): void
    {
        $this->membre(['interests' => ['football'], 'phone' => '+22997000040']);
        $this->membre(['interests' => ['football'], 'phone' => '+22997000041']);
        $this->membre(['ad_personalization' => false, 'interests' => ['football'], 'phone' => '+22997000042']);
        $m = $this->membre();
        $r = $this->actingAs($m)->postJson('/ads/audience-estimate', ['audience' => ['interests' => ['football']]])->assertOk();
        $this->assertSame('moins de 20', $r->json('match_label'));
        $this->assertSame(0, $r->json('match'));
        $this->assertTrue($r->json('targeted'));
        $this->assertSame(4, $r->json('total'));
        $this->assertSame(3, $r->json('targetable'));
        $tout = $this->actingAs($m)->postJson('/ads/audience-estimate', ['audience' => []])->assertOk();
        $this->assertFalse($tout->json('targeted'));
        $this->assertSame(4, $tout->json('match'));
        // Beaucoup de membres correspondants : chiffre exact affiché
        User::factory()->count(25)->create(['ad_personalization' => true, 'interests' => ['football']])->each->assignRole('user');
        $this->assertSame(27, $this->actingAs($m)->postJson('/ads/audience-estimate', ['audience' => ['interests' => ['football']]])->json('match'));
    }

    public function test_options_du_formulaire_et_inscription_avec_interets(): void
    {
        $o = $this->actingAs($this->membre())->getJson('/ads/targeting-options')->assertOk()->json();
        $this->assertGreaterThanOrEqual(15, count($o['interests']));
        $this->assertNotEmpty($o['countries']); $this->assertNotEmpty($o['regions']); $this->assertNotEmpty($o['categories']);
        auth()->logout();
        $this->post('/register', ['first_name' => 'Ami', 'last_name' => 'Test', 'phone' => '+22961000099', 'password' => 'secret123', 'password_confirmation' => 'secret123', 'birth_date' => '1995-05-05', 'gender' => 'female', 'terms' => 1, 'interests' => ['musique', 'mode']])->assertSessionHasNoErrors();
        $this->assertSame(['musique', 'mode'], User::where('phone', '+22961000099')->first()->interests);
        $this->post('/logout');
        $this->post('/register', ['first_name' => 'Ami', 'last_name' => 'Test', 'phone' => '+22961000098', 'password' => 'secret123', 'password_confirmation' => 'secret123', 'birth_date' => '1995-05-05', 'terms' => 1, 'interests' => ['nimporte']])->assertSessionHasErrors('interests.0');
    }

    public function test_le_membre_modifie_ses_centres_d_interet_dans_son_profil(): void
    {
        $u = $this->membre();
        $this->actingAs($u)->putJson('/profile/interests', ['interests' => ['jeux', 'tech', 'jeux']])->assertOk();
        $this->assertSame(['jeux', 'tech'], $u->fresh()->interests);
        $this->actingAs($u)->putJson('/profile/interests', ['interests' => ['a', 'b']])->assertStatus(422);
        $this->actingAs($u)->putJson('/profile/interests', ['interests' => array_slice(array_keys(config('targeting.interests')), 0, 9)])->assertStatus(422);
        $this->actingAs($u)->putJson('/profile/interests', ['interests' => []])->assertOk();
        $this->assertNull($u->fresh()->interests);
        $this->actingAs($u)->get('/profile/edit')->assertOk()->assertSee('Centres d', false);
    }

    public function test_la_commande_deduit_les_interets_de_ce_que_le_membre_regarde_avec_son_consentement(): void
    {
        $auteur = $this->membre();
        $foot = Post::factory()->count(3)->create(['user_id' => $auteur->id, 'content' => 'Super match de football, le gardien est incroyable', 'privacy' => 'public']);
        $lecteur = $this->membre(); $prive = $this->membre(['ad_personalization' => false]);
        foreach ([$lecteur, $prive] as $u) {
            foreach ($foot as $post) {
                DB::table('post_impressions')->insert(['post_id' => $post->id, 'user_id' => $u->id, 'day' => now()->toDateString(), 'hits' => 1]);
                DB::table('reactions')->insert(['user_id' => $u->id, 'reactable_type' => Post::class, 'reactable_id' => $post->id, 'type' => 'like', 'created_at' => now(), 'updated_at' => now()]);
            }
        }
        $this->artisan('interests:refresh')->assertSuccessful();
        $this->assertSame(9, (int) DB::table('user_interests')->where('user_id', $lecteur->id)->where('interest', 'football')->value('score'));   // 3 publications × 3 points (la réaction l'emporte sur la simple vue)
        $this->assertSame(0, DB::table('user_interests')->where('user_id', $prive->id)->count());
        $this->assertTrue(app(AudienceTargeting::class)->matches(['interests' => ['football']], $lecteur->fresh()));
        // Retrait du consentement : les intérêts déduits disparaissent
        $lecteur->forceFill(['ad_personalization' => false])->save();
        $this->artisan('interests:refresh')->assertSuccessful();
        $this->assertSame(0, DB::table('user_interests')->where('user_id', $lecteur->id)->count());
    }
}
