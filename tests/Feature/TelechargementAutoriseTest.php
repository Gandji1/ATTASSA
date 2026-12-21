<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\PostMedia;
use App\Models\Reel;
use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** L'auteur d'une photo, d'une vidéo, d'un audio ou d'un reel décide si les autres peuvent télécharger son fichier. */
class TelechargementAutoriseTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        Storage::fake(media_disk());
    }

    private function membre(string $role = 'user'): User { $u = User::factory()->create(); $u->assignRole($role); return $u; }

    private function publication(User $u, string $type, bool $autorise, string $nom): array
    {
        $p = Post::factory()->create(['user_id' => $u->id, 'type' => $type, 'privacy' => 'public', 'postable_type' => User::class, 'postable_id' => $u->id, 'allow_download' => $autorise, 'content' => 'Contenu '.$nom]);
        $path = "posts/{$type}s/2027/01/{$nom}";
        Storage::disk(media_disk())->put($path, 'octets-'.$nom);
        $m = PostMedia::create(['post_id' => $p->id, 'type' => $type, 'path' => $path]);
        return [$p, $m];
    }

    public function test_par_defaut_le_telechargement_est_autorise_et_le_choix_de_l_auteur_est_enregistre(): void
    {
        Queue::fake();
        $u = $this->membre();
        $mk = fn (array $extra) => $this->actingAs($u)->postJson('/posts', ['type' => 'photo', 'privacy' => 'public', 'attachments' => [UploadedFile::fake()->image('a.jpg')]] + $extra)->assertCreated()->json('id');
        $this->assertTrue(Post::findOrFail($mk([]))->allow_download);
        $this->assertTrue(Post::findOrFail($mk(['allow_download' => 1]))->allow_download);
        $this->assertFalse(Post::findOrFail($mk(['allow_download' => 0]))->allow_download);
    }

    public function test_telecharger_est_refuse_aux_autres_quand_l_auteur_l_interdit(): void
    {
        $auteur = $this->membre(); $autre = $this->membre(); $admin = $this->membre('admin');
        [$ouvert, $mo] = $this->publication($auteur, 'video', true, 'ouvert.mp4');
        [$ferme, $mf] = $this->publication($auteur, 'video', false, 'ferme.mp4');

        $r = $this->actingAs($autre)->get("/posts/{$ouvert->id}/download/{$mo->id}")->assertOk();
        $this->assertStringContainsString('attachment', $r->headers->get('content-disposition'));
        $this->actingAs($autre)->get("/posts/{$ferme->id}/download/{$mf->id}")->assertForbidden();
        $this->actingAs($autre)->get("/posts/{$ferme->id}/download")->assertForbidden();
        // L'auteur et la modération gardent l'accès à ce fichier
        $this->actingAs($auteur)->get("/posts/{$ferme->id}/download/{$mf->id}")->assertOk();
        $this->actingAs($admin)->get("/posts/{$ferme->id}/download/{$mf->id}")->assertOk();
        // Un fichier d'une autre publication ne se télécharge pas par détournement d'identifiant
        $this->actingAs($autre)->get("/posts/{$ouvert->id}/download/{$mf->id}")->assertNotFound();
    }

    public function test_photo_et_audio_suivent_la_meme_regle_et_un_visiteur_doit_se_connecter(): void
    {
        $auteur = $this->membre(); $autre = $this->membre();
        [$photo, $mp] = $this->publication($auteur, 'image', false, 'p.jpg');
        [$audio, $ma] = $this->publication($auteur, 'audio', false, 'a.mp3');
        $this->actingAs($autre)->get("/posts/{$photo->id}/download/{$mp->id}")->assertForbidden();
        $this->actingAs($autre)->get("/posts/{$audio->id}/download/{$ma->id}")->assertForbidden();
        auth()->logout();
        $this->get("/posts/{$photo->id}/download/{$mp->id}")->assertRedirect();
    }

    public function test_l_affichage_retire_le_bouton_et_les_acces_directs_quand_c_est_interdit(): void
    {
        $auteur = $this->membre(); $autre = $this->membre();
        [$ferme, $mf] = $this->publication($auteur, 'video', false, 'ferme.mp4');
        [$ouvert, $mo] = $this->publication($auteur, 'video', true, 'ouvert.mp4');
        [$img, $mi] = $this->publication($auteur, 'image', false, 'p.jpg');

        $page = $this->actingAs($autre)->get("/posts/{$ferme->id}")->assertOk();
        $page->assertSee('nodownload', false)->assertDontSee("/posts/{$ferme->id}/download", false);
        $this->actingAs($autre)->get("/posts/{$ouvert->id}")->assertOk()->assertSee("/posts/{$ouvert->id}/download/{$mo->id}", false)->assertDontSee('nodownload', false);
        $this->actingAs($autre)->get("/posts/{$img->id}")->assertOk()->assertSee('no-save', false)->assertDontSee("window.open('", false);
        // L'auteur voit toujours le bouton sur sa propre publication
        $this->actingAs($auteur)->get("/posts/{$ferme->id}")->assertOk()->assertSee("/posts/{$ferme->id}/download/{$mf->id}", false);
    }

    public function test_l_auteur_peut_changer_d_avis_apres_la_publication_et_lui_seul(): void
    {
        $auteur = $this->membre(); $autre = $this->membre();
        [$p] = $this->publication($auteur, 'video', true, 'v.mp4');
        $this->actingAs($autre)->putJson("/posts/{$p->id}", ['allow_download' => 0])->assertForbidden();
        $this->actingAs($auteur)->putJson("/posts/{$p->id}", ['allow_download' => 0])->assertOk()->assertJsonPath('allow_download', false);
        $this->assertFalse($p->fresh()->allow_download);
        $this->actingAs($auteur)->putJson("/posts/{$p->id}", ['allow_download' => 1])->assertOk();
        $this->assertTrue($p->fresh()->allow_download);
    }

    public function test_un_reel_porte_le_choix_de_telechargement_et_la_decoupe(): void
    {
        Queue::fake();
        $u = $this->membre();
        $this->actingAs($u)->post('/reels', ['video' => UploadedFile::fake()->create('c.mp4', 1500, 'video/mp4'), 'duration' => 8, 'allow_download' => 0, 'trim_start' => 2, 'trim_end' => 10], ['Accept' => 'application/json'])->assertCreated();
        $reel = Reel::latest('id')->firstOrFail();
        $this->assertFalse($reel->post->allow_download);
        $media = $reel->post->media->first();
        $this->assertEquals(2.0, (float) $media->trim_start);
        $this->assertEquals(10.0, (float) $media->trim_end);
        // Sans choix : téléchargement autorisé
        $this->actingAs($u)->post('/reels', ['video' => UploadedFile::fake()->create('d.mp4', 1500, 'video/mp4'), 'duration' => 8], ['Accept' => 'application/json'])->assertCreated();
        $this->assertTrue(Reel::latest('id')->firstOrFail()->post->allow_download);
    }

    public function test_les_formulaires_proposent_le_reglage(): void
    {
        $u = $this->membre();
        $this->actingAs($u)->get('/')->assertOk()->assertSee('data-allow-download', false);
        $this->actingAs($u)->get('/reels/create')->assertOk()->assertSee('name="allow_download"', false)->assertSee('data-trim-panel', false);
    }
}
