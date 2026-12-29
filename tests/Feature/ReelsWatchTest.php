<?php

namespace Tests\Feature;

use App\Models\Friendship;
use App\Models\Post;
use App\Models\PostMedia;
use App\Models\Reel;
use App\Models\SavedVideo;
use App\Models\User;
use App\Models\UserBlock;
use App\Models\VideoPlaylist;
use App\Models\WatchHistory;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Reels (confidentialité, interactions, remix) et Watch (historique, reprise, enregistrements, playlists). */
class ReelsWatchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        config(['filesystems.media' => 's3']);
        Storage::fake('s3', ['url' => 'https://media.attasabook.test']);
    }

    private function membre(): User
    {
        $u = User::factory()->create();
        $u->assignRole('user');
        return $u;
    }

    private function amis(User $a, User $b): void
    {
        Friendship::create(['sender_id' => $a->id, 'receiver_id' => $b->id, 'status' => 'accepted', 'accepted_at' => now()]);
    }

    private function reel(User $u, array $extra = []): array
    {
        $r = $this->actingAs($u)->post('/reels', array_merge([
            'video' => UploadedFile::fake()->create('clip.mp4', 2000, 'video/mp4'),
            'content' => 'Mon reel #danse', 'duration' => 20, 'privacy' => 'public',
        ], $extra), ['Accept' => 'application/json'])->assertCreated();
        return [Reel::findOrFail($r->json('reel_id')), $r];
    }

    private function video(User $u, string $privacy = 'public', array $extra = []): Post
    {
        $p = Post::factory()->create(array_merge(['user_id' => $u->id, 'type' => 'video', 'privacy' => $privacy, 'postable_type' => User::class, 'postable_id' => $u->id, 'content' => 'Vidéo '.uniqid()], $extra));
        PostMedia::create(['post_id' => $p->id, 'type' => 'video', 'path' => 'posts/videos/x.mp4', 'duration' => 100]);
        return $p;
    }

    public function test_publier_un_reel_cree_la_publication_le_media_et_les_hashtags(): void
    {
        $me = $this->membre();
        [$reel] = $this->reel($me, ['audio_name' => 'Chanson', 'thumbnail' => UploadedFile::fake()->image('t.jpg')]);
        $post = $reel->post;
        $this->assertSame('reel', $post->type);
        $media = $post->media()->firstOrFail();
        $this->assertSame('video', $media->type);
        $this->assertSame($media->path, $reel->video_path);
        $this->assertSame(20, (int) $media->duration);
        Storage::disk('s3')->assertExists($reel->video_path);
        Storage::disk('s3')->assertExists($reel->thumbnail);
        $this->assertDatabaseHas('hashtags', ['name' => 'danse']);

        // Validation : durée obligatoire et ≤ 3 min, vidéo obligatoire
        $this->actingAs($me)->postJson('/reels', ['video' => UploadedFile::fake()->create('c.mp4', 100, 'video/mp4')])->assertStatus(422);
        $this->actingAs($me)->postJson('/reels', ['video' => UploadedFile::fake()->create('c.mp4', 100, 'video/mp4'), 'duration' => 200])->assertStatus(422);
        $this->actingAs($me)->postJson('/reels', ['duration' => 20])->assertStatus(422);
        $this->actingAs($me)->postJson('/reels', ['video' => UploadedFile::fake()->create('c.pdf', 100, 'application/pdf'), 'duration' => 20])->assertStatus(422);
    }

    public function test_les_reels_respectent_la_confidentialite_les_blocages_et_le_masquage(): void
    {
        $auteur = $this->membre(); $ami = $this->membre(); $tiers = $this->membre(); $bloque = $this->membre(); $mute = $this->membre();
        $this->amis($auteur, $ami);
        UserBlock::create(['blocker_id' => $auteur->id, 'blocked_id' => $bloque->id]);
        [$pub] = $this->reel($auteur); [$fr] = $this->reel($auteur, ['privacy' => 'friends']); [$moi] = $this->reel($auteur, ['privacy' => 'only_me']);

        $ids = fn (User $u) => Reel::visibleTo($u)->pluck('id')->all();
        $this->assertEqualsCanonicalizing([$pub->id, $fr->id, $moi->id], $ids($auteur));
        $this->assertEqualsCanonicalizing([$pub->id, $fr->id], $ids($ami));
        $this->assertEquals([$pub->id], $ids($tiers));
        $this->assertSame([], $ids($bloque));

        // Fil HTML : seuls les reels visibles apparaissent
        $html = $this->actingAs($tiers)->get('/reels')->assertOk();
        $html->assertSee('id="reel-'.$pub->id.'"', false)->assertDontSee('id="reel-'.$fr->id.'"', false);
        $this->actingAs($tiers)->get('/reels/'.$fr->id)->assertNotFound();
        $this->actingAs($ami)->get('/reels/'.$fr->id)->assertOk();
        $this->actingAs($bloque)->get('/reels/'.$pub->id)->assertNotFound();
        $this->actingAs($tiers)->postJson('/posts/'.$fr->post_id.'/view')->assertForbidden();

        // Auteur masqué : plus de ses reels dans « Pour vous »
        \Illuminate\Support\Facades\DB::table('muted_users')->insert(['user_id' => $tiers->id, 'muted_user_id' => $auteur->id, 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAs($tiers)->get('/reels')->assertOk()->assertDontSee('id="reel-'.$pub->id.'"', false);
        // Onglets
        $this->actingAs($ami)->get('/reels?tab=friends')->assertOk()->assertSee('id="reel-'.$fr->id.'"', false);
        $this->actingAs($auteur)->get('/reels?tab=mine')->assertOk()->assertSee('id="reel-'.$moi->id.'"', false);
    }

    public function test_vues_une_par_membre_et_par_jour_jamais_celle_de_l_auteur(): void
    {
        $auteur = $this->membre(); $a = $this->membre();
        [$reel] = $this->reel($auteur);
        $this->actingAs($auteur)->postJson('/posts/'.$reel->post_id.'/view')->assertOk()->assertJson(['counted' => false]);
        $this->actingAs($a)->postJson('/posts/'.$reel->post_id.'/view')->assertOk()->assertJson(['counted' => true]);
        $this->actingAs($a)->postJson('/posts/'.$reel->post_id.'/view')->assertOk()->assertJson(['counted' => false]);
        $this->assertSame(1, (int) $reel->fresh()->views_count);

        $v = $this->video($auteur);
        $this->actingAs($a)->postJson('/posts/'.$v->id.'/view')->assertOk()->assertJson(['counted' => true]);
        $this->assertSame(1, (int) $v->fresh()->views_count);
        // Un post texte est compté lui aussi (œil sur toutes les publications), une fois par membre et par jour
        $t = Post::factory()->create(['user_id' => $auteur->id, 'privacy' => 'public', 'postable_type' => User::class, 'postable_id' => $auteur->id]);
        $this->actingAs($a)->postJson('/posts/'.$t->id.'/view')->assertOk()->assertJson(['counted' => true]);
        $this->actingAs($a)->postJson('/posts/'.$t->id.'/view')->assertOk()->assertJson(['counted' => false]);
    }

    public function test_reactions_et_commentaires_sur_un_reel_passent_par_la_publication(): void
    {
        $auteur = $this->membre(); $a = $this->membre();
        [$reel] = $this->reel($auteur);
        $this->actingAs($a)->postJson('/posts/'.$reel->post_id.'/react', ['type' => 'like'])->assertSuccessful();
        $this->actingAs($a)->postJson('/posts/'.$reel->post_id.'/comments', ['content' => 'Super !'])->assertSuccessful();
        $html = $this->actingAs($a)->get('/reels')->assertOk();
        $html->assertSee('Commenter')->assertSee('J&#039;aime', false);
        $this->assertSame(1, $reel->post->reactions()->count());
        $this->assertSame(1, $reel->post->allComments()->count());
    }

    public function test_remix_original_visible_autorise_et_notifie(): void
    {
        $auteur = $this->membre(); $remixeur = $this->membre(); $tiers = $this->membre();
        [$orig] = $this->reel($auteur);
        [$priv] = $this->reel($auteur, ['privacy' => 'friends']);
        [$ferme] = $this->reel($auteur, ['allow_remix' => 0]);

        $this->actingAs($remixeur)->get('/reels/create?remix='.$orig->id)->assertOk()->assertSee('Remix du reel de');
        $this->actingAs($remixeur)->get('/reels/create?remix='.$ferme->id)->assertRedirect()->assertSessionHas('error');
        $this->actingAs($remixeur)->get('/reels/create?remix='.$priv->id)->assertRedirect()->assertSessionHas('error');
        $this->actingAs($remixeur)->postJson('/reels', ['video' => UploadedFile::fake()->create('r.mp4', 100, 'video/mp4'), 'duration' => 10, 'original_reel_id' => $priv->id])->assertStatus(422);
        $this->actingAs($remixeur)->postJson('/reels', ['video' => UploadedFile::fake()->create('r.mp4', 100, 'video/mp4'), 'duration' => 10, 'original_reel_id' => $ferme->id])->assertStatus(422);

        [$remix] = $this->reel($remixeur, ['original_reel_id' => $orig->id]);
        $this->assertSame($orig->id, $remix->original_reel_id);
        $this->assertSame(1, $auteur->notifications()->where('data->type', 'reel_remixed')->count());
        $this->actingAs($tiers)->get('/reels/'.$orig->id)->assertOk()->assertSee('1 vidéo créée', false)->assertSee('Remix (1)', false);
        $this->actingAs($tiers)->get('/reels/'.$remix->id)->assertOk()->assertSee('Remix du reel de');

        // L'auteur ferme les remix ; seul lui peut le faire
        $this->actingAs($tiers)->putJson('/reels/'.$orig->id, ['allow_remix' => false])->assertForbidden();
        $this->actingAs($auteur)->putJson('/reels/'.$orig->id, ['allow_remix' => false])->assertOk();
        $this->actingAs($remixeur)->get('/reels/create?remix='.$orig->id)->assertRedirect()->assertSessionHas('error');
    }

    public function test_suppression_d_un_reel_nettoie_les_fichiers_et_garde_les_remix(): void
    {
        $auteur = $this->membre(); $remixeur = $this->membre(); $tiers = $this->membre();
        [$orig] = $this->reel($auteur);
        [$remix] = $this->reel($remixeur, ['original_reel_id' => $orig->id]);
        $path = $orig->video_path;

        $this->actingAs($tiers)->deleteJson('/reels/'.$orig->id)->assertForbidden();
        $this->actingAs($auteur)->deleteJson('/reels/'.$orig->id)->assertOk();
        $this->assertNull(Reel::find($orig->id));
        $this->assertNull(Post::find($orig->post_id));
        Storage::disk('s3')->assertMissing($path);
        $this->assertNull($remix->fresh()->original_reel_id);
        $this->actingAs($remixeur)->get('/reels/'.$remix->id)->assertOk();

        // un modérateur peut aussi retirer un reel
        $mod = $this->membre(); $mod->assignRole('moderator');
        $this->actingAs($mod)->deleteJson('/reels/'.$remix->id)->assertOk();
    }

    public function test_watch_n_expose_que_les_videos_visibles(): void
    {
        $auteur = $this->membre(); $ami = $this->membre(); $tiers = $this->membre(); $bloque = $this->membre();
        $this->amis($auteur, $ami);
        UserBlock::create(['blocker_id' => $auteur->id, 'blocked_id' => $bloque->id]);
        $pub = $this->video($auteur); $fr = $this->video($auteur, 'friends'); $perso = $this->video($auteur, 'only_me');

        $this->actingAs($ami)->get('/watch')->assertOk()->assertSee('/watch/'.$pub->id, false)->assertSee('/watch/'.$fr->id, false)->assertDontSee('/watch/'.$perso->id, false);
        $this->actingAs($tiers)->get('/watch')->assertOk()->assertSee('/watch/'.$pub->id, false)->assertDontSee('/watch/'.$fr->id, false);
        $this->actingAs($bloque)->get('/watch')->assertOk()->assertDontSee('/watch/'.$pub->id, false);
        $this->actingAs($tiers)->get('/watch/'.$fr->id)->assertForbidden();
        $this->actingAs($bloque)->get('/watch/'.$pub->id)->assertForbidden();
        $this->actingAs($tiers)->postJson('/watch/'.$fr->id.'/save')->assertForbidden();
        $this->actingAs($tiers)->postJson('/watch/'.$fr->id.'/progress', ['seconds' => 3])->assertForbidden();
        // Un post non vidéo n'est pas lisible dans Watch
        $t = Post::factory()->create(['user_id' => $auteur->id, 'privacy' => 'public', 'postable_type' => User::class, 'postable_id' => $auteur->id]);
        $this->actingAs($tiers)->get('/watch/'.$t->id)->assertNotFound();
    }

    public function test_lecture_historique_reprise_et_enregistrement(): void
    {
        $auteur = $this->membre(); $moi = $this->membre();
        $v = $this->video($auteur);

        $this->actingAs($moi)->get('/watch/'.$v->id)->assertOk()->assertSee('x-on:loadedmetadata', false);
        $this->assertSame(1, (int) $v->fresh()->views_count);
        $this->assertDatabaseHas('watch_histories', ['user_id' => $moi->id, 'post_id' => $v->id]);

        // Progression : reprise proposée s'il y a au moins 5 s et que ce n'est pas terminé
        $this->actingAs($moi)->postJson('/watch/'.$v->id.'/progress', ['seconds' => 42])->assertOk();
        $this->actingAs($moi)->get('/watch')->assertOk()->assertSee('data-testid="resume"', false);
        $this->actingAs($moi)->get('/watch/'.$v->id)->assertOk()->assertSee('watchShow('.$v->id.', false, 42', false);
        $this->actingAs($moi)->postJson('/watch/'.$v->id.'/progress', ['seconds' => 99, 'completed' => true])->assertOk();
        $h = WatchHistory::where(['user_id' => $moi->id, 'post_id' => $v->id])->firstOrFail();
        $this->assertTrue($h->completed);
        $this->assertSame(0, (int) $h->watched_seconds);
        $this->actingAs($moi)->get('/watch')->assertOk()->assertDontSee('data-testid="resume"', false);
        $this->actingAs($moi)->postJson('/watch/'.$v->id.'/progress', ['seconds' => -1])->assertStatus(422);

        // Enregistrer / retirer, l'état est reflété dans la page
        $this->actingAs($moi)->postJson('/watch/'.$v->id.'/save')->assertOk();
        $this->actingAs($moi)->postJson('/watch/'.$v->id.'/save')->assertOk();
        $this->assertSame(1, SavedVideo::count());
        $this->actingAs($moi)->get('/watch/'.$v->id)->assertSee('watchShow('.$v->id.', true', false);
        $this->actingAs($moi)->deleteJson('/watch/'.$v->id.'/save')->assertOk();
        $this->assertSame(0, SavedVideo::count());

        // Historique : retirer un élément puis tout effacer ; la vidéo devenue privée disparaît de la liste
        $v2 = $this->video($auteur);
        $this->actingAs($moi)->get('/watch/'.$v2->id)->assertOk();
        $this->actingAs($moi)->deleteJson('/watch/history/'.$v->id)->assertOk();
        $this->assertSame(1, WatchHistory::where('user_id', $moi->id)->count());
        $v2->update(['privacy' => 'only_me']);
        $this->assertCount(0, $this->actingAs($moi)->getJson('/watch/history')->json('data'));
        $this->actingAs($moi)->deleteJson('/watch/history')->assertOk();
        $this->assertSame(0, WatchHistory::where('user_id', $moi->id)->count());
    }

    public function test_playlists_creation_ajout_sans_doublon_ordre_et_confidentialite(): void
    {
        $owner = $this->membre(); $autre = $this->membre(); $bloque = $this->membre(); $auteur = $this->membre();
        UserBlock::create(['blocker_id' => $owner->id, 'blocked_id' => $bloque->id]);
        $v1 = $this->video($auteur); $v2 = $this->video($auteur); $v3 = $this->video($auteur); $secret = $this->video($auteur, 'only_me');

        $pl = $this->actingAs($owner)->postJson('/watch/playlists', ['title' => 'Mes favoris'])->assertCreated()->json();
        $id = $pl['id'];
        $this->assertSame('public', VideoPlaylist::find($id)->privacy);
        foreach ([$v1, $v2, $v3] as $v) $this->actingAs($owner)->postJson("/watch/playlists/$id/add", ['post_id' => $v->id])->assertOk();
        $this->actingAs($owner)->postJson("/watch/playlists/$id/add", ['post_id' => $v1->id])->assertOk(); // doublon
        $this->assertSame(3, VideoPlaylist::find($id)->videos_count);
        // vidéo invisible ou non vidéo : refusée ; playlist d'autrui : refusée
        $this->actingAs($owner)->postJson("/watch/playlists/$id/add", ['post_id' => $secret->id])->assertStatus(422);
        $t = Post::factory()->create(['user_id' => $auteur->id, 'privacy' => 'public', 'postable_type' => User::class, 'postable_id' => $auteur->id]);
        $this->actingAs($owner)->postJson("/watch/playlists/$id/add", ['post_id' => $t->id])->assertStatus(422);
        $this->actingAs($autre)->postJson("/watch/playlists/$id/add", ['post_id' => $v1->id])->assertForbidden();

        // Ordre : v3 en tête
        $this->actingAs($owner)->postJson("/watch/playlists/$id/reorder", ['order' => [$v3->id, $v1->id]])->assertOk();
        $this->assertEquals([$v3->id, $v1->id, $v2->id], VideoPlaylist::find($id)->videos()->pluck('posts.id')->all());
        $this->actingAs($autre)->postJson("/watch/playlists/$id/reorder", ['order' => [$v1->id]])->assertForbidden();

        // Lecture dans la playlist : suivant / précédent
        $html = $this->actingAs($owner)->get('/watch/'.$v3->id.'?list='.$id)->assertOk();
        $html->assertSee(route('watch.show', $v1->id).'?list='.$id, false)->assertDontSee('Précédente');

        // Consultation : publique ok, bloqué non, privée seulement au propriétaire
        $this->actingAs($autre)->get("/watch/playlists/$id")->assertOk()->assertSee('Mes favoris');
        $this->actingAs($bloque)->get("/watch/playlists/$id")->assertNotFound();
        $this->actingAs($owner)->putJson("/watch/playlists/$id", ['privacy' => 'private'])->assertOk();
        $this->actingAs($autre)->get("/watch/playlists/$id")->assertNotFound();
        $this->actingAs($autre)->get('/watch#playlists')->assertOk()->assertDontSee('Mes favoris');
        $this->actingAs($owner)->get("/watch/playlists/$id")->assertOk();

        // Une vidéo devenue privée disparaît de la playlist pour les autres, pas de la base
        $this->actingAs($owner)->putJson("/watch/playlists/$id", ['privacy' => 'public'])->assertOk();
        $v2->update(['privacy' => 'only_me']);
        $this->actingAs($autre)->get("/watch/playlists/$id")->assertOk()->assertDontSee('/watch/'.$v2->id, false);

        // Retrait, mon-liste JSON, modification par un tiers refusée, suppression
        $this->actingAs($owner)->deleteJson("/watch/playlists/$id/videos/{$v1->id}")->assertOk()->assertJson(['videos_count' => 2]);
        $mine = $this->actingAs($owner)->getJson('/watch/playlists/mine?post='.$v3->id)->assertOk()->json();
        $this->assertTrue($mine[0]['has']);
        $this->actingAs($autre)->putJson("/watch/playlists/$id", ['title' => 'Piraté'])->assertForbidden();
        $this->actingAs($autre)->deleteJson("/watch/playlists/$id")->assertForbidden();
        $this->actingAs($owner)->deleteJson("/watch/playlists/$id")->assertOk();
        $this->assertNull(VideoPlaylist::find($id));
        $this->assertNotNull(Post::find($v3->id));
    }

    public function test_playlist_de_page_geree_par_l_equipe(): void
    {
        $owner = $this->membre(); $editor = $this->membre(); $tiers = $this->membre();
        $page = \App\Models\Page::create(['user_id' => $owner->id, 'name' => 'P', 'slug' => 'p-'.uniqid(), 'category' => 'x', 'is_published' => true]);
        \App\Models\PageAdmin::create(['page_id' => $page->id, 'user_id' => $editor->id, 'role' => 'editor']);
        $this->actingAs($tiers)->postJson('/watch/playlists', ['title' => 'X', 'page_id' => $page->id])->assertForbidden();
        $id = $this->actingAs($owner)->postJson('/watch/playlists', ['title' => 'Page TV', 'page_id' => $page->id])->assertCreated()->json('id');
        $v = $this->video($owner);
        $this->actingAs($editor)->postJson("/watch/playlists/$id/add", ['post_id' => $v->id])->assertOk();
        $this->assertCount(1, $this->actingAs($editor)->getJson('/watch/playlists/mine')->json());
        $this->actingAs($tiers)->postJson("/watch/playlists/$id/add", ['post_id' => $v->id])->assertForbidden();
    }

    public function test_la_carte_video_est_lisible_dans_le_fil(): void
    {
        $auteur = $this->membre(); $a = $this->membre();
        $v = $this->video($auteur);
        $html = $this->actingAs($a)->get('/watch/'.$v->id)->assertOk();
        $html->assertSee("+'/progress'", false);
        // la carte de publication d'une vidéo expose un lecteur avec contrôles et compte la vue à la lecture
        $this->actingAs($a)->get('/posts/'.$v->id)->assertOk()->assertSee('controls', false)->assertSee('/posts/'.$v->id.'/view', false);
    }

    public function test_les_medias_des_cartes_utilisent_leur_vraie_url(): void
    {
        $auteur = $this->membre(); $a = $this->membre();
        $v = $this->video($auteur);
        $img = Post::factory()->create(['user_id' => $auteur->id, 'type' => 'photo', 'privacy' => 'public', 'postable_type' => User::class, 'postable_id' => $auteur->id]);
        PostMedia::create(['post_id' => $img->id, 'type' => 'image', 'path' => 'posts/images/photo.jpg']);
        $this->actingAs($a)->get('/posts/'.$v->id)->assertOk()->assertSee('https://media.attasabook.test/posts/videos/x.mp4', false)->assertDontSee('placeholder.svg', false);
        $this->actingAs($a)->get('/posts/'.$img->id)->assertOk()->assertSee('https://media.attasabook.test/posts/images/photo.jpg', false);
    }

    public function test_onglets_du_profil_videos_photos_audios_rassemblent_tout_ce_que_le_membre_a_publie(): void
    {
        $me = $this->membre(); $autre = $this->membre();
        $video = $this->video($me, 'public', ['content' => 'Ma vidéo directe']);
        [$reel] = $this->reel($me, ['content' => 'Mon reel visible']);
        $prive = $this->video($me, 'only_me', ['content' => 'Vidéo secrète']);
        $audio = Post::factory()->create(['user_id' => $me->id, 'type' => 'audio', 'privacy' => 'public', 'postable_type' => User::class, 'postable_id' => $me->id, 'content' => 'Mon morceau']);
        PostMedia::create(['post_id' => $audio->id, 'type' => 'audio', 'path' => 'posts/audios/a.mp3', 'duration' => 90]);
        $photo = Post::factory()->create(['user_id' => $me->id, 'type' => 'photo', 'privacy' => 'public', 'postable_type' => User::class, 'postable_id' => $me->id]);
        PostMedia::create(['post_id' => $photo->id, 'type' => 'image', 'path' => 'posts/images/p.jpg']);
        // Live enregistré prêt (public) et un autre privé
        $live = $me->lives()->create(['title' => 'Mon live enregistré', 'privacy' => 'public', 'status' => 'ended', 'stream_key' => bin2hex(random_bytes(8)), 'liveable_type' => User::class, 'liveable_id' => $me->id,
            'started_at' => now()->subHour(), 'ended_at' => now()->subMinutes(10), 'replay_status' => 'ready', 'recording_path' => 'lives/rec.mp4', 'replay_public' => true]);
        $me->lives()->create(['title' => 'Live ami seulement', 'privacy' => 'friends', 'status' => 'ended', 'stream_key' => bin2hex(random_bytes(8)), 'liveable_type' => User::class, 'liveable_id' => $me->id,
            'started_at' => now()->subHour(), 'ended_at' => now()->subMinutes(10), 'replay_status' => 'ready', 'recording_path' => 'lives/rec2.mp4', 'replay_public' => true]);

        // Le visiteur connecté voit les vidéos (directes, reels) et le live public, pas ce qui est privé ; les onglets sont dans cet ordre
        $r = $this->actingAs($autre)->get("/{$me->username}/videos")->assertOk()
            ->assertSee('Ma vidéo directe')->assertSee('Mon reel visible')->assertSee('Mon live enregistré')
            ->assertDontSee('Vidéo secrète')->assertDontSee('Live ami seulement')->assertDontSee('Mon morceau');
        $r->assertSeeInOrder(['Publications', 'Vidéos', 'Photos', 'Audios', 'À propos', 'Amis']);
        $this->actingAs($autre)->get("/{$me->username}/audios")->assertOk()->assertSee('Mon morceau')->assertDontSee('Ma vidéo directe');
        $this->actingAs($autre)->get("/{$me->username}/photos")->assertOk()->assertSee('data-tab-audios', false);
        // Le propriétaire voit tout, y compris le privé
        $this->actingAs($me)->get("/{$me->username}/videos")->assertOk()->assertSee('Vidéo secrète')->assertSee('Live ami seulement');
        // Un compte bloqué ne voit rien
        UserBlock::create(['blocker_id' => $me->id, 'blocked_id' => $autre->id]);
        $this->actingAs($autre)->get("/{$me->username}/videos")->assertNotFound();
        $this->actingAs($autre)->get("/{$me->username}/audios")->assertNotFound();
    }
}
