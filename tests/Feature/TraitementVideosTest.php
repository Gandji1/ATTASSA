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

    public function test_une_video_est_convertie_en_720p_sans_metadonnees_avec_un_apercu(): void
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
        $this->assertSame(720, $m->height);
        $this->assertSame(1280, $m->width);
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
        $this->assertStringContainsString('default,media', file_get_contents(base_path('docker/entrypoint.sh')));
    }
}
