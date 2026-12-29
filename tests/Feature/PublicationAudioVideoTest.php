<?php

namespace Tests\Feature;

use App\Jobs\ProcessPostVideoJob;
use App\Models\Post;
use App\Models\User;
use Database\Seeders\RolesSeeder;
use Database\Seeders\SettingsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Publications audio (tous formats, pochette), vidéo enregistrée à la caméra, icônes SVG. */
class PublicationAudioVideoTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        $this->seed(SettingsSeeder::class);
        $this->withoutMiddleware(ThrottleRequests::class);
        Storage::fake(media_disk());
    }

    private function membre(): User
    {
        return User::factory()->create();
    }

    /** @dataProvider formatsAudio */
    public function test_tous_les_formats_audio_sont_acceptes(string $nom, string $mime): void
    {
        $u = $this->membre();
        $this->actingAs($u)->post('/posts', [
            'content' => 'Ma musique', 'privacy' => 'public',
            'attachments' => [UploadedFile::fake()->create($nom, 400, $mime)],
        ], ['Accept' => 'application/json'])->assertCreated();

        $post = Post::latest('id')->first();
        $this->assertSame('audio', $post->type);
        $this->assertSame('audio', $post->media()->first()->type);
    }

    public static function formatsAudio(): array
    {
        return [
            'mp3' => ['chanson.mp3', 'audio/mpeg'], 'wav' => ['voix.wav', 'audio/x-wav'], 'm4a' => ['memo.m4a', 'video/mp4'],
            'ogg' => ['son.ogg', 'audio/ogg'], 'flac' => ['studio.flac', 'audio/flac'], 'aac' => ['clip.aac', 'audio/aac'],
            'wma' => ['vieux.wma', 'video/x-ms-asf'], 'amr' => ['appel.amr', 'application/octet-stream'], 'opus' => ['tchat.opus', 'audio/opus'],
            'webm' => ['vocal.weba', 'audio/webm'],
        ];
    }

    public function test_video_envoyee_par_morceaux_puis_publiee(): void
    {
        Queue::fake();
        config(['media.televersements' => storage_path('framework/testing/televersements')]);
        (new \Illuminate\Filesystem\Filesystem)->deleteDirectory(config('media.televersements'));
        $u = $this->membre();
        $octets = "\0\0\0\x18ftypisom\0\0\x02\0isomiso2".str_repeat('A', 4000);   // en-tête MP4 : reconnu comme vidéo
        $id = $this->actingAs($u)->postJson('/televersements', ['nom' => 'ma video.mp4'])->assertCreated()->json('id');
        $envoyer = fn (string $morceau, int $position) => $this->call('PUT', "/televersements/{$id}?position={$position}", [], [], [],
            ['CONTENT_TYPE' => 'application/octet-stream', 'CONTENT_LENGTH' => strlen($morceau), 'HTTP_ACCEPT' => 'application/json'], $morceau);

        $envoyer(substr($octets, 0, 1000), 0)->assertOk()->assertJson(['recu' => 1000]);
        $envoyer(substr($octets, 0, 1000), 0)->assertStatus(409)->assertJson(['recu' => 1000]);   // reprise au bon endroit
        $envoyer(substr($octets, 1000), 1000)->assertOk()->assertJson(['recu' => strlen($octets)]);
        $this->postJson("/televersements/{$id}/terminer", ['taille' => strlen($octets)])->assertOk();

        $publication = ['content' => 'Envoyée par morceaux', 'privacy' => 'public', '_televersements' => ['attachments.0' => $id]];
        // Un autre membre ne peut ni lire ni publier cet envoi
        $autre = $this->membre();
        $this->actingAs($autre)->getJson("/televersements/{$id}")->assertNotFound();
        $this->actingAs($autre)->postJson('/posts', $publication)->assertStatus(410);

        $this->actingAs($u)->postJson('/posts', $publication)->assertCreated();
        $media = Post::latest('id')->first()->media()->first();
        $this->assertSame('video', $media->type);
        $this->assertSame($octets, Storage::disk(media_disk())->get($media->path));
        $this->getJson("/televersements/{$id}")->assertNotFound();   // le fichier temporaire est effacé
        Queue::assertPushed(ProcessPostVideoJob::class);
    }

    public function test_pochette_audio_enregistree_comme_miniature(): void
    {
        $u = $this->membre();
        $this->actingAs($u)->post('/posts', [
            'content' => '', 'privacy' => 'public',
            'attachments' => [UploadedFile::fake()->create('titre.mp3', 300, 'audio/mpeg')],
            'audio_cover' => UploadedFile::fake()->image('pochette.jpg', 600, 600),
        ], ['Accept' => 'application/json'])->assertCreated();

        $media = Post::latest('id')->first()->media()->first();
        $this->assertNotNull($media->thumbnail);
        Storage::disk(media_disk())->assertExists($media->thumbnail);
        $this->assertNotNull($media->thumbnail_url);
    }

    public function test_pochette_doit_etre_une_image(): void
    {
        $u = $this->membre();
        $this->actingAs($u)->post('/posts', [
            'content' => 'x', 'attachments' => [UploadedFile::fake()->create('titre.mp3', 300, 'audio/mpeg')],
            'audio_cover' => UploadedFile::fake()->create('pas-une-image.pdf', 10, 'application/pdf'),
        ], ['Accept' => 'application/json'])->assertStatus(422)->assertJsonValidationErrors('audio_cover');
    }

    public function test_fichier_dangereux_refuse(): void
    {
        $u = $this->membre();
        $this->actingAs($u)->post('/posts', [
            'content' => 'x', 'attachments' => [UploadedFile::fake()->create('virus.exe', 10, 'application/x-msdownload')],
        ], ['Accept' => 'application/json'])->assertStatus(422)->assertJsonValidationErrors('attachments.0');
    }

    public function test_video_enregistree_a_la_camera_est_une_publication_video_traitee(): void
    {
        Queue::fake();
        $u = $this->membre();
        // MediaRecorder produit du WebM (Chrome/Firefox) ou du MP4 (Safari) ; 10 min ≈ 90 Mo : au-dessus de l'ancienne limite de 100 Mo non, mais testons 95 Mo
        $this->actingAs($u)->post('/posts', [
            'content' => 'Ma vidéo', 'privacy' => 'public',
            'attachments' => [UploadedFile::fake()->create('video-20261220.webm', 95 * 1024, 'video/webm')],
        ], ['Accept' => 'application/json'])->assertCreated();

        $post = Post::latest('id')->first();
        $this->assertSame('video', $post->type);
        Queue::assertPushed(ProcessPostVideoJob::class);
    }

    public function test_publication_audio_affiche_un_lecteur(): void
    {
        $u = $this->membre();
        $this->actingAs($u)->post('/posts', [
            'content' => 'Écoutez', 'privacy' => 'public',
            'attachments' => [UploadedFile::fake()->create('ma-chanson.mp3', 200, 'audio/mpeg')],
        ], ['Accept' => 'application/json'])->assertCreated();
        $post = Post::latest('id')->first();

        $this->actingAs($u)->get("/posts/{$post->id}")->assertOk()
            ->assertSee('audioPlayer()', false)->assertSee('ma-chanson');
    }

    public function test_composeur_propose_enregistrement_audio_et_icones_svg(): void
    {
        $u = $this->membre();
        $this->actingAs($u)->get('/')->assertOk();
        $html = view('components.create-post-modal')->render();
        $this->assertStringContainsString('openRecorder(\'video\')', $html);
        $this->assertStringContainsString('openRecorder(\'audio\')', $html);
        $this->assertStringContainsString('tab===\'audio\'', $html);
        // Plus d'emojis en guise d'icônes dans le composeur
        foreach (['🖼️', '🎬', '📍', '🎞️', '📝', '📊'] as $emoji) {
            $this->assertStringNotContainsString($emoji, $html, "emoji $emoji encore présent");
        }
    }

    public function test_les_emojis_de_donnees_se_resolvent_en_icones_svg(): void
    {
        $emojis = ['🚩', '⚖️', '📣', '✔️', '💸', '🛡️', '📝', '💬', '👍', '✉️', '📸', '🔴', '🛒', '💼', '📅', '👪', '❤️', '🔁', '📞', '👥', '➕', '🎂', '📰', '🏘️', '🛍️', '📄', '♟️', '💳', '⭐', '🔐', '@️', '#️⃣', '⭕'];
        foreach ($emojis as $e) {
            $this->assertNotNull(\App\Support\IconMap::resolve($e), "emoji sans icône : $e");
        }
        $this->assertSame('video', \App\Support\IconMap::resolve('video'));
        $this->assertNull(\App\Support\IconMap::resolve('n-importe-quoi'));
        $this->assertStringContainsString('<svg', view('components.icon', ['name' => '🔴'])->render());
        $this->assertStringContainsString('<svg', \Illuminate\Support\Facades\Blade::render('<x-empty icon="📅" title="Rien" />'));
    }

    public function test_bouton_statistiques_en_premier_dans_la_barre_du_bas_de_l_auteur(): void
    {
        $u = $this->membre();
        $this->actingAs($u)->post('/posts', ['content' => 'Mon texte', 'privacy' => 'public'], ['Accept' => 'application/json'])->assertCreated();
        $post = Post::latest('id')->first();
        $html = $this->actingAs($u)->get("/posts/{$post->id}")->assertOk()->getContent();
        $iStats = strpos($html, 'data-post-stats-btn');
        $this->assertNotFalse($iStats);
        $this->assertLessThan(strpos($html, 'post-action-btn w-full'), $iStats, 'Statistiques doit précéder J\'aime');
        // un autre membre ne voit pas le bouton
        $autre = $this->membre();
        $this->actingAs($autre)->get("/posts/{$post->id}")->assertOk()->assertDontSee('data-post-stats-btn', false);
    }

    public function test_lecteur_audio_grand_format_avec_icone_lecture_et_barre_cachee_avant_lecture(): void
    {
        $html = \Illuminate\Support\Facades\Blade::render('<x-audio-player src="/x.mp3" cover="/c.jpg" title="Ma chanson" />');
        $this->assertStringContainsString('aspect-ratio:16/9', $html);
        $this->assertStringContainsString('x-show="started"', $html);   // barre de progression : après le premier lancement seulement
        $this->assertStringContainsString('aria-label', $html);
        $this->assertStringContainsString('/c.jpg', $html);
    }
}
