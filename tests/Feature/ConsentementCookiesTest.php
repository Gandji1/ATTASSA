<?php

namespace Tests\Feature;

use App\Models\Ad;
use App\Models\AdAccount;
use App\Models\CookieConsent;
use App\Models\User;
use App\Services\Ads\AdService;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Bandeau et journal de consentement, pages légales réelles, ciblage publicitaire soumis au consentement, polices locales. */
class ConsentementCookiesTest extends TestCase
{
    use RefreshDatabase;

    private const VISITEUR = 'abcdef0123456789abcdef0123456789';

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
    }

    private function membre(array $attrs = []): User
    {
        $u = User::factory()->create($attrs); $u->assignRole('user');
        return $u;
    }

    public function test_le_bandeau_est_present_pour_les_visiteurs_et_les_membres(): void
    {
        $this->get('/login')->assertOk()->assertSee('data-cookie-banner', false)->assertSee('data-cookie-refuse', false)->assertSee('data-cookie-accept', false);
        $this->actingAs($this->membre())->get('/')->assertOk()->assertSee('data-cookie-banner', false);
    }

    public function test_le_refus_est_aussi_direct_que_l_acceptation(): void
    {
        $html = $this->get('/login')->getContent();
        $this->assertStringContainsString('Tout refuser', $html);
        $this->assertStringContainsString('Tout accepter', $html);
        $this->assertStringContainsString('data-cookie-ads', $html);   // la case n'est jamais cochée d'avance
        $this->assertDoesNotMatchRegularExpression('/data-cookie-ads[^>]*checked/', $html);
    }

    public function test_un_visiteur_enregistre_son_choix_sans_adresse_ip_en_clair(): void
    {
        $this->postJson('/cookies/consent', ['ads' => true, 'visitor' => self::VISITEUR], ['REMOTE_ADDR' => '203.0.113.9'])->assertOk()->assertJson(['ads' => true]);
        $c = CookieConsent::firstOrFail();
        $this->assertNull($c->user_id);
        $this->assertTrue($c->ads);
        $this->assertSame(CookieConsent::POLICY_VERSION, $c->policy_version);
        $this->assertStringNotContainsString('203.0.113.9', json_encode($c->getAttributes()));
        $this->assertSame(64, strlen($c->ip_hash));
    }

    public function test_le_choix_d_un_membre_est_rattache_a_son_compte_et_modifiable(): void
    {
        $u = $this->membre();
        $this->assertNull($u->ad_personalization);
        $this->actingAs($u)->postJson('/cookies/consent', ['ads' => true, 'visitor' => self::VISITEUR])->assertOk();
        $this->assertTrue($u->fresh()->ad_personalization);
        $this->actingAs($u)->postJson('/cookies/consent', ['ads' => false, 'visitor' => self::VISITEUR])->assertOk();
        $this->assertFalse($u->fresh()->ad_personalization);
        $this->assertSame(2, CookieConsent::where('user_id', $u->id)->count(), 'chaque réponse est journalisée');
    }

    public function test_les_donnees_invalides_sont_refusees(): void
    {
        $this->postJson('/cookies/consent', ['visitor' => self::VISITEUR])->assertStatus(422);
        $this->postJson('/cookies/consent', ['ads' => true, 'visitor' => '<script>'])->assertStatus(422);
        $this->postJson('/cookies/consent', ['ads' => 'peut-être', 'visitor' => self::VISITEUR])->assertStatus(422);
        $this->assertSame(0, CookieConsent::count());
    }

    public function test_le_bandeau_reprend_le_choix_du_compte_sur_un_autre_appareil(): void
    {
        $u = $this->membre(['ad_personalization' => false]);
        $this->actingAs($u)->get('/')->assertSee('cookieConsent(false,', false);
        $v = $this->membre();
        $this->actingAs($v)->get('/')->assertSee('cookieConsent(null,', false);
    }

    public function test_les_pages_legales_sont_reelles(): void
    {
        foreach (['/privacy', '/terms', '/cookies'] as $url) {
            $this->get($url)->assertOk()->assertDontSee('Texte juridique à fournir');
        }
        $this->get('/cookies')->assertSee('trusted_device')->assertSee(config('session.cookie'))->assertSee('data-open-cookie-settings', false);
        $this->get('/privacy')->assertSee('Vos droits')->assertSee('CinetPay');
        $this->get('/terms')->assertSee('Portefeuille Attasa Pay');
    }

    public function test_les_polices_sont_servies_localement(): void
    {
        $html = $this->actingAs($this->membre())->get('/')->getContent();
        $this->assertStringNotContainsString('fonts.googleapis.com', $html);
        $this->assertStringNotContainsString('fonts.gstatic.com', $html);
        $css = collect(glob(public_path('build/assets/app-*.css')))->map(fn ($f) => file_get_contents($f))->implode('');
        $this->assertStringNotContainsString('fonts.googleapis.com', $css);
        $this->assertStringContainsString('woff2', $css);
    }

    public function test_le_ciblage_demographique_exige_le_consentement(): void
    {
        $annonceur = $this->membre();
        $pub = $this->diffuser($annonceur, ['gender' => 'female', 'age_min' => 18, 'cities' => ['Cotonou']]);

        $cible = fn (?bool $choix) => $this->membre(['gender' => 'female', 'birth_date' => now()->subYears(30)->toDateString(), 'current_city' => 'cotonou', 'ad_personalization' => $choix]);
        $svc = app(AdService::class);
        $this->assertNull($svc->pickForFeed($cible(null)), 'sans réponse = pas de ciblage');
        $this->assertNull($svc->pickForFeed($cible(false)), 'refus = pas de ciblage');
        $this->assertSame($pub->id, $svc->pickForFeed($cible(true))['ad']->id, 'accord + profil correspondant');
        // Accord mais profil différent : toujours exclu
        $autre = $this->membre(['gender' => 'male', 'birth_date' => now()->subYears(30)->toDateString(), 'current_city' => 'Cotonou', 'ad_personalization' => true]);
        $this->assertNull($svc->pickForFeed($autre));
    }

    public function test_une_publicite_sans_ciblage_est_servie_a_tous_meme_apres_refus(): void
    {
        $annonceur = $this->membre();
        $pub = $this->diffuser($annonceur, ['gender' => 'all', 'cities' => ['']]);   // « tous les genres » + ville laissée vide = aucun ciblage
        $v = $this->membre(['ad_personalization' => false]);
        $this->assertSame($pub->id, app(AdService::class)->pickForFeed($v)['ad']->id);
    }

    /** Crée une publicité active dotée d'un budget retenu, avec l'audience donnée. */
    private function diffuser(User $annonceur, array $audience): Ad
    {
        $compte = AdAccount::firstOrCreate(['user_id' => $annonceur->id], ['name' => 'T']);
        $campagne = \App\Models\AdCampaign::create([
            'ad_account_id' => $compte->id, 'user_id' => $annonceur->id, 'name' => 'C', 'objective' => 'traffic', 'status' => 'active',
            'total_budget' => 5000, 'budget_held' => 5000, 'total_spent' => 0, 'starts_at' => now()->subDay(),
            'currency' => 'XOF',
        ]);
        $set = \App\Models\AdSet::create(['campaign_id' => $campagne->id, 'name' => 'S', 'status' => 'active', 'audience' => $audience, 'placements' => ['feed']]);
        return Ad::create(['ad_set_id' => $set->id, 'name' => 'A', 'format' => 'image', 'headline' => 'H', 'body' => 'B', 'destination_url' => 'https://exemple.test', 'status' => 'active']);
    }
}
