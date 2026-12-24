<?php

namespace Tests\Feature;

use App\Models\Reel;
use App\Models\ReelDraft;
use App\Models\Sound;
use App\Models\User;
use App\Services\VideoProcessor;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/** Mes sons : un fichier audio ou vidéo de n'importe quel format (ou un enregistrement) devient un son utilisable dans un reel — avec un vrai ffmpeg. */
class MesSonsTest extends TestCase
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
    private function admin(): User { $u = User::factory()->create(); $u->assignRole('admin'); return $u; }

    /**
     * Fabrique un fichier de test. $args : options de sortie ffmpeg ; $video : ajoute une image.
     * @return ?string chemin, ou null si ce ffmpeg ne sait pas écrire ce format (le test passe alors au suivant)
     */
    private function fichier(string $ext, array $args, bool $video = false, int $secondes = 3, bool $son = true): ?string
    {
        $f = tempnam(sys_get_temp_dir(), 'snd').'.'.$ext;
        $cmd = [config('media.video.ffmpeg'), '-y', '-v', 'error'];
        if ($video) array_push($cmd, '-f', 'lavfi', '-i', "testsrc=duration={$secondes}:size=160x120:rate=10");
        if ($son) array_push($cmd, '-f', 'lavfi', '-i', "sine=frequency=440:duration={$secondes}");
        array_push($cmd, ...$args);
        $cmd[] = $f;
        $p = new Process($cmd); $p->run();
        return $p->isSuccessful() && is_file($f) && filesize($f) > 0 ? $f : null;
    }

    private function envoyer(User $u, string $path, string $nom, array $extra = [])
    {
        return $this->actingAs($u)->post('/sounds', array_merge(['file' => new UploadedFile($path, $nom, null, null, true), 'title' => 'Mon son', 'visibility' => 'private'], $extra), ['Accept' => 'application/json']);
    }

    private function sonPret(User $u, array $extra = []): Sound
    {
        $f = $this->fichier('mp3', ['-c:a', 'libmp3lame']);
        $this->envoyer($u, $f, 'a.mp3', $extra)->assertCreated();
        return Sound::latest('id')->first()->fresh();
    }

    public static function formats(): array
    {
        return [
            'mp3' => ['mp3', ['-c:a', 'libmp3lame'], false], 'wav' => ['wav', ['-c:a', 'pcm_s16le'], false], 'ogg' => ['ogg', ['-c:a', 'libvorbis'], false],
            'opus' => ['opus', ['-c:a', 'libopus'], false], 'flac' => ['flac', ['-c:a', 'flac'], false], 'm4a' => ['m4a', ['-c:a', 'aac'], false],
            'aiff' => ['aiff', ['-c:a', 'pcm_s16be'], false], 'wma' => ['wma', ['-c:a', 'wmav2'], false], 'amr' => ['amr', ['-c:a', 'libopencore_amrnb', '-ar', '8000', '-ac', '1'], false],
            'aac' => ['aac', ['-c:a', 'aac'], false], 'mka' => ['mka', ['-c:a', 'libopus'], false],
            'mp4' => ['mp4', ['-c:v', 'libx264', '-pix_fmt', 'yuv420p', '-c:a', 'aac', '-shortest'], true], 'mov' => ['mov', ['-c:v', 'libx264', '-pix_fmt', 'yuv420p', '-c:a', 'aac', '-shortest'], true],
            'mkv' => ['mkv', ['-c:v', 'libx264', '-pix_fmt', 'yuv420p', '-c:a', 'libopus', '-shortest'], true], 'webm' => ['webm', ['-c:v', 'libvpx', '-b:v', '200k', '-c:a', 'libopus', '-shortest'], true],
            'avi' => ['avi', ['-c:v', 'mpeg4', '-c:a', 'libmp3lame', '-shortest'], true], '3gp' => ['3gp', ['-c:v', 'h263', '-s', '176x144', '-c:a', 'aac', '-ar', '8000', '-ac', '1', '-shortest'], true],
            'flv' => ['flv', ['-c:v', 'flv', '-c:a', 'libmp3lame', '-ar', '44100', '-shortest'], true],
        ];
    }

    /** @dataProvider formats */
    public function test_tous_les_formats_audio_et_video_deviennent_un_son_aac(string $ext, array $args, bool $video): void
    {
        $f = $this->fichier($ext, $args, $video);
        if (! $f) $this->markTestSkipped("Ce ffmpeg ne sait pas créer de .{$ext}.");
        $u = $this->membre();
        $r = $this->envoyer($u, $f, 'fichier.'.$ext, ['title' => 'Test '.$ext])->assertCreated();
        $son = Sound::findOrFail($r->json('id'))->fresh();
        $this->assertSame('ready', $son->status, "Format {$ext} : ".$son->error);
        $this->assertGreaterThanOrEqual(2, $son->duration);
        $this->assertStringEndsWith('.m4a', $son->audio_path);
        $this->assertTrue(Storage::disk('s3')->exists($son->audio_path));
        $this->assertCount(0, Storage::disk('s3')->allFiles('sounds/raw'), 'Le fichier brut est supprimé après conversion.');
        $this->assertSame('upload', $son->origin);
    }

    public function test_le_contenu_decide_pas_l_extension(): void
    {
        $f = $this->fichier('wav', ['-c:a', 'pcm_s16le']);
        $u = $this->membre();
        $r = $this->envoyer($u, $f, 'musique.pdf')->assertCreated();                       // wav déguisé en pdf
        $this->assertSame('ready', Sound::find($r->json('id'))->status);
        $r = $this->envoyer($u, $f, 'sans-extension')->assertCreated();
        $this->assertSame('ready', Sound::find($r->json('id'))->status);
    }

    public function test_enregistrement_du_navigateur_et_debut_choisi(): void
    {
        $u = $this->membre();
        $f = $this->fichier('webm', ['-c:a', 'libopus'], false, 6);                          // ce que produit MediaRecorder
        $r = $this->envoyer($u, $f, 'enregistrement.webm', ['origin' => 'record', 'start' => 3, 'title' => 'Ma voix'])->assertCreated();
        $son = Sound::find($r->json('id'));
        $this->assertSame('record', $son->origin);
        $this->assertSame('ready', $son->status, (string) $son->error);
        $this->assertLessThanOrEqual(4, $son->duration, 'Le début choisi est ignoré : 6 s - 3 s = ~3 s.');
    }

    public function test_les_faux_sons_sont_refuses_avec_un_message_clair(): void
    {
        $u = $this->membre();
        $cas = [
            'texte' => ["Bonjour, ceci n'est pas un son.\n", 'a.mp3', 'texte'],
            'playlist HLS' => ["#EXTM3U\n#EXT-X-VERSION:3\n#EXTINF:3,\nfile:///etc/passwd\n#EXT-X-ENDLIST\n", 'b.m3u8', 'texte'],
            'concat' => ["ffconcat version 1.0\nfile '/etc/passwd'\n", 'c.txt', 'texte'],
            'octets au hasard' => [random_bytes(4000), 'd.mp3', 'lisible'],
        ];
        foreach ($cas as $nom => [$contenu, $fichier, $attendu]) {
            $f = tempnam(sys_get_temp_dir(), 'bad'); file_put_contents($f, $contenu);
            $r = $this->envoyer($u, $f, $fichier)->assertCreated();
            $son = Sound::find($r->json('id'));
            $this->assertSame('failed', $son->status, $nom);
            $this->assertStringContainsString($attendu, $son->error, $nom);
            $this->assertStringNotContainsString('passwd', (string) $son->error);
        }
        $this->assertCount(0, Storage::disk('s3')->allFiles('sounds/raw'));
    }

    public function test_video_muette_et_son_trop_court(): void
    {
        $u = $this->membre();
        $muet = $this->fichier('mp4', ['-c:v', 'libx264', '-pix_fmt', 'yuv420p'], true, 3, false);
        $son = Sound::find($this->envoyer($u, $muet, 'muet.mp4')->assertCreated()->json('id'));
        $this->assertSame('failed', $son->status);
        $this->assertStringContainsString('aucune piste audio', $son->error);

        $court = $this->fichier('wav', ['-t', '0.3', '-c:a', 'pcm_s16le'], false, 1);
        $son = Sound::find($this->envoyer($u, $court, 'court.wav')->assertCreated()->json('id'));
        $this->assertSame('failed', $son->status);
        $this->assertStringContainsString('trop court', $son->error);
    }

    public function test_validation_du_formulaire_et_droits_pour_partager(): void
    {
        $u = $this->membre();
        $f = $this->fichier('mp3', ['-c:a', 'libmp3lame']);
        $this->actingAs($u)->post('/sounds', ['title' => 'x', 'visibility' => 'private'], ['Accept' => 'application/json'])->assertStatus(422);
        $this->envoyer($u, $f, 'a.mp3', ['title' => ''])->assertStatus(422);
        $this->envoyer($u, $f, 'a.mp3', ['visibility' => 'public'])->assertStatus(422);                      // droits non confirmés
        $this->envoyer($u, $f, 'a.mp3', ['category' => 'inconnue'])->assertStatus(422);
        $this->assertSame(0, Sound::count());
        $this->envoyer($u, $f, 'a.mp3', ['visibility' => 'public', 'rights' => 1, 'category' => 'fun'])->assertCreated();
        $this->assertNotNull(Sound::first()->rights_confirmed_at);
    }

    public function test_un_son_prive_reste_prive_un_son_public_est_utilisable_par_tous(): void
    {
        $a = $this->membre(); $b = $this->membre();
        $prive = $this->sonPret($a, ['title' => 'Mon secret']);
        $public = $this->sonPret($a, ['title' => 'Mon tube', 'visibility' => 'public', 'rights' => 1]);

        // le propriétaire voit tout dans « Mes sons », les autres seulement le public
        $this->actingAs($a)->get('/sounds?tab=mine')->assertOk()->assertSee('Mon secret')->assertSee('Mon tube');
        $html = $this->actingAs($b)->get('/sounds')->assertOk()->getContent();
        $this->assertStringContainsString('Mon tube', $html);
        $this->assertStringNotContainsString('Mon secret', $html);
        $this->actingAs($b)->get('/sounds?tab=mine')->assertOk()->assertDontSee('Mon tube');
        $this->actingAs($b)->get('/sounds/'.$prive->id)->assertNotFound();
        $this->actingAs($b)->get('/reels/create?mode=sound&sound='.$prive->id)->assertRedirect()->assertSessionHas('error');
        $this->actingAs($b)->get('/sounds/'.$public->id)->assertOk()->assertSee('Mon tube');

        // utilisation dans un reel : le privé par son auteur seulement
        $clip = fn () => new UploadedFile($this->fichier('mp4', ['-c:v', 'libx264', '-pix_fmt', 'yuv420p', '-c:a', 'aac', '-shortest'], true), 'c.mp4', 'video/mp4', null, true);
        $post = fn (User $u, Sound $s) => $this->actingAs($u)->post('/reels', ['video' => $clip(), 'content' => 'x', 'privacy' => 'public', 'mode' => 'sound', 'sound_id' => $s->id, 'vol_own' => 0], ['Accept' => 'application/json']);
        $post($b, $prive)->assertStatus(422);
        $r = $post($a, $prive)->assertStatus(202);
        $reel = ReelDraft::findOrFail($r->json('draft_id'))->reel->fresh();
        $this->assertSame($prive->id, $reel->sound_id);
        $this->assertNull($reel->original_reel_id, 'Un son importé n\'a pas de reel d\'origine.');
        $this->assertNotNull(app(VideoProcessor::class)->probe($this->local($reel->video_path))['audio_codec']);
        $r = $post($b, $public)->assertStatus(202);
        $this->assertSame('done', ReelDraft::findOrFail($r->json('draft_id'))->status);

        // le reel qui utilise un son privé ne mène pas à sa fiche pour les autres
        $this->actingAs($b)->get('/reels/'.$reel->id)->assertOk()->assertDontSee('/sounds/'.$prive->id, false);
        $this->actingAs($a)->get('/reels/'.$reel->id)->assertOk()->assertSee('/sounds/'.$prive->id, false);
    }

    private function local(string $path): string
    {
        $t = tempnam(sys_get_temp_dir(), 'lc'); file_put_contents($t, Storage::disk('s3')->get($path)); return $t;
    }

    public function test_gerer_ses_sons_statut_renommer_partager_supprimer(): void
    {
        $a = $this->membre(); $b = $this->membre();
        $s = $this->sonPret($a, ['title' => 'Avant']);
        $this->actingAs($a)->getJson('/sounds/'.$s->id.'/status')->assertOk()->assertJson(['status' => 'ready']);
        $this->actingAs($b)->getJson('/sounds/'.$s->id.'/status')->assertNotFound();

        $this->actingAs($b)->putJson('/sounds/'.$s->id, ['title' => 'Pirate'])->assertNotFound();
        $this->actingAs($b)->deleteJson('/sounds/'.$s->id)->assertNotFound();
        $this->actingAs($a)->putJson('/sounds/'.$s->id, ['title' => 'Après', 'category' => 'dance'])->assertOk();
        $this->assertSame('Après', $s->fresh()->title);
        $this->actingAs($a)->putJson('/sounds/'.$s->id, ['visibility' => 'public'])->assertStatus(422);
        $this->actingAs($a)->putJson('/sounds/'.$s->id, ['visibility' => 'public', 'rights' => 1])->assertOk();
        $this->assertSame('public', $s->fresh()->visibility);
        $this->actingAs($a)->putJson('/sounds/'.$s->id, ['visibility' => 'private'])->assertOk();

        $path = $s->audio_path;
        $this->actingAs($a)->deleteJson('/sounds/'.$s->id)->assertOk();
        $this->assertNull(Sound::find($s->id));
        $this->assertFalse(Storage::disk('s3')->exists($path));
    }

    public function test_le_son_extrait_d_un_reel_ne_se_supprime_pas_ici_et_les_limites_tiennent(): void
    {
        $a = $this->membre();
        $s = Sound::create(['user_id' => $a->id, 'title' => 'Original', 'audio_path' => 'sounds/x.m4a', 'origin' => 'reel']);
        $this->actingAs($a)->deleteJson('/sounds/'.$s->id)->assertNotFound();
        $this->actingAs($a)->putJson('/sounds/'.$s->id, ['visibility' => 'private'])->assertOk();
        $this->assertSame('public', $s->fresh()->visibility, 'Un son de reel suit les réglages du reel.');

        for ($i = 0; $i < 5; $i++) Sound::create(['user_id' => $a->id, 'title' => "T$i", 'audio_path' => "sounds/raw/$i", 'origin' => 'upload', 'status' => 'processing']);
        $f = $this->fichier('mp3', ['-c:a', 'libmp3lame']);
        $this->envoyer($a, $f, 'a.mp3')->assertStatus(422)->assertJsonFragment(['message' => 'Vos sons précédents sont encore en cours de traitement. Réessayez dans un instant.']);
    }

    public function test_categories_filtre_et_tendance_ponderee(): void
    {
        $a = $this->membre(); $b = $this->membre();
        $humour = $this->sonPret($a, ['title' => 'Rigolo', 'visibility' => 'public', 'rights' => 1, 'category' => 'fun']);
        $danse = $this->sonPret($a, ['title' => 'Bouger', 'visibility' => 'public', 'rights' => 1, 'category' => 'dance']);
        $html = $this->actingAs($b)->get('/sounds?cat=fun')->assertOk()->getContent();
        $this->assertStringContainsString('Rigolo', $html);
        $this->assertStringNotContainsString('Bouger', $html);
        $this->actingAs($b)->get('/sounds?cat=nimporte')->assertOk()->assertSee('Rigolo')->assertSee('Bouger');   // catégorie inconnue ignorée

        // des favoris récents font monter un son dans « Tendance »
        $c = $this->membre(); $d = $this->membre();
        foreach ([$b, $c, $d] as $u) $this->actingAs($u)->postJson('/sounds/'.$danse->id.'/favorite')->assertOk();
        $html = $this->actingAs($b)->get('/sounds')->assertOk()->getContent();
        $this->assertLessThan(strpos($html, 'Rigolo'), strpos($html, 'Bouger'));
        $this->assertNotNull($humour);
    }

    public function test_bibliotheque_attasa_geree_par_l_administration(): void
    {
        $admin = $this->admin(); $membre = $this->membre();
        $f = $this->fichier('mp3', ['-c:a', 'libmp3lame']);
        $up = fn () => new UploadedFile($f, 'ambiance.mp3', null, null, true);
        $this->actingAs($membre)->get('/admin/sound-library')->assertForbidden();
        $this->actingAs($membre)->post('/admin/sound-library', ['file' => $up(), 'title' => 'x', 'license_note' => 'x'])->assertForbidden();

        $this->actingAs($admin)->get('/admin/sound-library')->assertOk()->assertSee('Bibliothèque de sons');
        $this->actingAs($admin)->post('/admin/sound-library', ['file' => $up(), 'title' => 'Savane', 'category' => 'ambience'])->assertSessionHasErrors('license_note');
        $this->actingAs($admin)->post('/admin/sound-library', ['file' => $up(), 'title' => 'Savane', 'category' => 'ambience', 'license_note' => 'Création Attasa'])->assertRedirect();
        $s = Sound::where('origin', 'library')->firstOrFail();
        $this->assertSame('ready', $s->status, (string) $s->error);
        $this->assertSame('public', $s->visibility);

        $this->actingAs($membre)->get('/sounds?tab=library')->assertOk()->assertSee('Savane');
        $this->actingAs($membre)->get('/reels/create?mode=sound&sound='.$s->id)->assertOk();
        $this->actingAs($membre)->putJson('/sounds/'.$s->id, ['title' => 'Piraté'])->assertNotFound();
        $this->actingAs($admin)->get('/admin/audit')->assertOk()->assertSee('Son ajouté à la bibliothèque');

        $this->actingAs($admin)->delete('/admin/sound-library/'.$s->id)->assertRedirect();
        $this->assertNull(Sound::find($s->id));
    }

    public function test_la_page_ajouter_un_son_et_la_connexion_requise(): void
    {
        $u = $this->membre();
        $this->actingAs($u)->get('/sounds?tab=mine&add=1')->assertOk()->assertSee('Ajouter un son')->assertSee('M&#039;enregistrer', false)->assertSee('Mes sons');
        $this->actingAs($u)->get('/reels/create')->assertOk()->assertSee('choisir parmi mes sons');
    }

    public function test_invites_redirigees(): void
    {
        $this->post('/sounds', [])->assertRedirect('/login');
        $this->get('/sounds?tab=mine')->assertRedirect('/login');
    }
}
