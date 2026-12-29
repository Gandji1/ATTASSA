<?php

namespace Tests\Feature;

use App\Jobs\ProcessPostVideoJob;
use App\Models\Post;
use App\Models\PostMedia;
use App\Models\User;
use App\Services\VideoProcessor;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/** Vidéos de publication : aperçu, conversion MP4 720 p « démarrage rapide », sans métadonnées ; repli propre en cas d'échec. */
class TraitementVideosTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        Storage::fake(media_disk());
        Storage::fake('originals');
        config(['media.video.originals_persistent' => true, 'media.video.originals_min_free' => 0]);
    }

    private function ffmpegDisponible(): bool
    {
        VideoProcessor::forgetAvailability();
        return app(VideoProcessor::class)->available();
    }

    /** Vidéo de test réelle : motif + tonalité, titre et position GPS en métadonnées. */
    private function creerVideo(string $fichier, string $taille = '1920x1080', string $codec = 'libx264'): void
    {
        $p = new Process([config('media.video.ffmpeg'), '-y', '-v', 'error', '-f', 'lavfi', '-i', "testsrc=duration=2:size={$taille}:rate=15",
            '-f', 'lavfi', '-i', 'sine=frequency=440:duration=2', '-c:v', $codec, '-pix_fmt', 'yuv420p', '-c:a', 'aac', '-shortest',
            '-metadata', 'title=Secret', '-metadata', 'location=+06.1234+001.2345/', $fichier]);
        $p->run();
        $this->assertTrue($p->isSuccessful(), $p->getErrorOutput());
    }

    private function media(string $contenu, string $mime = 'video/mp4'): PostMedia
    {
        $u = User::factory()->create();
        $post = Post::create(['user_id' => $u->id, 'type' => 'video', 'privacy' => 'public']);
        Storage::disk(media_disk())->put('posts/videos/2026/12/origine.mp4', $contenu);
        return $post->media()->create(['type' => 'video', 'path' => 'posts/videos/2026/12/origine.mp4', 'size' => strlen($contenu), 'mime_type' => $mime, 'original_name' => 'v.mp4', 'sort_order' => 0]);
    }

    public function test_une_video_est_allegee_sans_metadonnees_avec_un_apercu(): void
    {
        if (! $this->ffmpegDisponible()) $this->markTestSkipped('ffmpeg absent.');
        $f = tempnam(sys_get_temp_dir(), 'v').'.mp4';
        $this->creerVideo($f);
        $m = $this->media(file_get_contents($f));

        ProcessPostVideoJob::dispatchSync($m);

        $m->refresh();
        $disk = Storage::disk(media_disk());
        $this->assertNotSame('posts/videos/2026/12/origine.mp4', $m->path);
        $this->assertFalse($disk->exists('posts/videos/2026/12/origine.mp4'), 'l\'original est remplacé');
        $this->assertTrue($disk->exists($m->path));
        $this->assertSame(480, $m->height);          // version diffusée : petit côté 480
        $this->assertSame(854, $m->width);
        $this->assertNotNull($m->allegee_at);
        $this->assertTrue(Storage::disk('originals')->exists($m->path_origine), 'la qualité d\'origine est gardée à part, sur le serveur');
        $this->assertFalse($disk->exists($m->path_origine), 'et plus dans le stockage en ligne');
        $this->assertArrayNotHasKey('path_origine', $m->toArray());
        $this->assertSame(2, $m->duration);
        $this->assertSame('video/mp4', $m->mime_type);
        $this->assertSame($disk->size($m->path), $m->size);
        $this->assertNotNull($m->thumbnail);
        [$w] = getimagesizefromstring($disk->get($m->thumbnail));
        $this->assertSame(480, $w);

        $out = $disk->path($m->path);
        $tags = (new Process([config('media.video.ffprobe'), '-v', 'error', '-show_entries', 'format_tags', '-of', 'json', $out]));
        $tags->run();
        $this->assertStringNotContainsString('Secret', $tags->getOutput());
        $this->assertStringNotContainsString('1.2345', $tags->getOutput());
        // « démarrage rapide » : l'atome moov précède les données (mdat)
        $debut = file_get_contents($out, false, null, 0, 4096);
        $this->assertLessThan(strpos($debut, 'mdat') ?: PHP_INT_MAX, strpos($debut, 'moov'));
    }

    /** Vidéo de test de $secondes secondes. */
    private function creerVideoDuree(string $fichier, int $secondes): void
    {
        $p = new Process([config('media.video.ffmpeg'), '-y', '-v', 'error', '-f', 'lavfi', '-i', "testsrc=duration={$secondes}:size=640x360:rate=15",
            '-f', 'lavfi', '-i', "sine=frequency=440:duration={$secondes}", '-c:v', 'libx264', '-pix_fmt', 'yuv420p', '-c:a', 'aac', '-shortest', $fichier]);
        $p->run();
        $this->assertTrue($p->isSuccessful(), $p->getErrorOutput());
    }

    public function test_la_partie_choisie_sur_la_barre_de_decoupe_est_la_seule_gardee(): void
    {
        if (! $this->ffmpegDisponible()) $this->markTestSkipped('ffmpeg absent.');
        $f = tempnam(sys_get_temp_dir(), 'v').'.mp4';
        $this->creerVideoDuree($f, 10);
        $m = $this->media(file_get_contents($f));
        $m->update(['trim_start' => 2.0, 'trim_end' => 6.0]);

        ProcessPostVideoJob::dispatchSync($m);

        $m->refresh();
        $this->assertEqualsWithDelta(4, $m->duration, 1);
        $this->assertNull($m->trim_start);
        $this->assertNull($m->trim_end);
        $this->assertNotNull($m->thumbnail);
        $this->assertTrue(Storage::disk(media_disk())->exists($m->path));
    }

    public function test_sans_decoupe_la_duree_reste_entiere_et_une_decoupe_invalide_est_ignoree(): void
    {
        if (! $this->ffmpegDisponible()) $this->markTestSkipped('ffmpeg absent.');
        $f = tempnam(sys_get_temp_dir(), 'v').'.mp4';
        $this->creerVideoDuree($f, 4);
        $m = $this->media(file_get_contents($f));
        // Début à 0 et fin au bout : rien à couper ; extrait de moins d'une demi-seconde : refusé, la vidéo reste entière
        $m->update(['trim_start' => 0, 'trim_end' => 4.0]);
        ProcessPostVideoJob::dispatchSync($m);
        $this->assertEqualsWithDelta(4, $m->fresh()->duration, 1);

        $m2 = $this->media(file_get_contents($f));
        $m2->update(['trim_start' => 1.0, 'trim_end' => 1.2]);
        ProcessPostVideoJob::dispatchSync($m2);
        $this->assertEqualsWithDelta(4, $m2->fresh()->duration, 1);
    }

    public function test_la_decoupe_choisie_est_enregistree_avec_la_publication_et_controlee(): void
    {
        \Illuminate\Support\Facades\Queue::fake();
        $u = User::factory()->create(); $u->assignRole('user');
        $this->actingAs($u)->postJson('/posts', ['type' => 'video', 'privacy' => 'public', 'attachments' => [UploadedFile::fake()->create('v.mp4', 300, 'video/mp4')],
            'trim_start' => 1.5, 'trim_end' => 9.25])->assertCreated();
        $media = PostMedia::where('type', 'video')->latest('id')->firstOrFail();
        $this->assertEquals(1.5, (float) $media->trim_start);
        $this->assertEquals(9.25, (float) $media->trim_end);
        \Illuminate\Support\Facades\Queue::assertPushed(ProcessPostVideoJob::class);

        // Fin avant le début : refusé
        $this->actingAs($u)->postJson('/posts', ['type' => 'video', 'privacy' => 'public', 'attachments' => [UploadedFile::fake()->create('v.mp4', 300, 'video/mp4')],
            'trim_start' => 5, 'trim_end' => 3])->assertStatus(422);
    }

    public function test_la_qualite_choisie_par_l_auteur_est_respectee_et_standard_reste_le_reglage_habituel(): void
    {
        if (! $this->ffmpegDisponible()) $this->markTestSkipped('ffmpeg absent.');
        $f = tempnam(sys_get_temp_dir(), 'v').'.mp4';
        $this->creerVideo($f);
        $u = User::factory()->create(); $u->assignRole('user');
        $publier = fn (array $plus) => $this->actingAs($u)->postJson('/posts', ['type' => 'video', 'privacy' => 'public', 'content' => 'v',
            'attachments' => [new UploadedFile($f, 'v.mp4', 'video/mp4', null, true)]] + $plus);

        foreach (['eco' => 360, 'standard' => 480, 'hd' => 720] as $qualite => $cote) {
            $publier(['video_quality' => $qualite])->assertCreated();       // file synchrone : la version diffusée est faite
            $m = PostMedia::latest('id')->firstOrFail();
            $this->assertSame($cote, $m->height, $qualite);
            $this->assertSame($qualite === 'standard' ? null : $qualite, $m->quality);
        }
        $publier(['video_quality' => '4k'])->assertStatus(422);

        // La même qualité suit un reel publié depuis le studio
        $this->actingAs($u)->postJson('/reels', ['video' => new UploadedFile($f, 'v.mp4', 'video/mp4', null, true), 'duration' => 2, 'video_quality' => 'fhd'])->assertCreated();
        $this->assertSame(['fhd', 1080], [($m = PostMedia::latest('id')->firstOrFail())->quality, $m->height]);
    }

    public function test_un_mp4_deja_conforme_n_est_pas_reencode(): void
    {
        if (! $this->ffmpegDisponible()) $this->markTestSkipped('ffmpeg absent.');
        $f = tempnam(sys_get_temp_dir(), 'v').'.mp4';
        $this->creerVideo($f, '640x360');
        $info = app(VideoProcessor::class)->probe($f);
        $this->assertFalse(app(VideoProcessor::class)->needsReencode($info));
        $m = $this->media(file_get_contents($f));
        ProcessPostVideoJob::dispatchSync($m);
        $m->refresh();
        $this->assertSame([640, 360], [$m->width, $m->height]);
        $this->assertSame('h264', app(VideoProcessor::class)->probe(Storage::disk(media_disk())->path($m->path))['video_codec']);
    }

    public function test_une_video_lourde_deja_publiee_est_recodee_par_le_rattrapage_et_pese_bien_moins(): void
    {
        if (! $this->ffmpegDisponible()) $this->markTestSkipped('ffmpeg absent.');
        // Vidéo de téléphone typique : MP4 H.264 en portrait, déjà « compatible » mais très lourde (grain)
        $f = tempnam(sys_get_temp_dir(), 'v').'.mp4';
        (new Process([config('media.video.ffmpeg'), '-y', '-v', 'error', '-f', 'lavfi', '-i', 'testsrc2=duration=4:size=720x1280:rate=30',
            '-vf', 'noise=alls=12:allf=t', '-c:v', 'libx264', '-preset', 'ultrafast', '-b:v', '6M', '-pix_fmt', 'yuv420p', $f]))->mustRun();
        $avant = filesize($f);
        $m = $this->media(file_get_contents($f));
        PostMedia::whereKey($m->id)->update(['created_at' => now()->subDay()]);

        $this->artisan('videos:alleger')->assertSuccessful();      // file synchrone en test

        $m->refresh();
        $this->assertSame([480, 854], [$m->width, $m->height]);
        $this->assertLessThan($avant / 5, $m->size, 'au moins cinq fois plus légère');
        $this->assertLessThan(600_000, $m->size);
        $this->assertTrue(Storage::disk('originals')->exists($m->path_origine));
        $this->artisan('videos:alleger')->expectsOutputToContain('0 vidéo')->assertSuccessful();
    }

    public function test_les_copies_d_origine_en_ligne_demenagent_sur_le_disque_du_serveur(): void
    {
        $enLigne = Storage::disk(media_disk());
        $enLigne->put('posts/videos/2026/12/origine/a.mp4', 'qualite-entiere');
        $enLigne->put('posts/videos/2026/12/diffusee.mp4', 'legere');

        // Sans disque persistant, rien ne bouge (jamais de copie dans un conteneur jetable)
        config(['media.video.originals_persistent' => false]);
        $this->artisan('videos:deplacer-origines')->assertSuccessful();
        $this->assertTrue($enLigne->exists('posts/videos/2026/12/origine/a.mp4'));

        config(['media.video.originals_persistent' => true]);
        $this->artisan('videos:deplacer-origines')->expectsOutputToContain('1 copie')->assertSuccessful();
        $this->assertSame('qualite-entiere', Storage::disk('originals')->get('posts/videos/2026/12/origine/a.mp4'));
        $this->assertFalse($enLigne->exists('posts/videos/2026/12/origine/a.mp4'));
        $this->assertTrue($enLigne->exists('posts/videos/2026/12/diffusee.mp4'));
    }

    public function test_un_fichier_illisible_reste_en_place_sans_erreur(): void
    {
        if (! $this->ffmpegDisponible()) $this->markTestSkipped('ffmpeg absent.');
        $m = $this->media('ceci n\'est pas une vidéo');
        ProcessPostVideoJob::dispatchSync($m);
        $m->refresh();
        $this->assertSame('posts/videos/2026/12/origine.mp4', $m->path);
        $this->assertTrue(Storage::disk(media_disk())->exists($m->path));
        $this->assertNull($m->thumbnail);
    }

    public function test_sans_ffmpeg_ou_desactive_rien_ne_change(): void
    {
        config(['media.video.transcode' => false]);
        VideoProcessor::forgetAvailability();
        $m = $this->media('contenu');
        ProcessPostVideoJob::dispatchSync($m);
        $this->assertSame('posts/videos/2026/12/origine.mp4', $m->fresh()->path);

        config(['media.video.transcode' => true, 'media.video.ffmpeg' => '/introuvable/ffmpeg']);
        VideoProcessor::forgetAvailability();
        $this->assertFalse(app(VideoProcessor::class)->available());
        ProcessPostVideoJob::dispatchSync($m);
        $this->assertSame('posts/videos/2026/12/origine.mp4', $m->fresh()->path);
        VideoProcessor::forgetAvailability();
    }

    public function test_l_envoi_d_une_video_planifie_le_traitement_sur_la_file_media(): void
    {
        Bus::fake();
        $u = User::factory()->create(); $u->assignRole('user');
        $video = UploadedFile::fake()->create('clip.mp4', 200, 'video/mp4');
        $this->actingAs($u)->post('/posts', ['content' => 'Ma vidéo', 'privacy' => 'public', 'attachments' => [$video]], ['Accept' => 'application/json'])->assertCreated();
        Bus::assertDispatched(ProcessPostVideoJob::class, fn ($j) => $j->queue === 'media' && $j->media->type === 'video');
    }

    public function test_la_configuration_de_file_laisse_le_temps_aux_videos(): void
    {
        $this->assertGreaterThan((int) config('media.video.timeout'), (int) config('queue.connections.redis.retry_after'), 'retry_after doit dépasser la durée max d\'une vidéo, sinon la tâche serait relancée en double');
        $this->assertStringContainsString('ffmpeg', file_get_contents(base_path('Dockerfile')));
        // Les vidéos ont leur propre processus : elles ne retardent ni les appels ni les notifications
        $this->assertStringContainsString('--queue=media', file_get_contents(base_path('docker/supervisord-queue.conf')));
        $this->assertStringContainsString('$0 != "media"', file_get_contents(base_path('docker/entrypoint.sh')));
    }
}
