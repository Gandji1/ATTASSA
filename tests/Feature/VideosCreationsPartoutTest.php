<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\PostMedia;
use App\Models\Reel;
use App\Models\User;
use App\Services\VideoProcessor;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/** Duo, collage et « utiliser ce son » sur n'importe quelle vidéo publiée, et liste des vidéos créées à partir d'une vidéo. */
class VideosCreationsPartoutTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        config(['filesystems.media' => 's3']);
        Storage::fake('s3', ['url' => 'https://media.attasabook.test']);
        VideoProcessor::forgetAvailability();
        if (! app(VideoProcessor::class)->available()) $this->markTestSkipped('ffmpeg absent.');
    }

    private function membre(): User { $u = User::factory()->create(); $u->assignRole('user'); return $u; }

    private function clip(int $s = 3, bool $son = true): UploadedFile
    {
        $f = tempnam(sys_get_temp_dir(), 'clip').'.mp4';
        $cmd = [config('media.video.ffmpeg'), '-y', '-v', 'error', '-f', 'lavfi', '-i', "testsrc=duration={$s}:size=320x568:rate=15"];
        if ($son) array_push($cmd, '-f', 'lavfi', '-i', "sine=frequency=440:duration={$s}");
        array_push($cmd, '-c:v', 'libx264', '-pix_fmt', 'yuv420p');
        if ($son) array_push($cmd, '-c:a', 'aac', '-shortest');
        $cmd[] = $f;
        $p = new Process($cmd); $p->run();
        $this->assertTrue($p->isSuccessful(), $p->getErrorOutput());
        return new UploadedFile($f, 'clip.mp4', 'video/mp4', null, true);
    }

    /** Publication ordinaire (pas un reel) avec une vraie vidéo stockée. */
    private function publicationVideo(User $u, bool $son = true, array $extra = []): Post
    {
        $path = 'posts/'.uniqid().'.mp4';
        Storage::disk('s3')->put($path, file_get_contents($this->clip(3, $son)->getPathname()));
        $post = Post::create(array_merge(['user_id' => $u->id, 'type' => 'video', 'privacy' => 'public', 'content' => 'Ma vidéo', 'allow_download' => true], $extra));
        PostMedia::create(['post_id' => $post->id, 'type' => 'video', 'path' => $path, 'duration' => 3, 'sort_order' => 0]);
        return $post;
    }

    public function test_le_studio_accepte_une_video_de_publication_ordinaire(): void
    {
        $auteur = $this->membre(); $autre = $this->membre();
        $post = $this->publicationVideo($auteur);

        foreach (['duet', 'stitch'] as $mode) {
            $this->actingAs($autre)->get(route('reels.create', ['mode' => $mode, 'post' => $post->id]))->assertOk();
        }
        $reel = Reel::where('post_id', $post->id)->firstOrFail();
        $this->assertTrue($reel->from_post);
        $this->assertSame($auteur->id, $reel->user_id);
        $this->assertNotNull($reel->sound_id, 'Le son de la vidéo est extrait pour « utiliser ce son ».');

        // le studio « son » reprend le son extrait de la vidéo
        $this->actingAs($autre)->get(route('reels.create', ['mode' => 'sound', 'post' => $post->id]))->assertOk();
        $this->assertSame(1, Reel::where('post_id', $post->id)->count(), 'Une seule fiche par vidéo.');
    }

    public function test_les_videos_creees_ne_polluent_pas_le_fil_des_reels(): void
    {
        $auteur = $this->membre(); $autre = $this->membre();
        $post = $this->publicationVideo($auteur);
        $this->actingAs($autre)->get(route('reels.create', ['mode' => 'duet', 'post' => $post->id]))->assertOk();
        $this->actingAs($autre)->get(route('reels.index'))->assertOk()->assertDontSee('data-reel-meta', false);
        $reel = Reel::where('post_id', $post->id)->first();
        $this->actingAs($autre)->get(route('reels.show', $reel))->assertRedirect(route('posts.show', $post->id));
    }

    public function test_video_sans_son_ou_sans_telechargement_ni_publication_cachee(): void
    {
        $auteur = $this->membre(); $autre = $this->membre();
        $muette = $this->publicationVideo($auteur, false);
        $this->actingAs($autre)->get(route('reels.create', ['mode' => 'sound', 'post' => $muette->id]))->assertRedirect()->assertSessionHas('error');

        $fermee = $this->publicationVideo($auteur, true, ['allow_download' => false]);
        $this->actingAs($autre)->get(route('reels.create', ['mode' => 'duet', 'post' => $fermee->id]))->assertRedirect()->assertSessionHas('error');
        // l'auteur, lui, peut toujours créer à partir de sa propre vidéo (duo, collage, son), même si les autres ne le peuvent pas
        foreach (['duet', 'stitch', 'sound'] as $mode) $this->actingAs($auteur)->get(route('reels.create', ['mode' => $mode, 'post' => $fermee->id]))->assertOk();
        $this->actingAs($auteur)->get(route('posts.show', $fermee->id))->assertOk()->assertSee('data-create-from-video', false);
        $this->actingAs($autre)->get(route('posts.show', $fermee->id))->assertOk()->assertDontSee('data-create-from-video', false);
        $privee = $this->publicationVideo($auteur, true, ['privacy' => 'only_me']);
        $this->actingAs($autre)->get(route('reels.create', ['mode' => 'duet', 'post' => $privee->id]))->assertRedirect()->assertSessionHas('error');
        // si l'auteur rouvre le téléchargement, c'est pris en compte
        $fermee->update(['allow_download' => true]);
        $this->actingAs($autre)->get(route('reels.create', ['mode' => 'duet', 'post' => $fermee->id]))->assertOk();
    }

    public function test_une_publication_sans_video_est_refusee(): void
    {
        $auteur = $this->membre(); $autre = $this->membre();
        $texte = Post::create(['user_id' => $auteur->id, 'type' => 'text', 'privacy' => 'public', 'content' => 'bonjour']);
        $this->actingAs($autre)->get(route('reels.create', ['mode' => 'duet', 'post' => $texte->id]))->assertRedirect()->assertSessionHas('error');
    }

    public function test_remixer_un_reel_avec_son_reprend_son_son(): void
    {
        $auteur = $this->membre(); $autre = $this->membre();
        $r = $this->actingAs($auteur)->post('/reels', ['video' => $this->clip(4), 'content' => 'Mon reel', 'duration' => 4, 'privacy' => 'public'], ['Accept' => 'application/json'])->assertCreated();
        $reel = Reel::findOrFail($r->json('reel_id'))->fresh();
        $this->assertNotNull($reel->sound_id);
        $this->actingAs($autre)->get(route('reels.create', ['remix' => $reel->id]))->assertRedirect(route('reels.create', ['mode' => 'sound', 'sound' => $reel->sound_id]));
    }

    public function test_page_des_creations_et_compteur_visibles_par_tous(): void
    {
        $auteur = $this->membre(); $autre = $this->membre(); $tiers = $this->membre();
        $post = $this->publicationVideo($auteur);
        $this->actingAs($autre)->get(route('reels.create', ['mode' => 'duet', 'post' => $post->id]))->assertOk();
        $orig = Reel::where('post_id', $post->id)->firstOrFail();

        // un duo et une réponse faits à partir de la vidéo
        $duo = $this->actingAs($autre)->post('/reels', ['video' => $this->clip(3), 'content' => 'Mon duo', 'duration' => 3, 'privacy' => 'public', 'mode' => 'duet', 'original_reel_id' => $orig->id, 'quality' => 'hd'], ['Accept' => 'application/json']);
        $this->assertContains($duo->status(), [201, 202], $duo->getContent());
        $this->assertSame(1, Reel::where('original_reel_id', $orig->id)->count());

        foreach ([$auteur, $autre, $tiers] as $m) {
            $this->actingAs($m)->get(route('reels.creations', $orig))->assertOk()->assertSee('1 vidéo créée', false);
        }
        // le compteur cliquable est sous la vidéo, dans le fil et sur la page de la publication
        $this->actingAs($tiers)->get(route('posts.show', $post->id))->assertOk()
            ->assertSee('data-creations-link', false)->assertSee(route('reels.creations', $orig), false)->assertSee('1 vidéo créée', false)
            ->assertSee('data-create-from-video', false)->assertSee('rounded-full object-cover', false)->assertSee($auteur->avatar_url ?? '/images/default-avatar.svg', false);
        // une vidéo créée à partir de ce duo compte aussi pour la vidéo principale, montrée en petit carré
        $duoReel = Reel::where('original_reel_id', $orig->id)->firstOrFail();
        $suite = $this->actingAs($tiers)->post('/reels', ['video' => $this->clip(3), 'content' => 'Duo du duo', 'duration' => 3, 'privacy' => 'public', 'mode' => 'duet', 'original_reel_id' => $duoReel->id, 'quality' => 'hd'], ['Accept' => 'application/json']);
        $this->assertContains($suite->status(), [201, 202], $suite->getContent());
        $petit = Reel::where('original_reel_id', $duoReel->id)->firstOrFail();
        $this->assertSame($orig->id, (int) $petit->root_reel_id);
        $this->actingAs($tiers)->get(route('posts.show', $post->id))->assertOk()->assertSee('2 vidéos créées', false);
        $this->actingAs($tiers)->get(route('posts.show', $petit->post_id))->assertOk()
            ->assertSee('data-video-original', false)->assertSee(route('reels.creations', $orig), false);
        // republiée, la vidéo garde au-dessus d'elle son auteur et son texte
        $this->actingAs($tiers)->postJson("/posts/{$post->id}/share", ['privacy' => 'public'])->assertSuccessful();
        $page = $this->actingAs($tiers)->get(route('posts.show', Post::where('shared_post_id', $post->id)->firstOrFail()->id))->assertOk()->getContent();
        $bloc = substr($page, strpos($page, 'data-publication-partagee'));
        $this->assertLessThan(strpos($bloc, '<video'), strpos($bloc, e($auteur->full_name)));
        // filtre par type
        $this->actingAs($tiers)->get(route('reels.creations', [$orig, 'type' => 'stitch']))->assertOk()->assertDontSee('data-creation>', false);
        $this->actingAs($tiers)->get(route('reels.creations', [$orig, 'type' => 'duet']))->assertOk()->assertSee('data-creation', false);
    }

    public function test_la_page_des_creations_respecte_la_visibilite(): void
    {
        $auteur = $this->membre(); $autre = $this->membre(); $bloque = $this->membre();
        $post = $this->publicationVideo($auteur);
        $this->actingAs($autre)->get(route('reels.create', ['mode' => 'duet', 'post' => $post->id]))->assertOk();
        $orig = Reel::where('post_id', $post->id)->firstOrFail();
        $post->update(['privacy' => 'only_me']);
        $this->actingAs($bloque)->get(route('reels.creations', $orig))->assertNotFound();
        $this->actingAs($auteur)->get(route('reels.creations', $orig))->assertOk();
    }

    public function test_pas_de_bouton_creer_sous_une_video_dont_le_telechargement_est_ferme(): void
    {
        $auteur = $this->membre(); $autre = $this->membre();
        $post = $this->publicationVideo($auteur, true, ['allow_download' => false]);
        $this->actingAs($autre)->get(route('posts.show', $post->id))->assertOk()->assertDontSee('data-create-from-video', false);
    }

    public function test_la_page_des_creations_montre_d_abord_la_video_principale_puis_de_petits_carres(): void
    {
        $auteur = $this->membre(); $autre = $this->membre();
        $post = $this->publicationVideo($auteur, true);
        $orig = app(\App\Services\ReelService::class)->adopt($post);
        $this->actingAs($autre);
        $html = $this->get(route('reels.creations', $orig))->assertOk()->getContent();
        $this->assertStringContainsString('data-creations-main', $html);
        $this->assertStringContainsString('<video', substr($html, strpos($html, 'data-creations-main'), 600), 'La vidéo principale est un vrai lecteur.');
        // aucune création : pas de grille ; avec une création : la grille vient après la vidéo principale, en petits carrés
        $this->assertStringNotContainsString('data-creations-grid', $html);
        $duo = $this->post('/reels', ['video' => $this->clip(3), 'content' => 'Mon duo', 'duration' => 3, 'privacy' => 'public', 'mode' => 'duet', 'original_reel_id' => $orig->id, 'quality' => 'hd'], ['Accept' => 'application/json']);
        $this->assertContains($duo->status(), [201, 202], $duo->getContent());
        $html = $this->get(route('reels.creations', $orig))->assertOk()->getContent();
        $this->assertGreaterThan(strpos($html, 'data-creations-main'), strpos($html, 'data-creations-grid'));
        $this->assertStringContainsString('aspect-ratio:1/1', $html);
        $this->assertStringNotContainsString('aspect-ratio:9/16', substr($html, strpos($html, 'data-creations-grid')));
    }

    public function test_l_icone_de_creation_est_le_swoosh_et_les_outils_du_studio_sont_visibles(): void
    {
        $auteur = $this->membre();
        $post = $this->publicationVideo($auteur, true);
        $this->actingAs($auteur)->get(route('posts.show', $post->id))->assertOk()->assertSee('M14 4.2 22 12', false);
        $studio = $this->actingAs($auteur)->get(route('reels.create'))->assertOk();
        foreach (['data-orientation', 'data-orient="portrait"', 'data-orient="landscape"', 'data-studio-tools', 'id="studio-volume"', 'id="studio-filter"', 'id="studio-speed"', 'id="studio-text"', 'id="studio-quality"'] as $marque) $studio->assertSee($marque, false);
        // la fenêtre de publication propose le choix du format à l'enregistrement et mène au studio
        $this->actingAs($auteur)->get('/')->assertOk()->assertSee('data-rec-orientation', false)->assertSee('data-open-studio', false);
    }

    public function test_une_video_portrait_ou_paysage_garde_ses_proportions_dans_le_fil(): void
    {
        $auteur = $this->membre();
        $port = $this->publicationVideo($auteur, true);
        $port->media()->where('type', 'video')->update(['width' => 720, 'height' => 1280]);
        $pay = $this->publicationVideo($auteur, true);
        $pay->media()->where('type', 'video')->update(['width' => 1280, 'height' => 720]);
        $this->actingAs($auteur);
        $this->get(route('posts.show', $port->id))->assertOk()->assertSee('data-video-ratio="0.563"', false);
        $this->get(route('posts.show', $pay->id))->assertOk()->assertSee('data-video-ratio="1.778"', false);
    }

    public function test_un_audio_publie_sert_aussi_au_duo_au_collage_et_au_son(): void
    {
        $auteur = $this->membre(); $autre = $this->membre();
        $f = tempnam(sys_get_temp_dir(), 'son').'.mp3';
        (new Process([config('media.video.ffmpeg'), '-y', '-v', 'error', '-f', 'lavfi', '-i', 'sine=frequency=440:duration=8', $f]))->mustRun();
        $path = 'posts/audios/'.uniqid().'.mp3';
        Storage::disk('s3')->put($path, file_get_contents($f));
        $post = Post::create(['user_id' => $auteur->id, 'type' => 'audio', 'privacy' => 'public', 'content' => 'Mon morceau', 'allow_download' => true]);
        PostMedia::create(['post_id' => $post->id, 'type' => 'audio', 'path' => $path, 'original_name' => 'Mon morceau.mp3', 'sort_order' => 0]);

        $this->actingAs($autre)->get(route('posts.show', $post))->assertOk()->assertSee('data-create-from-video', false);
        foreach (['duet', 'stitch', 'sound'] as $mode) {
            $this->actingAs($autre)->get(route('reels.create', ['mode' => $mode, 'post' => $post->id]))->assertOk();
        }
        $reel = Reel::where('post_id', $post->id)->sole();
        $this->assertTrue($reel->isFromAudio());
        $this->assertSame([8, 'Mon morceau'], [$reel->duration, $reel->sound->title]);
        Storage::disk('s3')->assertExists([$reel->video_path, $reel->thumbnail, $reel->sound->audio_path]);
        // La « vidéo » fabriquée a bien une image et du son
        $local = tempnam(sys_get_temp_dir(), 'carte').'.mp4';
        file_put_contents($local, Storage::disk('s3')->get($reel->video_path));
        $info = app(VideoProcessor::class)->probe($local);
        $this->assertSame([720, 1280, 'aac'], [$info['width'], $info['height'], $info['audio_codec']]);

        // L'auteur interdit le téléchargement : plus personne d'autre ne peut créer avec son audio
        $this->actingAs($auteur)->putJson(route('posts.update', $post), ['allow_download' => false])->assertOk();
        $this->assertFalse($reel->fresh()->allow_remix);
        $this->actingAs($autre)->get(route('reels.create', ['mode' => 'duet', 'post' => $post->id]))->assertRedirect()->assertSessionHas('error');
    }
}
