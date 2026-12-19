<?php

namespace Tests\Feature;

use App\Models\Group;
use App\Models\GroupMember;
use App\Models\MarketplaceListing;
use App\Models\Post;
use App\Models\Reaction;
use App\Models\Report;
use App\Models\User;
use App\Models\UserBlock;
use App\Services\Ranking\EngagementRanker;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/** Les publications et annonces des AUTRES arrivent dans le fil ; la confidentialité reste appliquée ; le classement pousse ce qui réagit. */
class FilEnDirectTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void { parent::setUp(); $this->seed(RolesSeeder::class); Cache::flush(); }

    private function membre(): User { $u = User::factory()->create(); $u->assignRole('user'); return $u; }

    private function publier(User $u, array $a = []): Post
    {
        return Post::create(array_merge(['user_id' => $u->id, 'content' => 'Publication '.uniqid(), 'type' => 'text', 'privacy' => 'public'], $a));
    }

    private function feedIds(User $u, string $view = 'algo'): array
    {
        return collect($this->actingAs($u)->getJson('/feed/more?page=1&view='.$view)->assertOk()->json('data'))->pluck('id')->filter(fn ($i) => $i !== 'ad')->values()->all();
    }

    public function test_la_publication_toute_neuve_d_un_inconnu_apparait_dans_mon_fil(): void
    {
        $moi = $this->membre(); $inconnu = $this->membre();
        $p = $this->publier($inconnu);
        $this->assertContains($p->id, $this->feedIds($moi));
    }

    public function test_une_vieille_publication_d_inconnu_sans_engagement_n_est_pas_proposee_mais_celle_qui_a_reagi_oui(): void
    {
        $moi = $this->membre(); $inconnu = $this->membre();
        $vieille = $this->publier($inconnu, ['created_at' => now()->subHours(40), 'published_at' => now()->subHours(40)]);
        $chaude  = $this->publier($inconnu, ['created_at' => now()->subHours(40), 'published_at' => now()->subHours(40)]);
        for ($i = 0; $i < 12; $i++) Reaction::create(['user_id' => $this->membre()->id, 'reactable_type' => Post::class, 'reactable_id' => $chaude->id, 'type' => 'wow']);
        app(EngagementRanker::class)->refresh([$vieille->id, $chaude->id]);
        $ids = $this->feedIds($moi);
        $this->assertContains($chaude->id, $ids);
        $this->assertNotContains($vieille->id, $ids);
    }

    public function test_les_publications_privees_ou_d_un_bloque_ne_fuitent_pas(): void
    {
        $moi = $this->membre(); $a = $this->membre(); $bloque = $this->membre();
        $amis = $this->publier($a, ['privacy' => 'friends']);
        $moi_seul = $this->publier($a, ['privacy' => 'only_me']);
        UserBlock::create(['blocker_id' => $moi->id, 'blocked_id' => $bloque->id]);
        $dubloque = $this->publier($bloque);
        $ids = $this->feedIds($moi);
        $this->assertNotContains($amis->id, $ids);
        $this->assertNotContains($moi_seul->id, $ids);
        $this->assertNotContains($dubloque->id, $ids);
    }

    public function test_publication_dans_un_groupe_public_visible_par_tous_mais_pas_dans_un_groupe_prive(): void
    {
        $moi = $this->membre(); $auteur = $this->membre();
        $pub = Group::forceCreate(['name' => 'Public', 'slug' => 'pub-'.uniqid(), 'privacy' => 'public', 'user_id' => $auteur->id]);
        $priv = Group::forceCreate(['name' => 'Prive', 'slug' => 'priv-'.uniqid(), 'privacy' => 'private', 'user_id' => $auteur->id]);
        $p1 = $this->publier($auteur, ['postable_type' => Group::class, 'postable_id' => $pub->id]);
        $p2 = $this->publier($auteur, ['postable_type' => Group::class, 'postable_id' => $priv->id]);
        $ids = $this->feedIds($moi);
        $this->assertContains($p1->id, $ids);
        $this->assertNotContains($p2->id, $ids);
    }

    public function test_le_point_d_acces_fresh_ne_renvoie_que_les_nouveautes_visibles_des_autres(): void
    {
        $moi = $this->membre(); $a = $this->membre();
        $avant = $this->publier($a);
        $apres = $this->publier($a);
        $mienne = $this->publier($moi);
        $secret = $this->publier($a, ['privacy' => 'only_me']);
        $r = $this->actingAs($moi)->getJson('/feed/fresh?after='.$avant->id)->assertOk()->json();
        $ids = collect($r['items'])->pluck('id')->all();
        $this->assertSame([$apres->id], $ids);
        $this->assertSame(1, $r['count']);
        $this->assertNotEmpty($r['now']);
        $this->assertStringContainsString('post-'.$apres->id, $r['items'][0]['html']);
    }

    public function test_fresh_par_groupe_et_par_profil(): void
    {
        $moi = $this->membre(); $a = $this->membre(); $b = $this->membre();
        $g = Group::forceCreate(['name' => 'G', 'slug' => 'g-'.uniqid(), 'privacy' => 'public', 'user_id' => $a->id]);
        $pg = $this->publier($a, ['postable_type' => Group::class, 'postable_id' => $g->id]);
        $pa = $this->publier($a);
        $pb = $this->publier($b);
        $this->assertSame([$pg->id], collect($this->actingAs($moi)->getJson('/feed/fresh?after=0&scope=group:'.$g->id)->json('items'))->pluck('id')->all());
        $this->assertSame([$pb->id], collect($this->actingAs($moi)->getJson('/feed/fresh?after=0&scope=user:'.$b->id)->json('items'))->pluck('id')->all());
        $this->assertSame([$pa->id], collect($this->actingAs($moi)->getJson('/feed/fresh?after=0&scope=user:'.$a->id)->json('items'))->pluck('id')->all());
    }

    public function test_publier_diffuse_un_signal_sans_contenu(): void
    {
        Event::fake([\App\Events\FeedUpdated::class, \App\Events\PostCreated::class]);
        $moi = $this->membre();
        $this->actingAs($moi)->postJson('/posts', ['content' => 'Bonjour tout le monde', 'privacy' => 'public'])->assertCreated();
        Event::assertDispatched(\App\Events\FeedUpdated::class, fn ($e) => $e->kind === 'post' && $e->authorId === $moi->id && ! array_key_exists('content', $e->broadcastWith()));
    }

    public function test_une_publication_privee_n_est_pas_annoncee(): void
    {
        Event::fake([\App\Events\FeedUpdated::class, \App\Events\PostCreated::class]);
        $moi = $this->membre();
        $this->actingAs($moi)->postJson('/posts', ['content' => 'Pour moi', 'privacy' => 'only_me'])->assertCreated();
        Event::assertNotDispatched(\App\Events\FeedUpdated::class);
    }

    public function test_les_reactions_fortes_font_passer_devant_et_un_signalement_freine(): void
    {
        $moi = $this->membre(); $a = $this->membre();
        $calme = $this->publier($a);
        $choc = $this->publier($a);
        $signale = $this->publier($a);
        foreach ([$choc, $signale] as $p) {
            for ($i = 0; $i < 15; $i++) Reaction::create(['user_id' => $this->membre()->id, 'reactable_type' => Post::class, 'reactable_id' => $p->id, 'type' => $p === $choc ? 'wow' : 'wow']);
        }
        Report::create(['reporter_id' => $this->membre()->id, 'reportable_type' => Post::class, 'reportable_id' => $signale->id, 'reason' => 'spam', 'status' => 'pending']);
        app(EngagementRanker::class)->refresh([$calme->id, $choc->id, $signale->id]);
        $scores = Post::whereIn('id', [$calme->id, $choc->id, $signale->id])->pluck('hot_score', 'id');
        $this->assertGreaterThan($scores[$calme->id], $scores[$choc->id]);
        $this->assertGreaterThan($scores[$signale->id], $scores[$choc->id] * 0.5);
        $this->assertSame($choc->id, $this->feedIds($moi)[0]);
    }

    public function test_le_mode_recent_trie_par_date(): void
    {
        $moi = $this->membre(); $a = $this->membre();
        $ancienne = $this->publier($a, ['published_at' => now()->subHours(3)]);
        $recente = $this->publier($a, ['published_at' => now()->subMinutes(5)]);
        for ($i = 0; $i < 20; $i++) Reaction::create(['user_id' => $this->membre()->id, 'reactable_type' => Post::class, 'reactable_id' => $ancienne->id, 'type' => 'like']);
        app(EngagementRanker::class)->refresh([$ancienne->id, $recente->id]);
        $this->assertSame([$recente->id, $ancienne->id], $this->feedIds($moi, 'chrono'));
        $this->assertSame($ancienne->id, $this->feedIds($moi, 'algo')[0]);
        $this->actingAs($moi)->get('/?view=chrono')->assertOk();
    }

    public function test_marketplace_les_annonces_des_autres_sont_visibles_et_signalees_comme_nouvelles(): void
    {
        $moi = $this->membre(); $vendeur = $this->membre();
        $l1 = MarketplaceListing::create(['user_id' => $vendeur->id, 'title' => 'Vélo', 'description' => 'Bon état', 'category' => 'other', 'price' => 5000, 'status' => 'active']);
        $this->actingAs($moi)->get('/marketplace')->assertOk()->assertSee('Vélo');
        $l2 = MarketplaceListing::create(['user_id' => $vendeur->id, 'title' => 'Télévision', 'description' => 'Neuve', 'category' => 'electronics', 'price' => 90000, 'status' => 'active']);
        $r = $this->actingAs($moi)->getJson('/marketplace/fresh?after='.$l1->id)->assertOk()->json();
        $this->assertSame(1, $r['count']);
        $this->assertSame($l2->id, $r['latest_id']);
        $this->assertSame(0, $this->actingAs($vendeur)->getJson('/marketplace/fresh?after='.$l1->id)->json('count'));
    }

    public function test_marketplace_les_annonces_populaires_remontent(): void
    {
        $moi = $this->membre(); $v = $this->membre();
        $calme = MarketplaceListing::create(['user_id' => $v->id, 'title' => 'Calme', 'description' => 'x', 'category' => 'other', 'price' => 1000, 'status' => 'active', 'created_at' => now()->subDays(2)]);
        $populaire = MarketplaceListing::create(['user_id' => $v->id, 'title' => 'Populaire', 'description' => 'x', 'category' => 'other', 'price' => 1000, 'status' => 'active', 'created_at' => now()->subDays(2), 'views_count' => 800, 'saves_count' => 40]);
        $html = $this->actingAs($moi)->get('/marketplace')->assertOk()->getContent();
        $this->assertLessThan(strpos($html, 'Calme'), strpos($html, 'Populaire'));
        $html2 = $this->actingAs($moi)->get('/marketplace?sort=recent')->assertOk()->getContent();
        $this->assertGreaterThan(0, strpos($html2, 'Calme'));
    }
}
