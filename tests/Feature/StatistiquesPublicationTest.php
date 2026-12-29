<?php

namespace Tests\Feature;

use App\Models\Friendship;
use App\Models\Post;
use App\Models\PostBoost;
use App\Models\Reaction;
use App\Models\SavedPost;
use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/** Statistiques sous chaque publication : impressions organiques, portée boostée, interactions, évolution. */
class StatistiquesPublicationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
    }

    private function membre(): User
    {
        $u = User::factory()->create();
        $u->assignRole('user');
        return $u;
    }

    private function publication(User $a, array $x = []): Post
    {
        return Post::create(array_merge(['user_id' => $a->id, 'content' => 'Bonjour', 'type' => 'text', 'privacy' => 'public', 'published_at' => now()], $x));
    }

    public function test_les_impressions_sont_comptees_par_membre_et_jamais_pour_l_auteur(): void
    {
        $auteur = $this->membre(); $a = $this->membre(); $b = $this->membre();
        $p = $this->publication($auteur);
        $this->actingAs($a)->postJson('/posts/impressions', ['ids' => [$p->id]])->assertOk()->assertJson(['counted' => 1]);
        $this->actingAs($a)->postJson('/posts/impressions', ['ids' => [$p->id, $p->id]])->assertOk();   // même membre : une seule ligne, hits +1
        $this->actingAs($b)->postJson('/posts/impressions', ['ids' => [$p->id]])->assertOk();
        $this->actingAs($auteur)->postJson('/posts/impressions', ['ids' => [$p->id]])->assertOk()->assertJson(['counted' => 0]);

        $this->assertSame(2, DB::table('post_impressions')->where('post_id', $p->id)->count());
        $this->assertSame(3, (int) DB::table('post_impressions')->where('post_id', $p->id)->sum('hits'));
    }

    /** Durée de visionnage : comptée pour les autres, jamais pour l'auteur, et visible dans les statistiques. */
    public function test_la_duree_de_visionnage_est_comptee_et_affichee(): void
    {
        $auteur = $this->membre(); $a = $this->membre();
        $p = $this->publication($auteur, ['type' => 'video']);

        // Un visiteur sans compte : compté dans la durée totale, pas dans les minutes qui rémunèrent
        $this->withServerVariables(['REMOTE_ADDR' => '41.85.2.2', 'HTTP_USER_AGENT' => 'Nokia'])
            ->postJson('/temps-de-lecture', ['temps' => [['post_id' => $p->id, 'seconds' => 60]]])->assertOk();

        $this->actingAs($a)->postJson('/temps-de-lecture', ['temps' => [['post_id' => $p->id, 'seconds' => 90, 'debut' => true]]])
            ->assertOk()->assertJson(['secondes' => 90]);
        $this->actingAs($a)->postJson('/temps-de-lecture', ['temps' => [['post_id' => $p->id, 'seconds' => 30]]])->assertOk();
        $this->actingAs($auteur)->postJson('/temps-de-lecture', ['temps' => [['post_id' => $p->id, 'seconds' => 600, 'debut' => true]]])
            ->assertOk()->assertJson(['secondes' => 0]);   // l'auteur ne gonfle pas ses propres minutes

        $j = $this->actingAs($auteur)->getJson("/posts/{$p->id}/stats")->assertOk()->json();
        $this->assertSame(180, $j['watch_time']['seconds']);
        $this->assertSame(120, $j['watch_time']['member_seconds']);
        $this->assertSame(1, $j['watch_time']['plays']);
        $this->assertSame('3 min', $j['watch_time']['lisible']);
    }

    /** L'auteur voit ses totaux (rediffusions de lives comprises), l'audio à part, et la liste de qui a regardé ; lui seul. */
    public function test_l_auteur_voit_ses_totaux_et_qui_a_regarde(): void
    {
        $auteur = $this->membre(); $a = $this->membre();
        $video = $this->publication($auteur, ['type' => 'video']);
        $video->media()->create(['type' => 'video', 'path' => 'videos/a.mp4', 'sort_order' => 0]);
        $audio = $this->publication($auteur, ['type' => 'audio']);
        $audio->media()->create(['type' => 'audio', 'path' => 'audios/a.mp3', 'sort_order' => 0]);
        $live = $auteur->lives()->create(['title' => 'Hier', 'privacy' => 'public', 'status' => 'ended', 'stream_key' => 'cle-hier',
            'liveable_type' => User::class, 'liveable_id' => $auteur->id, 'started_at' => now()->subHour(), 'ended_at' => now()]);
        $live->forceFill(['replay_status' => 'ready', 'recording_path' => 'lives/replays/x.mp4', 'replay_views' => 2, 'replay_public' => true])->save();

        $envoi = ['temps' => [
            ['post_id' => $video->id, 'seconds' => 60, 'debut' => true],
            ['post_id' => $audio->id, 'seconds' => 120, 'debut' => true],
            ['live_id' => $live->id, 'seconds' => 180, 'debut' => true],
        ]];
        $this->actingAs($a)->postJson('/temps-de-lecture', $envoi)->assertOk()->assertJson(['secondes' => 360]);
        $this->actingAs($auteur)->postJson('/temps-de-lecture', $envoi)->assertOk()->assertJson(['secondes' => 0]);
        $this->actingAs($a)->postJson('/posts/views', ['ids' => [$video->id]])->assertOk();

        $t = app(\App\Services\WatchTimeService::class)->totals($auteur->id);
        $this->assertSame(4, $t['video_minutes']);    // 1 min de vidéo + 3 min de rediffusion
        $this->assertSame(2, $t['audio_minutes']);
        $this->assertSame(1, $t['audio_plays']);
        $this->assertSame(3, $t['video_views']);      // 1 vue de la publication + 2 de la rediffusion
        $this->assertSame(6, $t['member_minutes']);

        $this->actingAs($auteur)->get(route('profile.show', $auteur->username ?: $auteur->id))->assertOk()
            ->assertSee('data-profile-stats', false)->assertSee('data-watch-summary', false);
        $this->actingAs($a)->get(route('profile.show', $auteur->username ?: $auteur->id))->assertOk()
            ->assertDontSee('data-profile-stats', false)->assertDontSee('data-watch-summary', false);

        $this->actingAs($auteur)->getJson("/posts/{$video->id}/viewers")->assertOk()->assertJsonPath('viewers.0.id', $a->id);
        $this->actingAs($a)->getJson("/posts/{$video->id}/viewers")->assertForbidden();
    }

    public function test_les_visiteurs_sans_compte_comptent_dans_la_portee(): void
    {
        $auteur = $this->membre();
        $p = $this->publication($auteur);

        // Deux appareils différents, sans compte : deux personnes atteintes
        $this->withServerVariables(['REMOTE_ADDR' => '41.85.1.1', 'HTTP_USER_AGENT' => 'Nokia'])
            ->postJson('/posts/impressions', ['ids' => [$p->id]])->assertOk()->assertJson(['counted' => 1]);
        $this->withServerVariables(['REMOTE_ADDR' => '41.85.1.1', 'HTTP_USER_AGENT' => 'Nokia'])
            ->postJson('/posts/impressions', ['ids' => [$p->id]])->assertOk();          // même appareil : hits +1, pas de 2e ligne
        $this->withServerVariables(['REMOTE_ADDR' => '41.85.2.2', 'HTTP_USER_AGENT' => 'Tecno'])
            ->postJson('/posts/impressions', ['ids' => [$p->id]])->assertOk();

        $this->assertSame(2, DB::table('post_impressions')->where('post_id', $p->id)->whereNull('user_id')->count());
        $this->assertSame(3, (int) DB::table('post_impressions')->where('post_id', $p->id)->sum('hits'));
        $this->assertNull(DB::table('post_impressions')->whereNull('user_id')->value('user_id'));

        // Un membre s'ajoute : la portée affichée compte les deux visiteurs ET le membre
        $this->actingAs($this->membre())->postJson('/posts/impressions', ['ids' => [$p->id]])->assertOk();
        $d = $this->actingAs($auteur)->getJson("/posts/{$p->id}/stats")->assertOk()->json();
        $this->assertSame(3, $d['reach']['organic']);
        $this->assertSame(2, $d['reach']['guests']);
        $this->assertSame(1, $d['reach']['members']);
        $this->assertSame(3, $d['audience']['reach']['others']);   // visiteurs + membre non abonné : aucun n'est abonné
        $this->assertSame(3, $d['reach']['network']['inside'] + $d['reach']['network']['outside']);
    }

    public function test_les_vues_affichees_additionnent_membres_et_visiteurs(): void
    {
        $auteur = $this->membre();
        $p = $this->publication($auteur, ['type' => 'video']);
        $this->postJson('/posts/views', ['ids' => [$p->id]])->assertOk();               // visiteur sans compte, d'abord
        $this->actingAs($this->membre())->postJson('/posts/views', ['ids' => [$p->id]])->assertOk();

        $d = $this->actingAs($auteur)->getJson("/posts/{$p->id}/stats")->assertOk()->json();
        $this->assertSame(2, $d['reach']['video_views']);
        $this->assertSame(1, $d['reach']['video_views_members']);
        $this->assertSame(1, $d['reach']['video_views_guests']);
    }

    public function test_publication_invisible_n_est_pas_comptee(): void
    {
        $auteur = $this->membre(); $autre = $this->membre();
        $p = $this->publication($auteur, ['privacy' => 'only_me']);
        $this->actingAs($autre)->postJson('/posts/impressions', ['ids' => [$p->id]])->assertOk()->assertJson(['counted' => 0]);
        $this->assertSame(0, DB::table('post_impressions')->count());
    }

    public function test_statistiques_completes_pour_l_auteur(): void
    {
        $auteur = $this->membre(); $ami = $this->membre(); $inconnu = $this->membre(); $inconnu2 = $this->membre();
        Friendship::create(['sender_id' => $auteur->id, 'receiver_id' => $ami->id, 'status' => 'accepted']);
        $p = $this->publication($auteur);
        foreach ([$ami, $inconnu, $inconnu2] as $v) $this->actingAs($v)->postJson('/posts/impressions', ['ids' => [$p->id]])->assertOk();
        Reaction::create(['user_id' => $ami->id, 'reactable_type' => Post::class, 'reactable_id' => $p->id, 'type' => 'love']);
        Reaction::create(['user_id' => $inconnu->id, 'reactable_type' => Post::class, 'reactable_id' => $p->id, 'type' => 'like']);
        SavedPost::create(['user_id' => $ami->id, 'post_id' => $p->id]);
        $p->update(['shares_count' => 2]);
        PostBoost::create(['post_id' => $p->id, 'user_id' => $auteur->id, 'budget' => 1000, 'currency' => 'XOF', 'duration_days' => 3, 'status' => 'active', 'reach' => 40, 'impressions' => 100, 'clicks' => 5, 'spent' => 300]);

        $j = $this->actingAs($auteur)->getJson('/posts/'.$p->id.'/stats')->assertOk()->json();
        $this->assertSame(3, $j['reach']['organic']);
        $this->assertSame(40, $j['reach']['boosted']);
        $this->assertSame(43, $j['reach']['total']);
        $this->assertSame(['inside' => 1, 'outside' => 2], $j['reach']['network']);
        $this->assertSame(103, $j['reach']['impressions_total']);
        $this->assertSame(2, $j['interactions']['reactions_total']);
        $this->assertEquals(['love' => 1, 'like' => 1], $j['interactions']['reactions']);
        $this->assertSame(1, $j['interactions']['saves']);
        $this->assertSame(2, $j['interactions']['shares']);
        $this->assertSame(5, $j['interactions']['total']);
        $this->assertSame(5, $j['boost']['clicks']);
        $this->assertSame(5.0, (float) $j['boost']['ctr']);
        $this->assertCount(7, $j['timeline']);
        $this->assertSame(3, end($j['timeline'])['reach']);
        $this->assertSame(2, end($j['timeline'])['reactions']);
        $this->assertCount(30, $this->actingAs($auteur)->getJson('/posts/'.$p->id.'/stats?days=30')->json('timeline'));
    }

    public function test_les_autres_membres_n_y_ont_pas_acces(): void
    {
        $auteur = $this->membre(); $autre = $this->membre();
        $p = $this->publication($auteur);
        $this->actingAs($autre)->getJson('/posts/'.$p->id.'/stats')->assertForbidden();
        $this->actingAs($auteur)->getJson('/posts/'.$p->id.'/stats')->assertOk();
    }

    public function test_le_bouton_statistiques_n_est_affiche_qu_a_l_auteur(): void
    {
        $auteur = $this->membre(); $autre = $this->membre();
        $this->publication($auteur, ['content' => 'Texte visible']);
        $this->actingAs($auteur)->get(route('feed.index'))->assertSee('data-post-stats-btn', false);
        $this->actingAs($autre)->get(route('feed.index'))->assertSee('Texte visible')->assertDontSee('data-post-stats-btn', false);
    }

    public function test_repartition_abonnes_non_abonnes_et_courbes(): void
    {
        $auteur = $this->membre(); $abonne = $this->membre(); $ami = $this->membre(); $inconnu = $this->membre(); $inconnu2 = $this->membre();
        DB::table('follows')->insert(['follower_id' => $abonne->id, 'following_id' => $auteur->id, 'created_at' => now(), 'updated_at' => now()]);
        Friendship::create(['sender_id' => $auteur->id, 'receiver_id' => $ami->id, 'status' => 'accepted']);
        $p = $this->publication($auteur);
        foreach ([$abonne, $ami, $inconnu, $inconnu2] as $v) $this->actingAs($v)->postJson('/posts/impressions', ['ids' => [$p->id]])->assertOk();
        Reaction::create(['user_id' => $abonne->id, 'reactable_type' => Post::class, 'reactable_id' => $p->id, 'type' => 'like']);
        Reaction::create(['user_id' => $inconnu->id, 'reactable_type' => Post::class, 'reactable_id' => $p->id, 'type' => 'like']);
        SavedPost::create(['user_id' => $inconnu2->id, 'post_id' => $p->id]);

        $j = $this->actingAs($auteur)->getJson('/posts/'.$p->id.'/stats')->assertOk()->json();
        $a = $j['audience'];
        $this->assertSame(2, $a['base']);                                   // 1 abonné + 1 ami
        $this->assertSame(['followers' => 2, 'others' => 2], $a['reach']);
        $this->assertSame(100, $a['reached_pct']);
        $this->assertSame(['followers' => 1, 'others' => 2], $a['interactions']);
        $this->assertSame(['followers' => 1, 'others' => 1], $a['by_type']['reactions']);
        $last = end($j['timeline']);
        $this->assertSame(2, $last['reach_f']); $this->assertSame(2, $last['reach_o']);
        $this->assertSame(1, $last['interactions_f']); $this->assertSame(2, $last['interactions_o']);

        // Courbe heure par heure : 48 points, les 4 nouveaux spectateurs sont dans la dernière heure
        $this->assertCount(48, $j['hourly']);
        $h = end($j['hourly']);
        $this->assertSame(4, $h['total']); $this->assertSame(2, $h['followers']); $this->assertSame(2, $h['others']);
    }
}
