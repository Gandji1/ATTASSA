<?php

namespace Tests\Feature;

use App\Models\Reel;
use App\Models\ReelDraft;
use App\Models\Sound;
use App\Models\User;
use App\Models\UserBlock;
use App\Services\ReelComposer;
use App\Services\VideoProcessor;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/** Duo, collage (stitch), « utiliser ce son » et effets de montage sur les reels — avec un vrai ffmpeg. */
class ReelsDuoCollageSonTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        config(['filesystems.media' => 's3']);
        Storage::fake('s3', ['url' => 'https://media.attasabook.test']);
        Storage::fake('originals');
        config(['media.video.originals_persistent' => true, 'media.video.originals_min_free' => 0]);
        VideoProcessor::forgetAvailability();
        if (! app(VideoProcessor::class)->available()) $this->markTestSkipped('ffmpeg absent.');
    }

    private function membre(): User { $u = User::factory()->create(); $u->assignRole('user'); return $u; }

    /** Vidéo MP4 (image + son) de test, dans un fichier temporaire. */
    private function clip(int $secondes = 4, string $taille = '320x568', bool $son = true, string $ext = 'mp4'): UploadedFile
    {
        $f = tempnam(sys_get_temp_dir(), 'clip').'.'.$ext;
        $cmd = [config('media.video.ffmpeg'), '-y', '-v', 'error', '-f', 'lavfi', '-i', "testsrc=duration={$secondes}:size={$taille}:rate=15"];
        if ($son) array_push($cmd, '-f', 'lavfi', '-i', "sine=frequency=440:duration={$secondes}");
        array_push($cmd, ...($ext === 'webm' ? ['-c:v', 'libvpx', '-b:v', '300k'] : ['-c:v', 'libx264', '-pix_fmt', 'yuv420p']));
        if ($son) { array_push($cmd, ...($ext === 'webm' ? ['-c:a', 'libopus'] : ['-c:a', 'aac'])); $cmd[] = '-shortest'; }
        $cmd[] = $f;
        $p = new Process($cmd); $p->run();
        $this->assertTrue($p->isSuccessful(), $p->getErrorOutput());
        return new UploadedFile($f, 'clip.'.$ext, $ext === 'webm' ? 'video/webm' : 'video/mp4', null, true);
    }

    private function publier(User $u, array $extra = [], ?UploadedFile $video = null): Reel
    {
        $r = $this->actingAs($u)->post('/reels', array_merge(['video' => $video ?? $this->clip(4), 'content' => 'Mon reel', 'duration' => 4, 'privacy' => 'public'], $extra), ['Accept' => 'application/json']);
        $r->assertCreated();
        return Reel::findOrFail($r->json('reel_id'));
    }

    /** Reel d'un auteur, avec son « son original » déjà extrait (la tâche tourne en synchrone dans les tests). */
    private function reelAvecSon(User $u, array $extra = []): Reel
    {
        return $this->publier($u, $extra)->fresh();
    }

    private function probe(string $path): array
    {
        $tmp = tempnam(sys_get_temp_dir(), 'pr');
        file_put_contents($tmp, Storage::disk(Storage::disk('originals')->exists($path) ? 'originals' : 's3')->get($path));
        $i = app(VideoProcessor::class)->probe($tmp); @unlink($tmp);
        return $i;
    }

    private function monter(User $u, array $data, ?UploadedFile $video = null)
    {
        return $this->actingAs($u)->post('/reels', array_merge(['video' => $video ?? $this->clip(3), 'content' => 'Mon montage', 'privacy' => 'public'], $data), ['Accept' => 'application/json']);
    }

    // ── Le son original d'un reel ───────────────────────────────

    public function test_un_reel_publie_donne_son_son_original(): void
    {
        $auteur = $this->membre();
        $reel = $this->reelAvecSon($auteur, ['audio_name' => 'Ma chanson', 'audio_artist' => 'Moi']);
        $this->assertNotNull($reel->sound_id, 'Le son original doit être extrait de la vidéo.');
        $son = Sound::findOrFail($reel->sound_id);
        $this->assertSame($reel->id, $son->source_reel_id);
        $this->assertSame('Ma chanson', $son->title);
        $this->assertSame('Moi', $son->artist);
        Storage::disk('s3')->assertExists($son->audio_path);
        $this->assertGreaterThanOrEqual(3, $son->duration);

        // une vidéo muette n'a pas de son à partager
        $muet = $this->publier($auteur, [], $this->clip(3, '320x568', false))->fresh();
        $this->assertNull($muet->sound_id);
    }

    // ── Duo ─────────────────────────────────────────────────────

    public function test_duo_assemble_les_deux_videos_et_credite_l_auteur(): void
    {
        $auteur = $this->membre(); $duoiste = $this->membre();
        $orig = $this->reelAvecSon($auteur);

        $this->actingAs($duoiste)->get('/reels/create?mode=duet&of='.$orig->id)->assertOk()->assertSee('Duo')->assertSee('reelStudio', false);
        foreach (['side', 'stack', 'pip'] as $layout) {
            $r = $this->monter($duoiste, ['mode' => 'duet', 'original_reel_id' => $orig->id, 'layout' => $layout, 'duration' => 3])->assertStatus(202);
            $draft = ReelDraft::findOrFail($r->json('draft_id'));
            $this->assertSame('done', $draft->status, (string) $draft->error);
            $reel = $draft->reel;
            $this->assertSame('duet', $reel->remix_type);
            $this->assertSame($orig->id, $reel->original_reel_id);
            $this->assertSame($duoiste->id, $reel->user_id);
            $this->assertSame('reel', $reel->post->type);
            $info = $this->probe($reel->fresh()->video_path);
            $this->assertSame(ReelComposer::W, $info['width']); $this->assertSame(ReelComposer::H, $info['height']);
            $this->assertNotNull($info['audio_codec']);
            $this->assertEqualsWithDelta(3, $info['duration_f'], 1.2);
            Storage::disk('s3')->assertMissing($draft->clip_path);       // la vidéo brute envoyée est effacée après le montage
        }
        $this->assertSame(3, $auteur->notifications()->where('data->type', 'reel_remixed')->count());
        $this->assertStringContainsString('duo', $auteur->notifications()->latest()->first()->data['message']);
        $this->assertSame(3, $duoiste->notifications()->where('data->type', 'reel_ready')->count());

        // compteurs et affichage chez l'auteur d'origine
        $this->actingAs($auteur)->get('/reels/'.$orig->id)->assertOk()->assertSee('3 duos')->assertSee('3 vidéos créées', false);
        $this->actingAs($auteur)->get('/reels')->assertOk()->assertSee('Créer avec ce reel');
        $this->assertSame('Duo', Reel::TYPES['duet']);
    }

    public function test_duo_suit_la_decoupe_et_la_vitesse_du_membre(): void
    {
        $auteur = $this->membre(); $duoiste = $this->membre();
        $orig = $this->reelAvecSon($auteur);
        $r = $this->monter($duoiste, ['mode' => 'duet', 'original_reel_id' => $orig->id, 'trim_start' => 1, 'trim_end' => 3, 'speed' => 2], $this->clip(4))->assertStatus(202);
        $reel = ReelDraft::findOrFail($r->json('draft_id'))->reel;
        $this->assertEqualsWithDelta(1.0, $this->probe($reel->fresh()->video_path)['duration_f'], 0.6);     // 2 s gardées à la vitesse 2
    }

    // ── Collage ─────────────────────────────────────────────────

    public function test_collage_met_l_extrait_de_l_original_avant_la_video_du_membre(): void
    {
        $auteur = $this->membre(); $membre = $this->membre();
        $orig = $this->reelAvecSon($auteur);
        $this->actingAs($membre)->get('/reels/create?mode=stitch&of='.$orig->id)->assertOk()->assertSee('Collage');

        $r = $this->monter($membre, ['mode' => 'stitch', 'original_reel_id' => $orig->id, 'stitch_start' => 1, 'stitch_end' => 3.5], $this->clip(3))->assertStatus(202);
        $draft = ReelDraft::findOrFail($r->json('draft_id'));
        $this->assertSame('done', $draft->status, (string) $draft->error);
        $reel = $draft->reel;
        $this->assertSame('stitch', $reel->remix_type);
        $info = $this->probe($reel->fresh()->video_path);
        $this->assertEqualsWithDelta(5.5, $info['duration_f'], 1.0);          // 2,5 s de l'original + 3 s du membre
        $this->assertSame(ReelComposer::H, $info['height']);
        $this->actingAs($auteur)->get('/reels/'.$orig->id)->assertSee('1 collage');
        $this->actingAs($membre)->get('/reels/'.$reel->id)->assertSee('Collage avec');
    }

    public function test_collage_exige_un_extrait_de_un_a_cinq_secondes(): void
    {
        $auteur = $this->membre(); $membre = $this->membre();
        $orig = $this->reelAvecSon($auteur);
        $base = ['mode' => 'stitch', 'original_reel_id' => $orig->id];
        $this->monter($membre, $base)->assertStatus(422);                                                                  // pas d'extrait
        $this->monter($membre, $base + ['stitch_start' => 0, 'stitch_end' => 8])->assertStatus(422);                       // plus de 5 s
        $this->monter($membre, $base + ['stitch_start' => 1, 'stitch_end' => 1.2])->assertStatus(422);                     // moins d'une demi-seconde
        $this->assertSame(0, ReelDraft::count());
    }

    // ── Utiliser ce son ─────────────────────────────────────────

    public function test_utiliser_ce_son_mixe_la_piste_et_compte_l_utilisation(): void
    {
        $auteur = $this->membre(); $membre = $this->membre(); $tiers = $this->membre();
        $orig = $this->reelAvecSon($auteur);
        $son = $orig->sound;
        $avant = Sound::count();

        $this->actingAs($membre)->get('/reels/create?mode=sound&sound='.$son->id)->assertOk()->assertSee('Utiliser ce son');
        $r = $this->monter($membre, ['mode' => 'sound', 'sound_id' => $son->id, 'sound_start' => 1, 'vol_own' => 0], $this->clip(3, '320x568', false))->assertStatus(202);
        $draft = ReelDraft::findOrFail($r->json('draft_id'));
        $this->assertSame('done', $draft->status, (string) $draft->error);
        $reel = $draft->reel->fresh();
        $this->assertSame('sound', $reel->remix_type);
        $this->assertSame($son->id, $reel->sound_id);
        $this->assertSame($orig->id, $reel->original_reel_id);
        $this->assertNotNull($this->probe($reel->video_path)['audio_codec'], 'La vidéo muette doit recevoir la piste du son.');
        $this->assertSame($avant, Sound::count(), 'Utiliser un son ne crée pas un nouveau son.');
        $this->assertStringContainsString('son', $auteur->notifications()->latest()->first()->data['message']);

        // page du son : compteur, vidéos, bouton
        $this->actingAs($tiers)->get('/sounds/'.$son->id)->assertOk()->assertSee('1 vidéo avec ce son')->assertSee('Utiliser ce son')->assertSee('Original');
        $this->actingAs($tiers)->get('/reels/'.$orig->id)->assertSee('1 vidéo avec ce son');
    }

    public function test_son_refuse_si_l_auteur_l_interdit_ou_si_le_reel_est_prive(): void
    {
        $auteur = $this->membre(); $membre = $this->membre();
        $ferme = $this->reelAvecSon($auteur, ['allow_sound' => 0]);
        $this->actingAs($membre)->get('/reels/create?mode=sound&sound='.$ferme->sound_id)->assertRedirect()->assertSessionHas('error');
        $this->monter($membre, ['mode' => 'sound', 'sound_id' => $ferme->sound_id])->assertStatus(422);
        $this->actingAs($membre)->get('/sounds/'.$ferme->sound_id)->assertOk()->assertSee('n&#039;autorise pas', false);

        $prive = $this->reelAvecSon($auteur, ['privacy' => 'friends']);
        $this->actingAs($membre)->get('/reels/create?mode=sound&sound='.$prive->sound_id)->assertRedirect()->assertSessionHas('error');
        $this->monter($membre, ['mode' => 'sound', 'sound_id' => $prive->sound_id])->assertStatus(422);
    }

    // ── Effets sur un reel ordinaire ────────────────────────────

    public function test_un_reel_ordinaire_avec_effets_passe_par_le_montage(): void
    {
        $membre = $this->membre();
        $r = $this->monter($membre, ['mode' => 'normal', 'filter' => 'sepia', 'speed' => 0.5, 'mirror' => 1, 'vol_own' => 50, 'audio_name' => 'Ralenti'], $this->clip(2, '320x568', true, 'webm'))->assertStatus(202);
        $draft = ReelDraft::findOrFail($r->json('draft_id'));
        $this->assertSame('done', $draft->status, (string) $draft->error);
        $reel = $draft->reel->fresh();
        $this->assertNull($reel->remix_type);
        $this->assertSame('Ralenti', $reel->audio_name);
        $this->assertEqualsWithDelta(4.0, $this->probe($reel->video_path)['duration_f'], 0.8);      // 2 s à la moitié de la vitesse
        $this->actingAs($membre)->get('/reels/'.$reel->id)->assertOk();
    }

    public function test_un_reel_sans_effet_est_publie_tout_de_suite(): void
    {
        $r = $this->actingAs($this->membre())->post('/reels', ['video' => $this->clip(2), 'duration' => 2, 'filter' => 'none', 'speed' => 1, 'vol_own' => 100], ['Accept' => 'application/json']);
        $r->assertCreated();
        $this->assertSame(0, ReelDraft::count());
    }

    // ── Droits ──────────────────────────────────────────────────

    public function test_chaque_forme_de_remix_a_son_reglage_et_le_reglage_general_les_coupe_toutes(): void
    {
        $auteur = $this->membre(); $membre = $this->membre();
        $orig = $this->reelAvecSon($auteur);
        $this->actingAs($auteur)->putJson('/reels/'.$orig->id, ['allow_duet' => false])->assertOk()->assertJson(['allow_duet' => false, 'allow_stitch' => true]);
        $this->actingAs($membre)->get('/reels/create?mode=duet&of='.$orig->id)->assertRedirect()->assertSessionHas('error');
        $this->monter($membre, ['mode' => 'duet', 'original_reel_id' => $orig->id])->assertStatus(422);
        $this->actingAs($membre)->get('/reels/create?mode=stitch&of='.$orig->id)->assertOk();

        $this->actingAs($auteur)->putJson('/reels/'.$orig->id, ['allow_remix' => false])->assertOk();
        $this->actingAs($membre)->get('/reels/create?mode=stitch&of='.$orig->id)->assertRedirect()->assertSessionHas('error');
        $this->actingAs($membre)->get('/reels/create?mode=sound&sound='.$orig->sound_id)->assertRedirect()->assertSessionHas('error');
        $this->actingAs($membre)->get('/reels')->assertOk()->assertDontSee('mode=duet&amp;of='.$orig->id, false);

        $this->actingAs($membre)->putJson('/reels/'.$orig->id, ['allow_duet' => true])->assertForbidden();   // seul l'auteur règle
        $this->actingAs($auteur)->putJson('/reels/'.$orig->id, [])->assertStatus(422);
    }

    public function test_pas_de_duo_sur_un_reel_prive_ou_d_un_membre_qui_vous_a_bloque(): void
    {
        $auteur = $this->membre(); $membre = $this->membre(); $bloque = $this->membre();
        $prive = $this->reelAvecSon($auteur, ['privacy' => 'friends']);
        $this->actingAs($membre)->get('/reels/create?mode=duet&of='.$prive->id)->assertRedirect()->assertSessionHas('error');
        $this->monter($membre, ['mode' => 'duet', 'original_reel_id' => $prive->id])->assertStatus(422);

        $pub = $this->reelAvecSon($auteur);
        UserBlock::create(['blocker_id' => $auteur->id, 'blocked_id' => $bloque->id]);
        $this->actingAs($bloque)->get('/reels/create?mode=duet&of='.$pub->id)->assertRedirect()->assertSessionHas('error');
        $this->monter($bloque, ['mode' => 'duet', 'original_reel_id' => $pub->id])->assertStatus(422);
        $this->actingAs($bloque)->get('/sounds/'.$pub->sound_id)->assertOk()->assertDontSee('Mon reel');
    }

    public function test_duo_et_collage_exigent_l_original(): void
    {
        $this->monter($this->membre(), ['mode' => 'duet'])->assertStatus(422);
        $this->monter($this->membre(), ['mode' => 'stitch', 'stitch_start' => 0, 'stitch_end' => 3])->assertStatus(422);
    }

    // ── Échec du montage ────────────────────────────────────────

    public function test_montage_impossible_n_en_publie_rien_et_previent_le_membre(): void
    {
        $auteur = $this->membre(); $membre = $this->membre();
        $orig = $this->reelAvecSon($auteur);
        $faux = UploadedFile::fake()->createWithContent('abime.mp4', 'ceci-n-est-pas-une-video');
        $r = $this->monter($membre, ['mode' => 'duet', 'original_reel_id' => $orig->id], $faux)->assertStatus(202);
        $draft = ReelDraft::findOrFail($r->json('draft_id'));
        $this->assertSame('failed', $draft->status);
        $this->assertNotEmpty($draft->error);
        $this->assertNull($draft->reel_id);
        $this->assertSame(0, Reel::where('user_id', $membre->id)->count());
        Storage::disk('s3')->assertMissing($draft->clip_path);
        $this->assertSame(1, $membre->notifications()->where('data->type', 'reel_failed')->count());
        $this->assertSame(0, $auteur->notifications()->where('data->type', 'reel_remixed')->count());

        // suivi par le navigateur : seul le propriétaire voit son montage
        $this->actingAs($membre)->getJson('/reels/drafts/'.$draft->id.'/status')->assertOk()->assertJson(['status' => 'failed']);
        $this->actingAs($membre)->get('/reels/drafts/'.$draft->id)->assertOk()->assertSee('Le montage a échoué');
        $this->actingAs($auteur)->getJson('/reels/drafts/'.$draft->id.'/status')->assertNotFound();
        $this->actingAs($membre)->get('/reels?tab=mine')->assertOk()->assertSee('a échoué');
    }

    public function test_statut_d_un_montage_reussi_donne_l_adresse_du_reel(): void
    {
        $membre = $this->membre();
        $r = $this->monter($membre, ['filter' => 'noir'])->assertStatus(202);
        $d = ReelDraft::findOrFail($r->json('draft_id'));
        $this->actingAs($membre)->getJson($r->json('status_url'))->assertOk()->assertJson(['status' => 'done', 'url' => route('reels.show', $d->reel_id)]);
    }

    // ── Suppression ─────────────────────────────────────────────

    public function test_supprimer_un_reel_nettoie_son_son_sauf_s_il_est_utilise(): void
    {
        $auteur = $this->membre(); $membre = $this->membre();
        $seul = $this->reelAvecSon($auteur);
        $chemin = $seul->sound->audio_path;
        $this->actingAs($auteur)->deleteJson('/reels/'.$seul->id)->assertOk();
        $this->assertNull(Sound::find($seul->sound_id));
        Storage::disk('s3')->assertMissing($chemin);

        $utilise = $this->reelAvecSon($auteur);
        $son = $utilise->sound;
        $this->monter($membre, ['mode' => 'sound', 'sound_id' => $son->id])->assertStatus(202);
        $this->actingAs($auteur)->deleteJson('/reels/'.$utilise->id)->assertOk();
        $this->assertNotNull(Sound::find($son->id), 'Un son encore utilisé reste disponible.');
        $this->assertNull(Sound::find($son->id)->source_reel_id);
        Storage::disk('s3')->assertExists($son->audio_path);
        $this->actingAs($membre)->get('/sounds/'.$son->id)->assertOk()->assertSee('1 vidéo avec ce son');
    }

    public function test_les_nouvelles_pages_sont_reservees_aux_membres(): void
    {
        $this->get('/sounds/1')->assertRedirect('/login');
        $this->get('/reels/drafts/1')->assertRedirect('/login');
        $this->get('/reels/create?mode=duet&of=1')->assertRedirect('/login');
    }

    public function test_reglages_par_defaut_du_membre_precochent_le_studio(): void
    {
        $u = $this->membre();
        $this->actingAs($u)->get('/reels/create')->assertOk()->assertSee('name="allow_duet" checked', false);
        $this->actingAs($u)->putJson('/settings/privacy', ['reel_allow_duet' => false, 'reel_allow_sound' => false])->assertOk();
        $u->refresh();
        $this->assertFalse($u->reel_allow_duet); $this->assertTrue($u->reel_allow_stitch); $this->assertFalse($u->reel_allow_sound);
        $html = $this->actingAs($u)->get('/reels/create')->assertOk()->getContent();
        $this->assertStringNotContainsString('name="allow_duet" checked', $html);
        $this->assertStringContainsString('name="allow_stitch" checked', $html);
        $this->actingAs($u)->get('/settings')->assertOk()->assertSee('autoriser les duos');
    }

    // ── Texte et autocollants ───────────────────────────────────

    /** PNG plein cadre d'une couleur unie (le « texte » du test). */
    public function test_plusieurs_videos_et_photos_s_enchainent_sous_le_meme_son(): void
    {
        $auteur = $this->membre(); $membre = $this->membre();
        $son = $this->reelAvecSon($auteur)->sound;
        // Une vidéo paysage gardée de 0,5 s à 2,5 s, une photo 1,5 s, puis une vidéo sans son : 2 + 1,5 + 1 = 4,5 s, dans cet ordre
        $suite = ['clips' => [$this->clip(3, '568x320'), $this->png(255, 0, 255), $this->clip(1, '320x568', false)],
            'clip_start' => [0.5, 0, 0], 'clip_end' => [2.5, 1.5, 1], 'orientation' => 'portrait'];
        $r = $this->actingAs($membre)->post('/reels', $suite + ['mode' => 'sound', 'sound_id' => $son->id, 'content' => 'Ma suite', 'privacy' => 'public'], ['Accept' => 'application/json'])->assertStatus(202);
        $draft = ReelDraft::findOrFail($r->json('draft_id'));
        $this->assertSame('done', $draft->status, (string) $draft->error);
        $info = $this->probe($draft->reel->video_path);
        $this->assertEqualsWithDelta(4.5, $info['duration_f'], 0.25);
        $this->assertNotNull($info['audio_codec']);
        $this->assertGreaterThan($info['width'], $info['height']);
        $this->assertTrue($this->estMagenta($this->couleur($draft->reel->video_path, 2.6)), 'La photo passe entre les deux vidéos.');
        foreach ($draft->params['sequence'] as $c) Storage::disk('s3')->assertMissing($c['path']);

        // Des photos seules, sans musique : pas de piste son, donc pas de « son original » muet
        $r = $this->actingAs($membre)->post('/reels', ['clips' => [$this->png(), $this->png(0, 255, 0)], 'clip_start' => [0, 0], 'clip_end' => [1, 1], 'privacy' => 'public'], ['Accept' => 'application/json'])->assertStatus(202);
        $reel = ReelDraft::findOrFail($r->json('draft_id'))->reel->fresh();
        $this->assertNull($this->probe($reel->video_path)['audio_codec']);
        $this->assertNull($reel->sound_id);

        // Plus de trois minutes, ou trop de morceaux : refusé
        $r = $this->actingAs($membre)->post('/reels', ['clips' => array_fill(0, 13, $this->png()), 'clip_start' => array_fill(0, 13, 0), 'clip_end' => array_fill(0, 13, 15)], ['Accept' => 'application/json'])->assertStatus(202);
        $this->assertStringContainsString('3 minutes', ReelDraft::findOrFail($r->json('draft_id'))->error);
        $this->actingAs($membre)->post('/reels', ['clips' => array_fill(0, ReelComposer::MAX_CLIPS + 1, $this->png())], ['Accept' => 'application/json'])->assertStatus(422);
    }

    private function png(int $r = 255, int $g = 0, int $b = 255, int $w = 100, int $h = 178): UploadedFile
    {
        $im = imagecreatetruecolor($w, $h); imagealphablending($im, false); imagesavealpha($im, true);
        imagefill($im, 0, 0, imagecolorallocatealpha($im, $r, $g, $b, 0));
        $f = tempnam(sys_get_temp_dir(), 'ov').'.png'; imagepng($im, $f);
        return new UploadedFile($f, 'texte.png', 'image/png', null, true);
    }

    /** Couleur moyenne (R, G, B) de l'image de la vidéo à l'instant $t. */
    private function couleur(string $path, float $t): array
    {
        $tmp = tempnam(sys_get_temp_dir(), 'px');
        file_put_contents($tmp, Storage::disk('s3')->get($path));
        $p = new Process([config('media.video.ffmpeg'), '-v', 'error', '-ss', (string) $t, '-i', $tmp, '-frames:v', '1', '-vf', 'scale=1:1', '-f', 'rawvideo', '-pix_fmt', 'rgb24', '-']);
        $p->run(); @unlink($tmp);
        return array_values(unpack('C3', $p->getOutput()));
    }

    private function estMagenta(array $c): bool { return $c[0] > 200 && $c[1] < 60 && $c[2] > 200; }

    public function test_un_texte_apparait_seulement_pendant_sa_plage(): void
    {
        $membre = $this->membre();
        $r = $this->monter($membre, ['duration' => 4, 'ov_img' => [$this->png()], 'ov_start' => [50], 'ov_end' => [100]], $this->clip(4))->assertStatus(202);
        $draft = ReelDraft::findOrFail($r->json('draft_id'));
        $this->assertSame('done', $draft->status, (string) $draft->error);
        $path = $draft->reel->fresh()->video_path;
        $this->assertFalse($this->estMagenta($this->couleur($path, 1.0)), 'Avant sa plage, le texte est invisible.');
        $this->assertTrue($this->estMagenta($this->couleur($path, 3.0)), 'Pendant sa plage, le texte couvre l\'image.');
        $this->assertNotNull($this->probe($path)['audio_codec'], 'Le son de la vidéo est conservé.');
        $this->assertEqualsWithDelta(4.0, $this->probe($path)['duration_f'], 0.8);
        $this->assertSame([], Storage::disk('s3')->allFiles('reel-drafts'), 'Les images de texte et la vidéo brute sont effacées après le montage.');
    }

    public function test_dans_un_collage_les_textes_suivent_la_partie_du_membre(): void
    {
        $auteur = $this->membre(); $membre = $this->membre();
        $orig = $this->reelAvecSon($auteur);
        $r = $this->monter($membre, ['mode' => 'stitch', 'original_reel_id' => $orig->id, 'stitch_start' => 0, 'stitch_end' => 2,
            'ov_img' => [$this->png()], 'ov_start' => [0], 'ov_end' => [100]], $this->clip(3))->assertStatus(202);
        $draft = ReelDraft::findOrFail($r->json('draft_id'));
        $this->assertSame('done', $draft->status, (string) $draft->error);
        $path = $draft->reel->fresh()->video_path;
        $this->assertFalse($this->estMagenta($this->couleur($path, 1.0)), 'Pendant l\'extrait de l\'original, pas de texte.');
        $this->assertTrue($this->estMagenta($this->couleur($path, 3.5)), 'Sur la partie du membre, le texte est là.');
    }

    public function test_texte_sur_un_duo_garde_la_toile_du_duo(): void
    {
        $auteur = $this->membre(); $membre = $this->membre();
        $orig = $this->reelAvecSon($auteur);
        $r = $this->monter($membre, ['mode' => 'duet', 'original_reel_id' => $orig->id, 'layout' => 'stack',
            'ov_img' => [$this->png(255, 0, 255, 404, 720), $this->png(0, 255, 0, 50, 50)], 'ov_start' => [0, 0], 'ov_end' => [100, 10]], $this->clip(3))->assertStatus(202);
        $draft = ReelDraft::findOrFail($r->json('draft_id'));
        $this->assertSame('done', $draft->status, (string) $draft->error);
        $info = $this->probe($draft->reel->fresh()->video_path);
        $this->assertSame([ReelComposer::W, ReelComposer::H], [$info['width'], $info['height']]);
    }

    public function test_les_images_de_texte_sont_controlees(): void
    {
        $membre = $this->membre();
        $faux = UploadedFile::fake()->create('texte.exe', 10, 'application/octet-stream');
        $this->monter($membre, ['duration' => 3, 'ov_img' => [$faux], 'ov_start' => [0], 'ov_end' => [100]])->assertStatus(422);
        $trop = array_map(fn () => $this->png(), range(1, ReelComposer::MAX_OVERLAYS + 1));
        $this->monter($membre, ['duration' => 3, 'ov_img' => $trop, 'ov_start' => array_fill(0, count($trop), 0), 'ov_end' => array_fill(0, count($trop), 100)])->assertStatus(422);
        $this->monter($membre, ['duration' => 3, 'ov_img' => [$this->png()], 'ov_start' => [-5], 'ov_end' => [100]])->assertStatus(422);
        $this->assertSame(0, ReelDraft::count());
    }

    public function test_le_studio_propose_texte_et_autocollants(): void
    {
        $this->actingAs($this->membre())->get('/reels/create')->assertOk()->assertSee('Autocollants')->assertSee('Texte');
    }

    // ── Découvrir les sons ──────────────────────────────────────

    public function test_decouvrir_les_sons_liste_recherche_et_classe(): void
    {
        $a = $this->membre(); $b = $this->membre(); $c = $this->membre();
        $r1 = $this->reelAvecSon($a, ['audio_name' => 'Soleil de Cotonou', 'audio_artist' => 'DJ Atta']);
        $r2 = $this->reelAvecSon($b, ['audio_name' => 'Nuit de Dakar']);
        $ferme = $this->reelAvecSon($a, ['audio_name' => 'Son secret', 'allow_sound' => 0]);
        $prive = $this->reelAvecSon($a, ['audio_name' => 'Son prive', 'privacy' => 'only_me']);
        // deux vidéos utilisent le son de Dakar : il passe devant dans « Tendance »
        foreach ([$a, $c] as $u) {
            $this->monter($u, ['mode' => 'sound', 'sound_id' => $r2->sound_id, 'vol_own' => 100, 'filter' => 'noir'], $this->clip(3))->assertStatus(202);
        }

        $html = $this->actingAs($c)->get('/sounds')->assertOk()->assertSee('Découvrir les sons')->assertSee('Soleil de Cotonou')->assertSee('Nuit de Dakar')->getContent();
        $this->assertStringNotContainsString('Son secret', $html, 'Un son interdit par son auteur n\'est pas proposé.');
        $this->assertStringNotContainsString('Son prive', $html, 'Le son d\'un reel privé n\'est pas proposé.');
        $this->assertLessThan(strpos($html, 'Soleil de Cotonou'), strpos($html, 'Nuit de Dakar'), 'Le son le plus utilisé passe en premier.');
        $this->assertStringContainsString('2 vidéos', $html);

        $this->actingAs($c)->get('/sounds?q=cotonou')->assertOk()->assertSee('Soleil de Cotonou')->assertDontSee('Nuit de Dakar');
        $this->actingAs($c)->get('/sounds?q=dj+atta')->assertOk()->assertSee('Soleil de Cotonou');
        $this->actingAs($c)->get('/sounds?q=zzzz')->assertOk()->assertSee('Aucun son ne correspond');
        $this->actingAs($c)->get('/sounds?tab=new')->assertOk()->assertSee('Nuit de Dakar');
    }

    public function test_decouvrir_les_sons_demande_une_connexion(): void
    {
        $this->get('/sounds')->assertRedirect('/login');
        $this->postJson('/sounds/1/favorite')->assertUnauthorized();
    }

    public function test_sons_favoris(): void
    {
        $a = $this->membre(); $c = $this->membre();
        $r1 = $this->reelAvecSon($a, ['audio_name' => 'Mon favori']);
        $this->reelAvecSon($a, ['audio_name' => 'Pas favori']);

        $this->actingAs($c)->get('/sounds?tab=fav')->assertOk()->assertSee('pas encore de son favori');
        $this->actingAs($c)->postJson('/sounds/'.$r1->sound_id.'/favorite')->assertOk()->assertJson(['favorite' => true]);
        $this->actingAs($c)->get('/sounds?tab=fav')->assertOk()->assertSee('Mon favori')->assertDontSee('Pas favori');
        $this->actingAs($c)->get('/sounds/'.$r1->sound_id)->assertOk()->assertSee('Favori');
        $this->actingAs($c)->postJson('/sounds/'.$r1->sound_id.'/favorite')->assertOk()->assertJson(['favorite' => false]);
        $this->actingAs($c)->get('/sounds?tab=fav')->assertDontSee('Mon favori');

        // un son interdit ne peut pas être mis en favori ; un favori disparaît avec le son
        $ferme = $this->reelAvecSon($a, ['audio_name' => 'Ferme', 'allow_sound' => 0]);
        $this->actingAs($c)->postJson('/sounds/'.$ferme->sound_id.'/favorite')->assertNotFound();
        $this->actingAs($c)->postJson('/sounds/'.$r1->sound_id.'/favorite')->assertOk();
        $this->actingAs($a)->delete('/reels/'.$r1->id)->assertSuccessful();
        $this->assertSame(0, \DB::table('sound_favorites')->count());
    }

    // ── Réponse par vidéo à un commentaire ──────────────────────

    private function commenter(User $u, Reel $reel, string $texte = 'Super reel, merci !'): \App\Models\Comment
    {
        return \App\Models\Comment::create(['post_id' => $reel->post_id, 'user_id' => $u->id, 'content' => $texte]);
    }

    public function test_reponse_par_video_cree_un_reel_lie_au_commentaire_et_previent(): void
    {
        $auteur = $this->membre(); $fan = $this->membre(); $moi = $this->membre();
        $orig = $this->reelAvecSon($auteur);
        $com = $this->commenter($fan, $orig);

        // le studio affiche le commentaire cité
        $this->actingAs($moi)->get('/reels/create?mode=reply&comment='.$com->id)->assertOk()->assertSee('Répondre par une vidéo')->assertSee('Super reel, merci !');

        // le menu des commentaires est proposé (JSON) et la réponse publiée
        $json = $this->actingAs($moi)->getJson('/posts/'.$orig->post_id.'/comments')->assertOk()->json('data.0');
        $this->assertTrue($json['can_video_reply']);
        $this->assertNull($json['video_reply']);

        $r = $this->monter($moi, ['duration' => 3, 'reply_comment_id' => $com->id], $this->clip(3))->assertCreated();
        $reel = Reel::findOrFail($r->json('reel_id'));
        $this->assertSame('reply', $reel->remix_type);
        $this->assertSame($com->id, $reel->reply_comment_id);
        $this->assertSame($orig->id, $reel->original_reel_id);

        // auteur du commentaire : « votre commentaire » ; auteur du reel : « un commentaire sur votre publication »
        $this->assertStringContainsString('votre commentaire', $fan->notifications()->latest()->first()->data['message']);
        $this->assertStringContainsString('sur votre publication', $auteur->notifications()->latest()->first()->data['message']);
        $this->assertSame(0, $moi->notifications()->count());

        // le commentaire renvoie vers la réponse vidéo ; le reel cite le commentaire
        $json = $this->actingAs($fan)->getJson('/posts/'.$orig->post_id.'/comments')->json('data.0');
        $this->assertSame(['url' => route('reels.show', $reel->id), 'count' => 1], $json['video_reply']);
        $this->actingAs($auteur)->get('/reels/'.$reel->id)->assertOk()->assertSee('Réponse à')->assertSee('Super reel, merci !')->assertSee('Réponse à');
        $this->actingAs($auteur)->get('/reels/'.$orig->id)->assertOk()->assertSee('1 réponse vidéo');
    }

    public function test_reponse_par_video_avec_montage_et_bulle(): void
    {
        $auteur = $this->membre(); $fan = $this->membre(); $moi = $this->membre();
        $orig = $this->reelAvecSon($auteur); $com = $this->commenter($fan, $orig);
        $r = $this->monter($moi, ['reply_comment_id' => $com->id, 'filter' => 'sepia', 'ov_img' => [$this->png()], 'ov_start' => [0], 'ov_end' => [100]], $this->clip(3))->assertStatus(202);
        $draft = ReelDraft::findOrFail($r->json('draft_id'));
        $this->assertSame('done', $draft->status, (string) $draft->error);
        $reel = $draft->reel->fresh();
        $this->assertSame('reply', $reel->remix_type);
        $this->assertSame($com->id, $reel->reply_comment_id);
        $this->assertStringContainsString('votre commentaire', $fan->notifications()->latest()->first()->data['message']);
    }

    public function test_reponse_par_video_est_controlee(): void
    {
        $auteur = $this->membre(); $fan = $this->membre(); $moi = $this->membre(); $bloque = $this->membre();
        $orig = $this->reelAvecSon($auteur); $com = $this->commenter($fan, $orig);
        $prive = $this->reelAvecSon($auteur, ['privacy' => 'only_me']); $comPrive = $this->commenter($auteur, $prive);

        // reel privé : introuvable pour un tiers ; commentaire supprimé : refusé
        $this->monter($moi, ['duration' => 3, 'reply_comment_id' => $comPrive->id])->assertStatus(422);
        $this->actingAs($moi)->get('/reels/create?mode=reply&comment='.$comPrive->id)->assertStatus(422);
        // pas de combinaison avec un duo ou un son
        $this->monter($moi, ['mode' => 'duet', 'original_reel_id' => $orig->id, 'reply_comment_id' => $com->id])->assertStatus(422);
        // blocage : on ne répond pas à quelqu'un qui nous a bloqué
        UserBlock::create(['blocker_id' => $fan->id, 'blocked_id' => $moi->id]);
        $this->monter($moi, ['duration' => 3, 'reply_comment_id' => $com->id])->assertStatus(422);
        // commentaire supprimé
        $com2 = $this->commenter($bloque, $orig); $com2->delete();
        $this->monter($moi, ['duration' => 3, 'reply_comment_id' => $com2->id])->assertStatus(422);
        // commentaires fermés par l'auteur
        $ferme = $this->reelAvecSon($auteur); $comF = $this->commenter($fan, $ferme);
        $ferme->post->update(['comments_disabled' => true]);
        $this->monter($moi, ['duration' => 3, 'reply_comment_id' => $comF->id])->assertStatus(403);
        $this->assertSame(0, Reel::where('remix_type', 'reply')->count());
    }

    public function test_reponse_par_video_demande_une_connexion(): void
    {
        $this->get('/reels/create?mode=reply&comment=1')->assertRedirect('/login');
    }

    public function test_commentaire_supprime_la_reponse_garde_sa_citation(): void
    {
        $auteur = $this->membre(); $fan = $this->membre(); $moi = $this->membre();
        $orig = $this->reelAvecSon($auteur); $com = $this->commenter($fan, $orig);
        $reel = Reel::findOrFail($this->monter($moi, ['duration' => 3, 'reply_comment_id' => $com->id], $this->clip(3))->json('reel_id'));
        $this->assertSame('Super reel, merci !', $reel->reply_quote_text);
        $com->delete();
        // la bulle est de toute façon dans la vidéo : la citation reste affichée, sans lien vers le commentaire disparu
        $page = $this->actingAs($auteur)->get('/reels/'.$reel->id)->assertOk()->getContent();
        $this->assertStringContainsString('Super reel, merci !', $page);
        $this->assertStringContainsString($fan->full_name, $page);
        $this->assertSame('reply', $reel->fresh()->remix_type);
    }

    public function test_reponse_par_video_a_un_commentaire_d_une_publication_ordinaire(): void
    {
        $auteur = $this->membre(); $fan = $this->membre(); $moi = $this->membre();
        $post = \App\Models\Post::factory()->create(['user_id' => $auteur->id, 'privacy' => 'public']);
        $com = \App\Models\Comment::create(['post_id' => $post->id, 'user_id' => $fan->id, 'content' => 'Belle photo !']);

        $this->assertTrue($this->actingAs($moi)->getJson('/posts/'.$post->id.'/comments')->assertOk()->json('data.0.can_video_reply'));
        $this->actingAs($moi)->get('/reels/create?mode=reply&comment='.$com->id)->assertOk()->assertSee('Belle photo !')->assertSee('sur la publication de', false);
        $reel = Reel::findOrFail($this->monter($moi, ['duration' => 3, 'reply_comment_id' => $com->id], $this->clip(3))->assertCreated()->json('reel_id'));
        $this->assertSame('reply', $reel->remix_type);
        $this->assertNull($reel->original_reel_id);
        $this->assertSame($com->id, $reel->reply_comment_id);
        $this->assertStringContainsString('votre commentaire', $fan->notifications()->latest()->first()->data['message']);
        $this->assertStringContainsString('sur votre publication', $auteur->notifications()->latest()->first()->data['message']);

        $json = $this->actingAs($fan)->getJson('/posts/'.$post->id.'/comments')->json('data.0');
        $this->assertSame(1, $json['video_reply']['count']);
        $page = $this->actingAs($auteur)->get('/reels/'.$reel->id)->assertOk()->getContent();
        $this->assertStringContainsString('Belle photo !', $page);
        $this->assertStringContainsString(route('posts.show', $post), $page, 'La citation mène à la publication.');

        // publication privée : refusée à un tiers
        $secret = \App\Models\Post::factory()->create(['user_id' => $auteur->id, 'privacy' => 'only_me']);
        $comS = \App\Models\Comment::create(['post_id' => $secret->id, 'user_id' => $auteur->id, 'content' => 'Note perso']);
        $this->monter($moi, ['duration' => 3, 'reply_comment_id' => $comS->id])->assertStatus(422);
    }

    public function test_un_membre_peut_refuser_les_reponses_par_video_a_ses_commentaires(): void
    {
        $auteur = $this->membre(); $fan = $this->membre(); $moi = $this->membre();
        $orig = $this->reelAvecSon($auteur); $com = $this->commenter($fan, $orig);
        $this->actingAs($fan)->putJson('/settings/privacy', ['reel_allow_video_reply' => false])->assertOk();
        $this->assertFalse($fan->fresh()->reel_allow_video_reply);

        $this->assertFalse($this->actingAs($moi)->getJson('/posts/'.$orig->post_id.'/comments')->json('data.0.can_video_reply'));
        $this->monter($moi, ['duration' => 3, 'reply_comment_id' => $com->id])->assertStatus(403);
        $this->actingAs($moi)->get('/reels/create?mode=reply&comment='.$com->id)->assertStatus(403);
        // lui-même peut toujours répondre à son propre commentaire
        $this->assertTrue($this->actingAs($fan)->getJson('/posts/'.$orig->post_id.'/comments')->json('data.0.can_video_reply'));
        $this->monter($fan, ['duration' => 3, 'reply_comment_id' => $com->id], $this->clip(3))->assertCreated();
        // le réglage se rouvre
        $this->actingAs($fan)->putJson('/settings/privacy', ['reel_allow_video_reply' => true])->assertOk();
        $this->assertTrue($this->actingAs($moi)->getJson('/posts/'.$orig->post_id.'/comments')->json('data.0.can_video_reply'));
    }

    public function test_photo_du_commentateur_servie_par_notre_domaine_pour_la_bulle(): void
    {
        $auteur = $this->membre(); $fan = $this->membre(); $moi = $this->membre();
        $orig = $this->reelAvecSon($auteur); $com = $this->commenter($fan, $orig);
        // sans photo de profil : 404 (le studio dessine l'initiale)
        $this->actingAs($moi)->get('/comments/'.$com->id.'/reply-avatar')->assertNotFound();

        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==');
        Storage::disk('s3')->put('avatars/fan.png', $png);
        $fan->forceFill(['avatar' => 'avatars/fan.png'])->save();
        $r = $this->actingAs($moi)->get('/comments/'.$com->id.'/reply-avatar')->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->assertSame($png, $r->getContent());
        $page = $this->actingAs($moi)->get('/reels/create?mode=reply&comment='.$com->id)->assertOk()->getContent();
        $this->assertStringContainsString('reply-avatar', $page);
        $this->assertStringNotContainsString('http', substr($page, strpos($page, 'reply-avatar') - 40, 40), 'Adresse relative : même domaine, donc dessinable.');

        // mêmes contrôles que la réponse : reel privé, commentaire inexistant
        $prive = $this->reelAvecSon($auteur, ['privacy' => 'only_me']); $comP = $this->commenter($auteur, $prive);
        $this->actingAs($moi)->get('/comments/'.$comP->id.'/reply-avatar')->assertStatus(422);
        $this->actingAs($moi)->get('/comments/999999/reply-avatar')->assertNotFound();
        auth()->logout();
        $this->get('/comments/'.$com->id.'/reply-avatar')->assertRedirect('/login');
    }

    // ── Qualité HD / Full HD, animations et effets modernes ─────

    /** Couleur moyenne d'une zone (x, y, largeur, hauteur en fractions de l'image) de la vidéo à l'instant $t. */
    private function couleurZone(string $path, float $t, float $x, float $y, float $w, float $h): array
    {
        $tmp = tempnam(sys_get_temp_dir(), 'pz');
        file_put_contents($tmp, Storage::disk('s3')->get($path));
        $vf = "crop=iw*{$w}:ih*{$h}:iw*{$x}:ih*{$y},scale=1:1";
        $p = new Process([config('media.video.ffmpeg'), '-v', 'error', '-ss', (string) $t, '-i', $tmp, '-frames:v', '1', '-vf', $vf, '-f', 'rawvideo', '-pix_fmt', 'rgb24', '-']);
        $p->run(); @unlink($tmp);
        return array_values(unpack('C3', $p->getOutput()));
    }

    public function test_une_image_de_texte_est_posee_par_son_centre(): void
    {
        $membre = $this->membre();
        $r = $this->monter($membre, ['duration' => 3, 'ov_img' => [$this->png(255, 0, 255, 216, 216)], 'ov_start' => [0], 'ov_end' => [100],
            'ov_cx' => [25], 'ov_cy' => [50], 'ov_in' => ['none'], 'ov_out' => ['none'], 'ov_loop' => ['none']], $this->clip(3, '360x640'))->assertStatus(202);
        $draft = ReelDraft::findOrFail($r->json('draft_id'));
        $this->assertSame('done', $draft->status, (string) $draft->error);
        $path = $draft->reel->fresh()->video_path;
        // 216 px sur une toile de 1080 px de haut = 20 % de la hauteur, centré à 25 % de la largeur
        $this->assertTrue($this->estMagenta($this->couleurZone($path, 1.5, 0.2, 0.46, 0.1, 0.08)), 'L\'image est au centre demandé.');
        $this->assertFalse($this->estMagenta($this->couleurZone($path, 1.5, 0.7, 0.46, 0.1, 0.08)), 'Rien ailleurs.');
    }

    public function test_chaque_animation_d_entree_et_de_mouvement_donne_un_reel(): void
    {
        $membre = $this->membre();
        $essais = [['fade', 'none', 'fade'], ['slide_up', 'float', 'none'], ['slide_down', 'bounce', 'none'], ['slide_left', 'shake', 'none'],
                   ['slide_right', 'none', 'none'], ['pop', 'pulse', 'fade'], ['zoom', 'wiggle', 'none'], ['write', 'none', 'none']];
        foreach ($essais as [$in, $loop, $out]) {
            $r = $this->monter($membre, ['duration' => 3, 'ov_img' => [$this->png(255, 0, 255, 216, 216)], 'ov_start' => [0], 'ov_end' => [100],
                'ov_cx' => [50], 'ov_cy' => [50], 'ov_in' => [$in], 'ov_out' => [$out], 'ov_loop' => [$loop]], $this->clip(3, '360x640'))->assertStatus(202);
            $draft = ReelDraft::findOrFail($r->json('draft_id'));
            $this->assertSame('done', $draft->status, "$in/$loop/$out : ".$draft->error);
            $path = $draft->reel->fresh()->video_path;
            // Après l'entrée, le texte est entièrement visible au centre (sauf mouvement : on regarde une zone large)
            $c = $this->couleurZone($path, 2.4, 0.3, 0.38, 0.4, 0.24);
            $this->assertGreaterThan(100, $c[0], "$in/$loop/$out : le texte est visible après son entrée.");
        }
    }

    public function test_l_entree_en_fondu_part_de_l_invisible(): void
    {
        $membre = $this->membre();
        $r = $this->monter($membre, ['duration' => 3, 'ov_img' => [$this->png(255, 0, 255, 540, 540)], 'ov_start' => [0], 'ov_end' => [100],
            'ov_cx' => [50], 'ov_cy' => [50], 'ov_in' => ['fade'], 'ov_out' => ['none'], 'ov_loop' => ['none']], $this->clip(3, '360x640'))->assertStatus(202);
        $draft = ReelDraft::findOrFail($r->json('draft_id'));
        $this->assertSame('done', $draft->status, (string) $draft->error);
        $path = $draft->reel->fresh()->video_path;
        $this->assertFalse($this->estMagenta($this->couleurZone($path, 0.0, 0.4, 0.4, 0.2, 0.1)), 'Au tout début, le texte n\'est pas encore là.');
        $this->assertTrue($this->estMagenta($this->couleurZone($path, 2.0, 0.4, 0.4, 0.2, 0.1)), 'Ensuite il est pleinement visible.');
    }

    /** La qualité choisie au montage reste dans l'original conservé ; c'est une copie légère qui est diffusée. */
    private function original(Reel $reel): string
    {
        return \App\Models\PostMedia::where('post_id', $reel->post_id)->where('type', 'video')->value('path_origine') ?? $reel->video_path;
    }

    public function test_full_hd_garde_1080_et_hd_reduit_a_720(): void
    {
        $membre = $this->membre();
        $grand = fn () => $this->clip(2, '1080x1920');
        // Full HD sans effet : publié tel quel, 1080 px de haut
        $fhd = $this->monter($membre, ['duration' => 2, 'quality' => 'fhd'], $grand())->assertCreated();
        $reel = Reel::findOrFail($fhd->json('reel_id'));
        $this->assertSame(1920, $this->probe($this->original($reel))['height'], 'Le fichier envoyé est conservé tel quel.');
        $this->assertSame(854, $this->probe($reel->video_path)['height'], 'La version diffusée est toujours allégée.');
        // HD : une vidéo plus grande passe par le montage et sort en 720
        $hd = $this->monter($membre, ['duration' => 2, 'quality' => 'hd'], $grand())->assertStatus(202);
        $draft = ReelDraft::findOrFail($hd->json('draft_id'));
        $this->assertSame('done', $draft->status, (string) $draft->error);
        $this->assertSame(720, $this->probe($this->original($draft->reel->fresh()))['height']);
        // Full HD avec un effet : le montage garde 1080
        $fx = $this->monter($membre, ['duration' => 2, 'quality' => 'fhd', 'filter' => 'cinema'], $grand())->assertStatus(202);
        $draft = ReelDraft::findOrFail($fx->json('draft_id'));
        $this->assertSame('done', $draft->status, (string) $draft->error);
        $this->assertSame(1080, $this->probe($this->original($draft->reel->fresh()))['height']);
    }

    public function test_la_toile_d_un_duo_suit_la_qualite(): void
    {
        $auteur = $this->membre(); $membre = $this->membre();
        $orig = $this->reelAvecSon($auteur);
        $r = $this->monter($membre, ['mode' => 'duet', 'original_reel_id' => $orig->id, 'layout' => 'pip', 'quality' => 'fhd'], $this->clip(3))->assertStatus(202);
        $draft = ReelDraft::findOrFail($r->json('draft_id'));
        $this->assertSame('done', $draft->status, (string) $draft->error);
        $info = $this->probe($this->original($draft->reel->fresh()));
        $this->assertSame([606, 1080], [$info['width'], $info['height']]);
    }

    public function test_un_duo_et_un_collage_peuvent_etre_montes_en_paysage(): void
    {
        $auteur = $this->membre(); $membre = $this->membre();
        $orig = $this->reelAvecSon($auteur);
        // Duo : les trois dispositions en 16:9, en HD (1280×720) puis en Full HD (1920×1080)
        foreach (['side', 'stack', 'pip'] as $layout) {
            $r = $this->monter($membre, ['mode' => 'duet', 'original_reel_id' => $orig->id, 'layout' => $layout, 'orientation' => 'landscape', 'duration' => 3], $this->clip(3, '568x320'))->assertStatus(202);
            $draft = ReelDraft::findOrFail($r->json('draft_id'));
            $this->assertSame('done', $draft->status, (string) $draft->error);
            $info = $this->probe($this->original($draft->reel->fresh()));
            $this->assertSame([1280, 720], [$info['width'], $info['height']], 'duo '.$layout);
        }
        $r = $this->monter($membre, ['mode' => 'duet', 'original_reel_id' => $orig->id, 'layout' => 'side', 'orientation' => 'landscape', 'quality' => 'fhd'], $this->clip(3, '568x320'))->assertStatus(202);
        $draft = ReelDraft::findOrFail($r->json('draft_id'));
        $this->assertSame('done', $draft->status, (string) $draft->error);
        $this->assertSame([1920, 1080], array_values(array_intersect_key($this->probe($this->original($draft->reel->fresh())), ['width' => 1, 'height' => 1])));

        // Collage en paysage
        $r = $this->monter($membre, ['mode' => 'stitch', 'original_reel_id' => $orig->id, 'stitch_start' => 0, 'stitch_end' => 2, 'orientation' => 'landscape'], $this->clip(3, '568x320'))->assertStatus(202);
        $draft = ReelDraft::findOrFail($r->json('draft_id'));
        $this->assertSame('done', $draft->status, (string) $draft->error);
        $info = $this->probe($this->original($draft->reel->fresh()));
        $this->assertSame([1280, 720], [$info['width'], $info['height']]);

        // Sans choix, ou en portrait : la toile reste 9:16
        $r = $this->monter($membre, ['mode' => 'duet', 'original_reel_id' => $orig->id, 'orientation' => 'portrait'], $this->clip(3))->assertStatus(202);
        $info = $this->probe(ReelDraft::findOrFail($r->json('draft_id'))->reel->fresh()->video_path);
        $this->assertSame([ReelComposer::W, ReelComposer::H], [$info['width'], $info['height']]);

        // Valeur inconnue : refusée
        $this->monter($membre, ['mode' => 'duet', 'original_reel_id' => $orig->id, 'orientation' => 'diagonale'])->assertStatus(422);
    }

    public function test_un_reel_ordinaire_garde_son_format_paysage_ou_portrait(): void
    {
        $membre = $this->membre();
        $paysage = $this->monter($membre, ['duration' => 3, 'filter' => 'cinema', 'quality' => 'hd', 'orientation' => 'landscape'], $this->clip(3, '640x360'))->assertStatus(202);
        $info = $this->probe(ReelDraft::findOrFail($paysage->json('draft_id'))->reel->fresh()->video_path);
        $this->assertGreaterThan($info['height'], $info['width'], 'Une vidéo filmée en paysage reste en paysage.');
        $portrait = $this->monter($membre, ['duration' => 3, 'filter' => 'cinema', 'quality' => 'hd', 'orientation' => 'portrait'], $this->clip(3, '360x640'))->assertStatus(202);
        $info = $this->probe(ReelDraft::findOrFail($portrait->json('draft_id'))->reel->fresh()->video_path);
        $this->assertGreaterThan($info['width'], $info['height']);
    }

    public function test_tous_les_filtres_et_les_effets_de_fin_fonctionnent(): void
    {
        $membre = $this->membre();
        foreach (array_keys(ReelComposer::FILTERS) as $f) {
            if ($f === 'none') continue;
            $r = $this->monter($membre, ['duration' => 2, 'filter' => $f], $this->clip(2))->assertStatus(202);
            $this->assertSame('done', ReelDraft::findOrFail($r->json('draft_id'))->status, "filtre $f");
        }
        $r = $this->monter($membre, ['duration' => 3, 'fade_io' => 1, 'kenburns' => 1, 'quality' => 'fhd'], $this->clip(3))->assertStatus(202);
        $draft = ReelDraft::findOrFail($r->json('draft_id'));
        $this->assertSame('done', $draft->status, (string) $draft->error);
        $path = $draft->reel->fresh()->video_path;
        $this->assertEqualsWithDelta(3.0, $this->probe($path)['duration_f'], 0.8);
        $this->assertNotNull($this->probe($path)['audio_codec']);
        $debut = $this->couleurZone($path, 0.0, 0, 0, 1, 1);
        $milieu = $this->couleurZone($path, 1.5, 0, 0, 1, 1);
        $this->assertLessThan(array_sum($milieu), array_sum($debut), 'Le fondu part du noir.');
    }

    public function test_mouvements_de_l_image_et_effets_de_voix(): void
    {
        $membre = $this->membre();
        $voix = array_values(array_filter(ReelComposer::VOICES, fn ($v) => $v !== 'none'));
        foreach (array_values(array_filter(ReelComposer::MOTIONS, fn ($m) => $m !== 'none')) as $i => $mouvement) {
            $r = $this->monter($membre, ['duration' => 2, 'motion' => $mouvement, 'voice' => $voix[$i]], $this->clip(2))->assertStatus(202);
            $draft = ReelDraft::findOrFail($r->json('draft_id'));
            $this->assertSame('done', $draft->status, "mouvement $mouvement + voix {$voix[$i]} : ".$draft->error);
            $info = $this->probe($draft->reel->fresh()->video_path);
            $this->assertNotNull($info['audio_codec']);
            $this->assertEqualsWithDelta(2.0, $info['duration_f'], 0.9, "mouvement $mouvement");
        }
        // les voix restantes, une par montage
        foreach (array_slice($voix, 5) as $v) {
            $r = $this->monter($membre, ['duration' => 2, 'voice' => $v], $this->clip(2))->assertStatus(202);
            $draft = ReelDraft::findOrFail($r->json('draft_id'));
            $this->assertSame('done', $draft->status, "voix $v : ".$draft->error);
            $this->assertEqualsWithDelta(2.0, $this->probe($draft->reel->fresh()->video_path)['duration_f'], 0.9, "voix $v");
        }
        // une voix sans son d'origine : le silence est créé, pas d'échec
        $r = $this->monter($membre, ['duration' => 2, 'voice' => 'robot', 'motion' => 'pulse'], $this->clip(2, '320x568', false))->assertStatus(202);
        $this->assertSame('done', ReelDraft::findOrFail($r->json('draft_id'))->status);
        // valeurs inconnues refusées
        $this->monter($membre, ['voice' => 'dragon'])->assertStatus(422);
        $this->monter($membre, ['motion' => 'tourbillon'])->assertStatus(422);
        $this->monter($membre, ['transition' => 'explosion'])->assertStatus(422);
    }

    public function test_transitions_du_collage(): void
    {
        $auteur = $this->membre(); $membre = $this->membre();
        $orig = $this->reelAvecSon($auteur);
        $sans = $this->monter($membre, ['mode' => 'stitch', 'original_reel_id' => $orig->id, 'stitch_start' => 0, 'stitch_end' => 2, 'transition' => 'none'], $this->clip(3))->assertStatus(202);
        $d0 = ReelDraft::findOrFail($sans->json('draft_id'));
        $this->assertSame('done', $d0->status, (string) $d0->error);
        $dureeSans = $this->probe($d0->reel->fresh()->video_path)['duration_f'];
        foreach (array_values(array_filter(ReelComposer::TRANSITIONS, fn ($t) => $t !== 'none')) as $t) {
            $r = $this->monter($membre, ['mode' => 'stitch', 'original_reel_id' => $orig->id, 'stitch_start' => 0, 'stitch_end' => 2, 'transition' => $t], $this->clip(3))->assertStatus(202);
            $draft = ReelDraft::findOrFail($r->json('draft_id'));
            $this->assertSame('done', $draft->status, "transition $t : ".$draft->error);
            $info = $this->probe($draft->reel->fresh()->video_path);
            $this->assertNotNull($info['audio_codec'], "transition $t");
            $this->assertEqualsWithDelta($dureeSans - 0.6, $info['duration_f'], 0.6, "transition $t : les deux vidéos se chevauchent");
            $this->assertSame([ReelComposer::W, ReelComposer::H], [$info['width'], $info['height']]);
        }
        // trop court pour une transition : simple enchaînement, sans échec
        $r = $this->monter($membre, ['mode' => 'stitch', 'original_reel_id' => $orig->id, 'stitch_start' => 0, 'stitch_end' => 0.8, 'transition' => 'fade'], $this->clip(1))->assertStatus(202);
        $this->assertSame('done', ReelDraft::findOrFail($r->json('draft_id'))->status);
    }

    public function test_animations_et_qualite_sont_controlees(): void
    {
        $membre = $this->membre();
        $base = ['duration' => 3, 'ov_img' => [$this->png()], 'ov_start' => [0], 'ov_end' => [100], 'ov_cx' => [50], 'ov_cy' => [50]];
        $this->monter($membre, $base + ['ov_in' => ['explose']])->assertStatus(422);
        $this->monter($membre, $base + ['ov_loop' => ['tourne']])->assertStatus(422);
        $this->monter($membre, $base + ['ov_out' => ['boum']])->assertStatus(422);
        $this->monter($membre, array_merge($base, ['ov_cx' => [140]]))->assertStatus(422);
        $this->monter($membre, ['duration' => 3, 'quality' => '4k'])->assertStatus(422);
    }

    public function test_le_studio_propose_polices_animations_et_qualite(): void
    {
        $this->actingAs($this->membre())->get('/reels/create')->assertOk()
            ->assertSee('data-fonts', false)->assertSee('data-anims', false)->assertSee('data-quality', false)
            ->assertSee('Qualité de la vidéo')->assertSee('Cinéma')->assertSee('Zoom avant')->assertSee('Pulsation')
            // caméra (grille, lampe torche, zoom, minuteur, pause) et effets enrichis (filtres, mouvements, voix)
            ->assertSee('data-tool-grid', false)->assertSee('data-tool-torch', false)->assertSee('data-cam-zoom', false)->assertSee('data-timer', false)
            ->assertSee('data-rec-pause', false)->assertSee('data-motion', false)->assertSee('data-voice', false)->assertSee('Glitch')->assertSee('Robot');
        // musique de fond : bouton, sélecteur et curseurs de volume ; la liste des sons utilisables arrive en JSON
        $moi = $this->membre();
        $son = $this->reelAvecSon($this->membre())->sound;
        $this->actingAs($moi)->get('/reels/create')->assertOk()->assertSee('data-add-music', false)->assertSee('data-music-picker', false)->assertSee('data-music-volume', false)->assertSee('Début de la musique');
        $r = $this->actingAs($moi)->getJson('/sounds/pick?tab=trend')->assertOk()->json('sounds');
        $this->assertContains($son->id, array_column($r, 'id'));
        $this->assertNotEmpty($r[0]['url']);
        // la fenêtre de publication directe offre les mêmes outils de caméra
        $this->actingAs($this->membre())->get('/')->assertOk()->assertSee('data-rec-tool-grid', false)->assertSee('data-rec-zoom', false)->assertSee('data-rec-timer', false)->assertSee('data-rec-pause', false);
    }

    public function test_la_page_des_reels_indique_ou_trouver_les_outils(): void
    {
        $this->actingAs($this->membre())->get('/reels')->assertOk()->assertSee('data-reels-tips', false)
            ->assertSee('Créer avec ce reel')->assertSee('Mes sons')->assertSee('Répondre par une vidéo');
    }
}
