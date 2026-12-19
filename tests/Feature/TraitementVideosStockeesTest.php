<?php

namespace Tests\Feature;

use App\Jobs\ProcessStoredVideoJob;
use App\Models\Ad;
use App\Models\AdAccount;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Story;
use App\Models\User;
use App\Services\VideoProcessor;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/** Vidéos de stories, messages et publicités : mêmes garanties que les vidéos de publication (MP4 720 p, sans métadonnées). */
class TraitementVideosStockeesTest extends TestCase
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

    private function creerVideo(string $fichier): void
    {
        $p = new Process([config('media.video.ffmpeg'), '-y', '-v', 'error', '-f', 'lavfi', '-i', 'testsrc=duration=2:size=1920x1080:rate=15',
            '-f', 'lavfi', '-i', 'sine=frequency=440:duration=2', '-c:v', 'libx264', '-pix_fmt', 'yuv420p', '-c:a', 'aac', '-shortest',
            '-metadata', 'title=Secret', '-metadata', 'location=+06.1234+001.2345/', $fichier]);
        $p->run();
        $this->assertTrue($p->isSuccessful(), $p->getErrorOutput());
    }

    private function contenuVideo(): string
    {
        $f = tempnam(sys_get_temp_dir(), 'v').'.mp4';
        $this->creerVideo($f);
        $c = file_get_contents($f);
        @unlink($f);
        return $c;
    }

    private function verifierConversion(string $ancien, string $nouveau): void
    {
        $disk = Storage::disk(media_disk());
        $this->assertNotSame($ancien, $nouveau);
        $this->assertStringEndsWith('.mp4', $nouveau);
        $this->assertFalse($disk->exists($ancien), 'la vidéo d\'origine est supprimée');
        $this->assertTrue($disk->exists($nouveau));
        $info = app(VideoProcessor::class)->probe($disk->path($nouveau));
        $this->assertSame(720, $info['height']);
        $tags = new Process([config('media.video.ffprobe'), '-v', 'error', '-show_entries', 'format_tags', '-of', 'json', $disk->path($nouveau)]);
        $tags->run();
        $this->assertStringNotContainsString('Secret', $tags->getOutput());
        $this->assertStringNotContainsString('1.2345', $tags->getOutput());
    }

    public function test_une_video_de_story_est_convertie(): void
    {
        if (! $this->ffmpegDisponible()) $this->markTestSkipped('ffmpeg absent.');
        $u = User::factory()->create();
        Storage::disk(media_disk())->put('stories/2026/12/orig.mov', $this->contenuVideo());
        $s = $u->stories()->create(['type' => 'video', 'media_path' => 'stories/2026/12/orig.mov', 'privacy' => 'public', 'expires_at' => now()->addDay()]);

        ProcessStoredVideoJob::dispatchSync(Story::class, $s->id);

        $this->verifierConversion('stories/2026/12/orig.mov', $s->fresh()->media_path);
    }

    public function test_une_video_de_message_est_convertie_et_sa_taille_mise_a_jour(): void
    {
        if (! $this->ffmpegDisponible()) $this->markTestSkipped('ffmpeg absent.');
        [$a, $b] = [User::factory()->create(), User::factory()->create()];
        $c = Conversation::privateBetween($a, $b);
        Storage::disk(media_disk())->put('messages/2026/12/orig.mp4', $this->contenuVideo());
        $m = $c->messages()->create(['sender_id' => $a->id, 'type' => 'video', 'attachment' => 'messages/2026/12/orig.mp4', 'attachment_name' => 'v.mp4', 'attachment_size' => 1, 'sent_at' => now()]);

        ProcessStoredVideoJob::dispatchSync(Message::class, $m->id);

        $m->refresh();
        $this->verifierConversion('messages/2026/12/orig.mp4', $m->attachment);
        $this->assertSame(Storage::disk(media_disk())->size($m->attachment), (int) $m->attachment_size);
    }

    public function test_une_video_de_publicite_est_convertie_sans_toucher_aux_images(): void
    {
        if (! $this->ffmpegDisponible()) $this->markTestSkipped('ffmpeg absent.');
        $u = User::factory()->create();
        $compte = AdAccount::firstOrCreate(['user_id' => $u->id], ['name' => 'T']);
        $camp = \App\Models\AdCampaign::create(['ad_account_id' => $compte->id, 'user_id' => $u->id, 'name' => 'C', 'objective' => 'traffic', 'status' => 'active',
            'total_budget' => 5000, 'budget_held' => 0, 'total_spent' => 0, 'starts_at' => now(), 'currency' => 'XOF']);
        $set = \App\Models\AdSet::create(['campaign_id' => $camp->id, 'name' => 'S', 'status' => 'active', 'audience' => [], 'placements' => ['feed']]);
        $disk = Storage::disk(media_disk());
        $disk->put('ads/2026/12/a.jpg', 'image');
        $disk->put('ads/2026/12/b.mp4', $this->contenuVideo());
        $ad = Ad::create(['ad_set_id' => $set->id, 'name' => 'A', 'format' => 'video', 'headline' => 'H', 'body' => 'B', 'destination_url' => 'https://exemple.test',
            'media' => ['ads/2026/12/a.jpg', 'ads/2026/12/b.mp4'], 'status' => 'active']);

        ProcessStoredVideoJob::dispatchSync(Ad::class, $ad->id, 1);

        $media = $ad->fresh()->media;
        $this->assertSame('ads/2026/12/a.jpg', $media[0]);
        $this->assertTrue($disk->exists('ads/2026/12/a.jpg'));
        $this->verifierConversion('ads/2026/12/b.mp4', $media[1]);
    }

    public function test_un_fichier_illisible_est_conserve_sans_erreur(): void
    {
        if (! $this->ffmpegDisponible()) $this->markTestSkipped('ffmpeg absent.');
        $u = User::factory()->create();
        Storage::disk(media_disk())->put('stories/2026/12/x.mp4', 'pas une vidéo');
        $s = $u->stories()->create(['type' => 'video', 'media_path' => 'stories/2026/12/x.mp4', 'privacy' => 'public', 'expires_at' => now()->addDay()]);

        ProcessStoredVideoJob::dispatchSync(Story::class, $s->id);

        $this->assertSame('stories/2026/12/x.mp4', $s->fresh()->media_path);
        $this->assertTrue(Storage::disk(media_disk())->exists('stories/2026/12/x.mp4'));
    }

    public function test_enregistrement_supprime_ou_modele_inconnu_ne_plante_pas(): void
    {
        ProcessStoredVideoJob::dispatchSync(Story::class, 999999);
        ProcessStoredVideoJob::dispatchSync(User::class, 1);
        $this->assertTrue(ProcessStoredVideoJob::isVideoPath('a/b.MP4'));
        $this->assertFalse(ProcessStoredVideoJob::isVideoPath('a/b.jpg'));
        $this->assertFalse(ProcessStoredVideoJob::isVideoPath(null));
    }

    public function test_la_publication_d_une_story_video_planifie_la_conversion(): void
    {
        Bus::fake([ProcessStoredVideoJob::class]);
        $u = User::factory()->create();
        $this->actingAs($u)->postJson('/stories', ['type' => 'video', 'media' => UploadedFile::fake()->create('v.mp4', 100, 'video/mp4'), 'privacy' => 'public'])->assertCreated();
        Bus::assertDispatched(ProcessStoredVideoJob::class, fn ($j) => $j->model === Story::class);

        Bus::fake([ProcessStoredVideoJob::class]);
        $this->actingAs($u)->postJson('/stories', ['type' => 'text', 'text_content' => 'Salut'])->assertCreated();
        Bus::assertNotDispatched(ProcessStoredVideoJob::class);
    }
}
