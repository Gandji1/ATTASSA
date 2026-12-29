<?php

namespace Tests\Feature;

use App\Events\LiveSignal;
use App\Events\LiveStateChanged;
use App\Jobs\AssembleLiveReplayJob;
use App\Models\Live;
use App\Models\User;
use App\Models\UserBlock;
use App\Notifications\LiveReplayReady;
use App\Services\VideoProcessor;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/** Rediffusion des lives : enregistrement par morceaux, assemblage, lecture, téléchargement décidé par l'hôte. */
class LiveRediffusionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        Cache::flush();
        Storage::fake(media_disk());
        config(['services.livekit' => ['url' => 'wss://lk.test', 'api_url' => null, 'api_key' => 'APItestkey',
            'api_secret' => 'secret-de-test-assez-long-pour-hs256-0123456789', 'token_ttl' => 7200, 'call_room_max' => 12]]);
        Event::fake([LiveStateChanged::class, LiveSignal::class]);
        \Illuminate\Support\Facades\Http::fake();
    }

    private function live(User $host, array $o = []): Live
    {
        return $host->lives()->create($o + [
            'title' => 'Mon live', 'privacy' => 'public', 'status' => 'live', 'stream_key' => bin2hex(random_bytes(8)),
            'liveable_type' => User::class, 'liveable_id' => $host->id, 'started_at' => now()->subMinutes(5),
        ]);
    }

    /** Un live terminé dont la rediffusion est prête (fichier factice). */
    private function pret(User $host, array $o = []): Live
    {
        $l = $this->live($host, $o + ['status' => 'ended', 'ended_at' => now()->subHour()]);
        Storage::disk(media_disk())->put('lives/replays/2027/01/x.mp4', 'octets-de-la-video');
        // Publié par défaut dans les essais : le choix de l'hôte a son propre essai
        $l->forceFill($o + ['replay_public' => true, 'replay_status' => 'ready', 'recording_path' => 'lives/replays/2027/01/x.mp4', 'replay_duration' => 125, 'replay_size' => 18])->save();
        return $l->fresh();
    }

    private function envoyer(User $u, Live $l, int $seg, int $seq, string $contenu = 'abc')
    {
        return $this->actingAs($u)->post("/live/{$l->id}/enregistrement", ['chunk' => UploadedFile::fake()->createWithContent('c.part', $contenu), 'seg' => $seg, 'seq' => $seq, 'mime' => 'video/webm'], ['Accept' => 'application/json']);
    }

    private function ffmpeg(): bool { VideoProcessor::forgetAvailability(); return app(VideoProcessor::class)->available(); }

    /** Vidéo WebM de test (image + son), découpée en 3 morceaux comme le ferait MediaRecorder. */
    private function webm(int $secondes, string $taille = '320x568'): array
    {
        $f = tempnam(sys_get_temp_dir(), 'rec').'.webm';
        $p = new Process([config('media.video.ffmpeg'), '-y', '-v', 'error', '-f', 'lavfi', '-i', "testsrc=duration={$secondes}:size={$taille}:rate=15",
            '-f', 'lavfi', '-i', "sine=frequency=440:duration={$secondes}", '-c:v', 'libvpx', '-b:v', '300k', '-c:a', 'libopus', '-shortest', $f]);
        $p->run();
        $this->assertTrue($p->isSuccessful(), $p->getErrorOutput());
        $bin = file_get_contents($f); @unlink($f);
        return str_split($bin, (int) ceil(strlen($bin) / 3));
    }

    // ── Réception des morceaux ──────────────────────────────────

    public function test_l_hote_envoie_des_morceaux_et_eux_seuls(): void
    {
        $host = User::factory()->create(); $autre = User::factory()->create(); $live = $this->live($host);
        $this->envoyer($host, $live, 0, 0)->assertOk()->assertJson(['ok' => true]);
        $this->envoyer($host, $live, 0, 1)->assertOk();
        $live->refresh();
        $this->assertSame('recording', $live->replay_status);
        $this->assertNotEmpty($live->rec_key);
        Storage::disk(media_disk())->assertExists("live-rec/{$live->rec_key}/00-000000.part");
        Storage::disk(media_disk())->assertExists("live-rec/{$live->rec_key}/00-000001.part");
        $this->envoyer($autre, $live, 0, 2)->assertForbidden();
    }

    public function test_pas_de_morceau_si_le_live_n_est_pas_enregistre_ou_si_l_enregistrement_est_clos(): void
    {
        $host = User::factory()->create();
        $this->envoyer($host, $this->live($host, ['record' => false]), 0, 0)->assertStatus(409);
        $vieux = $this->live($host, ['status' => 'ended', 'ended_at' => now()->subHour(), 'rec_key' => 'k', 'replay_status' => 'recording']);
        $this->envoyer($host, $vieux, 0, 0)->assertStatus(409);
        $recent = $this->live($host, ['status' => 'ended', 'ended_at' => now()->subMinutes(2), 'rec_key' => 'k2', 'replay_status' => 'recording']);
        $this->envoyer($host, $recent, 0, 0)->assertOk();      // dernier morceau arrivé juste après la fin
        $pret = $this->pret($host);
        $this->envoyer($host, $pret, 0, 0)->assertStatus(409);
        $this->envoyer($host, $this->live($host), 100, 0)->assertStatus(422);   // segment hors limites
        $this->envoyer($host, $this->live($host), 99, 0)->assertOk();            // un nouveau segment à chaque arrivée/départ d'invités : jusqu'à 100
    }

    public function test_la_fin_du_live_planifie_l_assemblage_seulement_s_il_y_a_un_enregistrement(): void
    {
        Queue::fake();
        $host = User::factory()->create();
        $avec = $this->live($host); $this->envoyer($host, $avec, 0, 0)->assertOk();
        $this->actingAs($host)->postJson("/live/{$avec->id}/end")->assertOk()->assertJsonPath('summary.replay', true);
        Queue::assertPushed(AssembleLiveReplayJob::class, fn ($j) => $j->liveId === $avec->id);

        Queue::fake();
        $sans = $this->live($host);
        $this->actingAs($host)->postJson("/live/{$sans->id}/end")->assertOk()->assertJsonPath('summary.replay', false);
        Queue::assertNotPushed(AssembleLiveReplayJob::class);
    }

    public function test_la_creation_d_un_live_enregistre_les_choix_de_l_hote(): void
    {
        $host = User::factory()->create();
        $id = $this->actingAs($host)->postJson('/live', ['privacy' => 'public', 'record' => false, 'allow_download' => false])->assertCreated()->json('live_id');
        $l = Live::findOrFail($id);
        $this->assertFalse($l->record); $this->assertFalse($l->allow_download);
        $id2 = $this->actingAs($host)->postJson('/live', ['privacy' => 'public'])->assertCreated()->json('live_id');
        $this->assertFalse(Live::findOrFail($id2)->record);   // jamais d'enregistrement sans demande
        $this->assertTrue(Live::findOrFail($id2)->allow_download);
        $this->actingAs($host)->get('/live/create')->assertOk()->assertSee('data-allow-download', false)->assertSee('data-rec-option', false);
    }

    public function test_l_hote_demarre_et_arrete_l_enregistrement_pendant_le_live(): void
    {
        Queue::fake();
        $host = User::factory()->create();
        $l = $this->live($host, ['record' => false]);
        $this->envoyer($host, $l, 0, 0)->assertStatus(409);
        $this->actingAs($host)->patchJson("/live/{$l->id}/settings", ['record' => true])->assertOk();
        $this->envoyer($host, $l, 0, 0)->assertOk();
        $this->actingAs($host)->patchJson("/live/{$l->id}/settings", ['record' => false])->assertOk();
        $this->envoyer($host, $l, 0, 1)->assertOk();          // la fin de ce qui était déjà filmé
        $this->actingAs($host)->postJson("/live/{$l->id}/end")->assertOk()->assertJsonPath('summary.replay', true);
    }

    public function test_un_live_abandonne_est_clos_meme_sans_enregistrement(): void
    {
        $host = User::factory()->create();
        $l = $this->live($host, ['record' => false]);
        $salles = [['name' => 'live-'.$l->id]]; $gens = [['identity' => 'u'.$host->id]];
        \Illuminate\Support\Facades\Http::swap(new \Illuminate\Http\Client\Factory());
        \Illuminate\Support\Facades\Http::fake([
            '*ListRooms' => function () use (&$salles) { return \Illuminate\Support\Facades\Http::response(['rooms' => $salles]); },
            '*ListParticipants' => function () use (&$gens) { return \Illuminate\Support\Facades\Http::response(['participants' => $gens]); },
            '*' => \Illuminate\Support\Facades\Http::response([]),
        ]);
        Artisan::call('lives:replays-entretien');
        $this->travel(15)->minutes(); Artisan::call('lives:replays-entretien');
        $this->assertSame('live', $l->fresh()->status);        // l'hôte est là
        $salles = [];
        Artisan::call('lives:replays-entretien');
        $this->assertSame('live', $l->fresh()->status);        // une absence d'un instant ne suffit pas
        $this->travel(10)->minutes(); Artisan::call('lives:replays-entretien');
        $this->assertSame('ended', $l->fresh()->status);
    }

    public function test_le_nettoyage_efface_tous_les_enregistrements_et_garde_les_lives(): void
    {
        $host = User::factory()->create();
        $pret = $this->pret($host);
        $enCours = $this->live($host, ['rec_key' => 'abc', 'replay_status' => 'recording']);
        Storage::disk(media_disk())->put('live-rec/abc/00-000000.part', 'x');
        (require database_path('migrations/2027_02_19_090000_enregistrement_des_lives_a_la_demande.php'))->up();

        Storage::disk(media_disk())->assertMissing('lives/replays/2027/01/x.mp4');
        Storage::disk(media_disk())->assertMissing('live-rec/abc/00-000000.part');
        $this->assertSame(['deleted', null, false], [$pret->fresh()->replay_status, $pret->fresh()->recording_path, $pret->fresh()->record]);
        $this->assertSame(['live', null, false], [$enCours->fresh()->status, $enCours->fresh()->replay_status, $enCours->fresh()->record]);
    }

    // ── Assemblage ──────────────────────────────────────────────

    public function test_les_morceaux_sont_assembles_en_mp4_lisible_avec_notification(): void
    {
        if (! $this->ffmpeg()) $this->markTestSkipped('ffmpeg absent.');
        Notification::fake();
        $host = User::factory()->create(); $live = $this->live($host);
        foreach ($this->webm(6) as $i => $morceau) $this->envoyer($host, $live, 0, $i, $morceau)->assertOk();
        $live->refresh(); $cle = $live->rec_key;
        $live->update(['status' => 'ended', 'ended_at' => now()]);

        (new AssembleLiveReplayJob($live->id))->handle(app(VideoProcessor::class));
        $live->refresh();
        $this->assertSame('ready', $live->replay_status);
        $this->assertStringEndsWith('.mp4', $live->recording_path);
        $this->assertGreaterThanOrEqual(5, $live->replay_duration);
        $this->assertLessThanOrEqual(7, $live->replay_duration);
        $this->assertNull($live->rec_key);
        Storage::disk(media_disk())->assertExists($live->recording_path);
        Storage::disk(media_disk())->assertMissing("live-rec/{$cle}/00-000000.part");
        $this->assertNotEmpty($live->replay_thumbnail);
        Notification::assertSentTo($host, LiveReplayReady::class);

        // Le fichier produit est un vrai MP4 H.264/AAC
        $tmp = tempnam(sys_get_temp_dir(), 'ck').'.mp4'; file_put_contents($tmp, Storage::disk(media_disk())->get($live->recording_path));
        $info = app(VideoProcessor::class)->probe($tmp); @unlink($tmp);
        $this->assertSame('h264', $info['video_codec']); $this->assertSame('aac', $info['audio_codec']);

        // Relancer le travail ne refait rien
        (new AssembleLiveReplayJob($live->id))->handle(app(VideoProcessor::class));
        $this->assertSame('ready', $live->fresh()->replay_status);
    }

    public function test_une_reconnexion_de_l_hote_donne_deux_segments_assembles_en_une_seule_video(): void
    {
        if (! $this->ffmpeg()) $this->markTestSkipped('ffmpeg absent.');
        Notification::fake();
        $host = User::factory()->create(); $live = $this->live($host);
        foreach ($this->webm(4) as $i => $m) $this->envoyer($host, $live, 0, $i, $m)->assertOk();
        foreach ($this->webm(4, '240x426') as $i => $m) $this->envoyer($host, $live, 1, $i, $m)->assertOk();
        $live->update(['status' => 'ended', 'ended_at' => now()]);
        (new AssembleLiveReplayJob($live->id))->handle(app(VideoProcessor::class));
        $live->refresh();
        $this->assertSame('ready', $live->replay_status);
        $this->assertGreaterThanOrEqual(7, $live->replay_duration);
        $this->assertLessThanOrEqual(10, $live->replay_duration);
    }

    public function test_un_enregistrement_trop_court_ou_vide_ne_laisse_rien(): void
    {
        if (! $this->ffmpeg()) $this->markTestSkipped('ffmpeg absent.');
        $host = User::factory()->create();
        $live = $this->live($host);
        foreach ($this->webm(1) as $i => $m) $this->envoyer($host, $live, 0, $i, $m)->assertOk();
        $cle = $live->fresh()->rec_key;
        $live->update(['status' => 'ended', 'ended_at' => now()]);
        (new AssembleLiveReplayJob($live->id))->handle(app(VideoProcessor::class));
        $live->refresh();
        $this->assertNull($live->replay_status); $this->assertNull($live->recording_path); $this->assertNull($live->rec_key);
        $this->assertSame([], Storage::disk(media_disk())->files("live-rec/{$cle}"));
    }

    public function test_un_enregistrement_illisible_est_marque_en_echec_sans_planter(): void
    {
        if (! $this->ffmpeg()) $this->markTestSkipped('ffmpeg absent.');
        $host = User::factory()->create(); $live = $this->live($host);
        $this->envoyer($host, $live, 0, 0, 'ceci n\'est pas une video')->assertOk();
        $live->update(['status' => 'ended', 'ended_at' => now()]);
        (new AssembleLiveReplayJob($live->id))->handle(app(VideoProcessor::class));
        $this->assertSame('failed', $live->fresh()->replay_status);
    }

    // ── Lecture, visibilité, téléchargement ─────────────────────

    public function test_la_page_de_rediffusion_respecte_la_confidentialite_et_compte_les_vues(): void
    {
        $host = User::factory()->create(); $ami = User::factory()->create(); $etranger = User::factory()->create(); $bloque = User::factory()->create();
        \App\Models\Friendship::create(['sender_id' => $ami->id, 'receiver_id' => $host->id, 'status' => 'accepted']);
        $publique = $this->pret($host);
        $amis = $this->pret($host, ['privacy' => 'friends']);
        $privee = $this->pret($host, ['privacy' => 'only_me']);
        UserBlock::create(['blocker_id' => $host->id, 'blocked_id' => $bloque->id]);

        $this->actingAs($etranger)->get("/live/{$publique->id}/rediffusion")->assertOk()->assertSee('data-replay-video', false)->assertSee($publique->replay_url, false);
        $this->assertSame(1, $publique->fresh()->replay_views);
        $this->actingAs($etranger)->get("/live/{$publique->id}/rediffusion")->assertOk();
        $this->assertSame(1, $publique->fresh()->replay_views, 'une vue par membre et par heure');
        $this->actingAs($host)->get("/live/{$publique->id}/rediffusion")->assertOk();
        $this->assertSame(1, $publique->fresh()->replay_views, 'l\'hôte ne gonfle pas ses vues');

        $this->actingAs($etranger)->get("/live/{$amis->id}/rediffusion")->assertNotFound();
        $this->actingAs($ami)->get("/live/{$amis->id}/rediffusion")->assertOk();
        $this->actingAs($ami)->get("/live/{$privee->id}/rediffusion")->assertNotFound();
        $this->actingAs($host)->get("/live/{$privee->id}/rediffusion")->assertOk();
        $this->actingAs($bloque)->get("/live/{$publique->id}/rediffusion")->assertNotFound();
    }

    public function test_rien_n_est_rediffuse_sans_le_choix_de_l_hote(): void
    {
        $hote = User::factory()->create(); $hote->assignRole('user');
        $autre = User::factory()->create(); $autre->assignRole('user');
        $l = $this->pret($hote, ['replay_public' => false, 'title' => 'Secret']);

        // Privé : ni les membres ni les visiteurs ne le voient ; l'hôte le retrouve dans « Mes enregistrements »
        $this->actingAs($autre)->get("/live/{$l->id}/rediffusion")->assertNotFound();
        $this->actingAs($autre)->get('/live')->assertDontSee('Secret');
        $this->actingAs($hote)->get('/live')->assertSee('data-my-replay="'.$l->id.'"', false);
        $this->actingAs($hote)->get("/live/{$l->id}/rediffusion")->assertOk()->assertSee('data-replay-publish', false);
        $this->actingAs($autre)->patchJson("/live/{$l->id}/rediffusion", ['publish' => true])->assertForbidden();

        // Il choisit de rediffuser, puis retire
        $this->actingAs($hote)->patchJson("/live/{$l->id}/rediffusion", ['publish' => true])->assertOk()->assertJson(['publish' => true]);
        $this->actingAs($autre)->get("/live/{$l->id}/rediffusion")->assertOk();
        $this->actingAs($hote)->patchJson("/live/{$l->id}/rediffusion", ['publish' => false])->assertOk();
        $this->actingAs($autre)->get("/live/{$l->id}/rediffusion")->assertNotFound();

        // Supprimé pendant la préparation : un morceau en retard ne recrée rien
        $encours = $this->live($hote, ['status' => 'ended', 'ended_at' => now(), 'record' => true]);
        $encours->forceFill(['replay_status' => 'recording', 'rec_key' => 'cle'])->save();
        $this->actingAs($hote)->get("/live/{$encours->id}/rediffusion")->assertOk()->assertSee('data-replay-preparing', false);
        $this->actingAs($hote)->deleteJson("/live/{$encours->id}/rediffusion")->assertOk();
        $this->envoyer($hote, $encours, 0, 1)->assertStatus(409);
        $this->assertSame('deleted', $encours->fresh()->replay_status);
        $this->actingAs($hote)->patchJson("/live/{$encours->id}/rediffusion", ['publish' => true])->assertStatus(409);
    }

    public function test_un_visiteur_voit_les_rediffusions_publiques_seulement(): void
    {
        $host = User::factory()->create();
        $publique = $this->pret($host); $amis = $this->pret($host, ['privacy' => 'friends']);
        auth()->logout();
        $this->get("/live/{$publique->id}/rediffusion")->assertOk()->assertSee('property="og:type"', false);
        $this->get("/live/{$amis->id}/rediffusion")->assertNotFound();
        $this->get("/live/{$publique->id}/rediffusion/telecharger")->assertRedirect();
        $this->get('/live')->assertOk()->assertSee("/live/{$publique->id}/rediffusion", false)->assertDontSee("/live/{$amis->id}/rediffusion", false);
    }

    public function test_un_live_termine_avec_rediffusion_renvoie_vers_la_rediffusion(): void
    {
        $host = User::factory()->create(); $fan = User::factory()->create();
        $l = $this->pret($host);
        $this->actingAs($fan)->get("/live/{$l->id}")->assertRedirect("/live/{$l->id}/rediffusion");
        auth()->logout();
        $this->get("/live/{$l->id}")->assertRedirect("/live/{$l->id}/rediffusion");
        $this->actingAs($fan)->get('/live')->assertOk()->assertSee("/live/{$l->id}/rediffusion", false)->assertSee('Rediffusions');
    }

    public function test_le_telechargement_depend_du_choix_de_l_hote(): void
    {
        $host = User::factory()->create(); $autre = User::factory()->create(); $admin = User::factory()->create(); $admin->assignRole('admin');
        $ouvert = $this->pret($host, ['allow_download' => true]);
        $ferme = $this->pret($host, ['allow_download' => false]);

        $r = $this->actingAs($autre)->get("/live/{$ouvert->id}/rediffusion/telecharger")->assertOk();
        $this->assertStringContainsString('attachment', $r->headers->get('content-disposition'));
        $this->actingAs($autre)->get("/live/{$ouvert->id}/rediffusion")->assertSee('data-replay-download', false)->assertDontSee('nodownload', false);

        $this->actingAs($autre)->get("/live/{$ferme->id}/rediffusion/telecharger")->assertForbidden();
        $this->actingAs($autre)->get("/live/{$ferme->id}/rediffusion")->assertOk()->assertDontSee('data-replay-download', false)->assertSee('nodownload', false);
        $this->actingAs($host)->get("/live/{$ferme->id}/rediffusion/telecharger")->assertOk();
        $this->actingAs($admin)->get("/live/{$ferme->id}/rediffusion/telecharger")->assertOk();
        $this->actingAs($host)->get("/live/{$ferme->id}/rediffusion")->assertSee('data-replay-owner', false)->assertSee('data-replay-download', false);
        $this->actingAs($autre)->get("/live/{$ferme->id}/rediffusion")->assertDontSee('data-replay-owner', false);
    }

    public function test_l_hote_change_d_avis_et_supprime_sa_rediffusion(): void
    {
        $host = User::factory()->create(); $autre = User::factory()->create(); $mod = User::factory()->create(); $mod->assignRole('moderator');
        $l = $this->pret($host);
        $this->actingAs($autre)->patchJson("/live/{$l->id}/rediffusion", ['allow_download' => false])->assertForbidden();
        $this->actingAs($host)->patchJson("/live/{$l->id}/rediffusion", ['allow_download' => false])->assertOk()->assertJson(['allow_download' => false]);
        $this->assertFalse($l->fresh()->allow_download);
        $this->actingAs($host)->patchJson("/live/{$l->id}/rediffusion", ['allow_download' => true])->assertOk();

        $this->actingAs($autre)->deleteJson("/live/{$l->id}/rediffusion")->assertForbidden();
        $path = $l->recording_path;
        $this->actingAs($mod)->deleteJson("/live/{$l->id}/rediffusion")->assertOk();
        $l->refresh();
        $this->assertSame('deleted', $l->replay_status); $this->assertNull($l->recording_path);
        Storage::disk(media_disk())->assertMissing($path);
        $this->actingAs($host)->get("/live/{$l->id}/rediffusion")->assertNotFound();
        $this->actingAs($host)->get("/live/{$l->id}")->assertOk();      // le live et ses statistiques restent
    }

    // ── Entretien ───────────────────────────────────────────────

    public function test_l_entretien_clot_un_live_abandonne_relance_l_assemblage_et_purge_les_anciennes_rediffusions(): void
    {
        Queue::fake();
        $host = User::factory()->create();
        $abandonne = $this->live($host, ['rec_key' => 'abc', 'replay_status' => 'recording', 'rec_last_at' => now()->subMinutes(30)]);
        $actif = $this->live($host, ['rec_key' => 'def', 'replay_status' => 'recording', 'rec_last_at' => now()->subMinute()]);
        $bloque = $this->live($host, ['status' => 'ended', 'ended_at' => now()->subMinutes(20), 'rec_key' => 'ghi', 'replay_status' => 'recording']);
        \Illuminate\Support\Facades\DB::table('lives')->where('id', $bloque->id)->update(['updated_at' => now()->subMinutes(20)]);
        $ancien = $this->pret($host, ['ended_at' => now()->subDays(40)]);
        $ancien->forceFill(['ended_at' => now()->subDays(40)])->save();
        $recent = $this->pret($host);
        // 7 jours pour tous ; un assemblage en échec aussi ancien libère ses morceaux
        $huit = $this->pret($host, ['ended_at' => now()->subDays(8)]);
        $echec = $this->live($host, ['status' => 'ended', 'ended_at' => now()->subDays(8), 'rec_key' => 'vieux', 'replay_status' => 'failed']);
        Storage::disk(media_disk())->put('live-rec/vieux/00-000000.part', 'x');

        Artisan::call('lives:replays-entretien');

        $this->assertSame('ended', $abandonne->fresh()->status);
        $this->assertSame('live', $actif->fresh()->status);
        Queue::assertPushed(AssembleLiveReplayJob::class, fn ($j) => $j->liveId === $abandonne->id);
        Queue::assertPushed(AssembleLiveReplayJob::class, fn ($j) => $j->liveId === $bloque->id);
        $this->assertSame('expired', $ancien->fresh()->replay_status);
        Storage::disk(media_disk())->assertMissing('lives/replays/2027/01/x.mp4');
        $this->assertSame('ready', $recent->fresh()->replay_status);
        $this->assertSame('expired', $huit->fresh()->replay_status);
        $this->assertSame('expired', $echec->fresh()->replay_status);
        Storage::disk(media_disk())->assertMissing('live-rec/vieux/00-000000.part');
    }

    public function test_la_page_de_l_hote_propose_l_enregistrement_et_le_bilan_annonce_la_rediffusion(): void
    {
        $host = User::factory()->create();
        $l = $this->live($host);
        $this->actingAs($host)->get("/live/{$l->id}")->assertOk()->assertSee('lv-rec-chip', false)->assertSee('record: true', false);
        $sans = $this->live($host, ['record' => false]);
        $this->actingAs($host)->get("/live/{$sans->id}")->assertOk()->assertSee('record: false', false);
    }
}
