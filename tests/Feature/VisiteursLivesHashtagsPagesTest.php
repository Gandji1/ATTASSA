<?php

namespace Tests\Feature;

use App\Models\Hashtag;
use App\Models\Live;
use App\Models\Page;
use App\Models\Post;
use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Visiteur sans compte : lives publics, hashtags et pages en lecture seule ; jamais le privé ; toute action demande la connexion. */
class VisiteursLivesHashtagsPagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        config(['services.livekit' => ['url' => 'wss://lk.test', 'api_url' => null, 'api_key' => 'APItestkey',
            'api_secret' => 'secret-de-test-assez-long-pour-hs256-0123456789', 'token_ttl' => 7200, 'call_room_max' => 12]]);
    }

    private function membre(array $a = []): User { $u = User::factory()->create($a); $u->assignRole('user'); return $u; }

    private function live(User $host, array $a = []): Live
    {
        return $host->lives()->create(array_merge(['title' => 'Mon direct', 'privacy' => 'public', 'status' => 'live', 'stream_key' => bin2hex(random_bytes(8)),
            'liveable_type' => User::class, 'liveable_id' => $host->id, 'started_at' => now()], $a));
    }

    private function publication(array $a = []): Post
    {
        return Post::create(array_merge(['user_id' => $this->membre()->id, 'content' => 'Texte public', 'type' => 'text', 'privacy' => 'public', 'published_at' => now()], $a));
    }

    private function tag(string $nom, Post $p): Hashtag
    {
        $h = Hashtag::create(['name' => $nom, 'posts_count' => 1]);
        DB::table('hashtaggables')->insert(['hashtag_id' => $h->id, 'hashtaggable_id' => $p->id, 'hashtaggable_type' => Post::class]);
        return $h;
    }

    // ── Lives ────────────────────────────────────────────────────────────
    public function test_un_visiteur_voit_la_grille_des_lives_publics_seulement(): void
    {
        $this->live($this->membre(['first_name' => 'Awa']), ['title' => 'Concert ouvert']);
        $this->live($this->membre(), ['title' => 'Entre amis', 'privacy' => 'friends']);
        $this->live($this->membre(), ['title' => 'Déjà fini', 'status' => 'ended']);

        $this->get('/live')->assertOk()->assertSee('Concert ouvert')->assertDontSee('Entre amis')->assertDontSee('Déjà fini')
            ->assertSee('Créer un compte');
    }

    public function test_un_visiteur_regarde_un_live_public_et_chaque_action_demande_la_connexion(): void
    {
        $live = $this->live($this->membre());
        $this->get("/live/{$live->id}")->assertOk()->assertSee('liveGuest', false)->assertSee('Dites quelque chose')
            ->assertSee("\$store.login.ask('offrir un cadeau')", false)->assertSee("\$store.login.ask('envoyer des cœurs')", false);
    }

    public function test_un_live_prive_ou_programme_ou_d_un_banni_est_introuvable_pour_un_visiteur(): void
    {
        $this->get('/live/'.$this->live($this->membre(), ['privacy' => 'friends'])->id)->assertNotFound();
        $this->get('/live/'.$this->live($this->membre(), ['status' => 'scheduled'])->id)->assertNotFound();
        $this->get('/live/'.$this->live($this->membre(['is_banned' => true]))->id)->assertNotFound();
        $this->postJson('/live/'.$this->live($this->membre(), ['privacy' => 'friends'])->id.'/visiteur')->assertNotFound();
    }

    public function test_le_jeton_visiteur_est_en_lecture_seule(): void
    {
        $live = $this->live($this->membre());
        $r = $this->postJson("/live/{$live->id}/visiteur")->assertOk()->assertJsonPath('role', 'viewer');
        $claims = (array) \Firebase\JWT\JWT::decode($r->json('token'), new \Firebase\JWT\Key(config('services.livekit.api_secret'), 'HS256'));
        $video = (array) $claims['video'];
        $this->assertSame('live-'.$live->id, $video['room']);
        $this->assertFalse($video['canPublish']);
        $this->assertFalse($video['canPublishData']);
        $this->assertSame([], $video['canPublishSources']);
        $this->assertStringStartsWith('g', $claims['sub']);   // jamais « u42 » : pas confondu avec un membre
    }

    public function test_jeton_refuse_quand_le_live_est_termine_ou_livekit_absent(): void
    {
        $this->postJson('/live/'.$this->live($this->membre(), ['status' => 'ended'])->id.'/visiteur')->assertStatus(409);
        config(['services.livekit' => ['url' => null, 'api_key' => null, 'api_secret' => null]]);
        $this->postJson('/live/'.$this->live($this->membre())->id.'/visiteur')->assertStatus(503);
    }

    public function test_ecouter_un_live_depuis_le_fil_reste_invisible_et_ne_compte_pas(): void
    {
        $live = $this->live($host = $this->membre());
        foreach ([null, $this->membre()] as $qui) {
            if ($qui) $this->actingAs($qui);
            $r = $this->postJson("/live/{$live->id}/ecoute")->assertOk()->assertJsonPath('host', 'u'.$host->id);
            $claims = (array) \Firebase\JWT\JWT::decode($r->json('token'), new \Firebase\JWT\Key(config('services.livekit.api_secret'), 'HS256'));
            $video = (array) $claims['video'];
            $this->assertTrue($video['hidden']);                 // l'animateur ne voit personne arriver
            $this->assertFalse($video['canPublish']);
            $this->assertStringStartsWith('g', $claims['sub']);
        }
        $this->assertSame(0, $live->viewers()->count());
    }

    public function test_ecoute_refusee_sans_acces_au_live(): void
    {
        $amis = $this->live($this->membre(), ['privacy' => 'friends']);
        $this->postJson("/live/{$amis->id}/ecoute")->assertNotFound();
        $moi = $this->membre();
        $this->actingAs($moi)->postJson("/live/{$amis->id}/ecoute")->assertForbidden();
        $bloque = $this->live($host = $this->membre());
        \App\Models\UserBlock::create(['blocker_id' => $host->id, 'blocked_id' => $moi->id]);
        $this->postJson("/live/{$bloque->id}/ecoute")->assertForbidden();
        $this->postJson('/live/'.$this->live($this->membre(), ['status' => 'ended'])->id.'/ecoute')->assertStatus(409);
    }

    public function test_l_apercu_public_donne_compteurs_et_derniers_messages(): void
    {
        $host = $this->membre(); $live = $this->live($host);
        $live->messages()->create(['user_id' => $host->id, 'content' => 'Bienvenue à tous']);
        $this->getJson("/live/{$live->id}/apercu")->assertOk()->assertJsonPath('snapshot.status', 'live')
            ->assertJsonPath('recent.0.content', 'Bienvenue à tous');
        $this->getJson('/live/'.$this->live($this->membre(), ['privacy' => 'only_me'])->id.'/apercu')->assertNotFound();
    }

    public function test_les_routes_de_live_reservees_aux_membres_restent_protegees(): void
    {
        foreach (['/live/create', '/live/stats', '/live/badges', '/live/next'] as $uri) {
            $this->get($uri)->assertRedirect(route('auth.login'));
        }
        $live = $this->live($this->membre());
        $this->postJson("/live/{$live->id}/badges", ['badge_type' => 'heart', 'quantity' => 1])->assertUnauthorized();
        $this->postJson("/live/{$live->id}/message", ['message' => 'salut'])->assertUnauthorized();
        $this->postJson("/live/{$live->id}/token")->assertUnauthorized();
    }

    public function test_un_membre_connecte_garde_la_page_live_complete(): void
    {
        $live = $this->live($this->membre());
        $this->actingAs($this->membre())->get("/live/{$live->id}")->assertOk()->assertSee('liveRoom', false)->assertDontSee('liveGuest', false);
        $this->actingAs($this->membre())->get('/live')->assertOk()->assertSee('Mes statistiques');
    }

    // ── Hashtags ─────────────────────────────────────────────────────────
    public function test_un_visiteur_parcourt_un_hashtag_sans_voir_le_prive(): void
    {
        $this->tag('afrique', $this->publication(['content' => 'Fierté #afrique publique']));
        $h = Hashtag::where('name', 'afrique')->first();
        $prive = $this->publication(['content' => 'Secret #afrique entre amis', 'privacy' => 'friends']);
        DB::table('hashtaggables')->insert(['hashtag_id' => $h->id, 'hashtaggable_id' => $prive->id, 'hashtaggable_type' => Post::class]);

        $this->get('/hashtag/afrique')->assertOk()->assertSee('#afrique')->assertSee('Fierté')->assertDontSee('Secret')
            ->assertSee('rel="canonical"', false);
        $this->get('/hashtag/inexistant')->assertNotFound();
    }

    public function test_les_publications_d_un_banni_ne_sortent_pas_dans_un_hashtag_visiteur(): void
    {
        $banni = $this->membre(['is_banned' => true]);
        $this->tag('promo', $this->publication(['user_id' => $banni->id, 'content' => 'Arnaque du banni']));
        $this->get('/hashtag/promo')->assertOk()->assertDontSee('Arnaque du banni');
    }

    // ── Pages ────────────────────────────────────────────────────────────
    private function page(array $a = []): Page
    {
        return Page::create(array_merge(['user_id' => $this->membre()->id, 'name' => 'Boutique Soleil', 'slug' => 'soleil-'.uniqid(), 'category' => 'Commerce', 'is_published' => true, 'description' => 'Tout pour la maison'], $a));
    }

    public function test_un_visiteur_liste_et_recherche_les_pages_publiees(): void
    {
        $this->page(['name' => 'Boutique Soleil']);
        $this->page(['name' => 'Brouillon caché', 'is_published' => false]);
        $this->page(['name' => 'Page bannie', 'is_banned' => true]);

        $this->get('/pages')->assertOk()->assertSee('Boutique Soleil')->assertDontSee('Brouillon caché')->assertDontSee('Page bannie');
        $this->get('/pages?q=Soleil')->assertOk()->assertSee('Boutique Soleil');
        $this->get('/pages?q=zzz')->assertOk()->assertDontSee('Boutique Soleil');
    }

    public function test_un_visiteur_ouvre_une_page_avec_ses_publications_publiques_seulement(): void
    {
        $page = $this->page();
        $this->publication(['postable_type' => Page::class, 'postable_id' => $page->id, 'content' => 'Promo du jour pour tous']);
        $this->publication(['postable_type' => Page::class, 'postable_id' => $page->id, 'content' => 'Contenu pour abonnés', 'subscribers_only' => true]);

        $this->get('/pages/'.$page->slug)->assertOk()->assertSee('Boutique Soleil')->assertSee('Promo du jour pour tous')
            ->assertDontSee('Contenu pour abonnés')->assertSee('login.ask(&#039;suivre Boutique Soleil&#039;)', false);
    }

    public function test_page_non_publiee_ou_bannie_introuvable_et_creation_reservee_aux_membres(): void
    {
        $this->get('/pages/'.$this->page(['is_published' => false])->slug)->assertNotFound();
        $this->get('/pages/'.$this->page(['is_banned' => true])->slug)->assertNotFound();
        $this->get('/pages/create')->assertRedirect(route('auth.login'));
    }

    public function test_le_sitemap_liste_pages_hashtags_et_lives_sans_rien_de_prive(): void
    {
        $page = $this->page(); $this->page(['is_published' => false, 'slug' => 'cache-123']);
        $this->tag('lumiere', $this->publication());
        $xml = $this->get('/sitemap.xml')->assertOk()->getContent();
        $this->assertStringContainsString('/pages/'.$page->slug, $xml);
        $this->assertStringContainsString('/hashtag/lumiere', $xml);
        $this->assertStringNotContainsString('cache-123', $xml);
    }
}
