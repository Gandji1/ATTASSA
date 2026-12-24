<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\User;
use App\Services\ImageProcessor;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Images envoyées par les membres : redressées, réduites, sans métadonnées (GPS compris), avec miniature. */
class TraitementImagesTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        Storage::fake(media_disk());
    }

    private function membre(): User
    {
        $u = User::factory()->create(); $u->assignRole('user');
        return $u;
    }

    /** JPEG (w×h) portant un bloc EXIF avec orientation et position GPS. */
    private function jpegExif(int $w, int $h, int $orientation = 6, string $name = 'photo.jpg'): UploadedFile
    {
        $im = imagecreatetruecolor($w, $h);
        imagefilledrectangle($im, 0, 0, intdiv($w, 2), $h, imagecolorallocate($im, 255, 0, 0));   // moitié gauche rouge
        imagefilledrectangle($im, intdiv($w, 2), 0, $w, $h, imagecolorallocate($im, 0, 0, 255));
        ob_start(); imagejpeg($im, null, 90); $jpeg = ob_get_clean();

        // TIFF little-endian : IFD0 { Orientation, GPSInfo → IFD GPS { LatitudeRef 'N' } }
        $ifd0 = pack('v', 2)
            .pack('vvVv', 0x0112, 3, 1, $orientation).pack('v', 0)            // Orientation (SHORT)
            .pack('vvVV', 0x8825, 4, 1, 8 + 2 + 24 + 4)                       // pointeur vers l'IFD GPS
            .pack('V', 0);
        $gps = pack('v', 1).pack('vvV', 1, 2, 2).'N'."\0\0\0".pack('V', 0);   // GPSLatitudeRef = "N"
        $tiff = 'II'.pack('v', 42).pack('V', 8).$ifd0.$gps;
        $app1 = "Exif\0\0".$tiff;
        $jpeg = substr($jpeg, 0, 2)."\xFF\xE1".pack('n', strlen($app1) + 2).$app1.substr($jpeg, 2);

        $path = tempnam(sys_get_temp_dir(), 'img').'.jpg';
        file_put_contents($path, $jpeg);
        return new UploadedFile($path, $name, 'image/jpeg', null, true);
    }

    public function test_le_fichier_de_test_porte_bien_un_exif_avec_orientation_et_gps(): void
    {
        $f = $this->jpegExif(200, 100);
        $exif = exif_read_data($f->getRealPath());
        $this->assertSame(6, $exif['Orientation']);
        $this->assertStringContainsString('Exif', file_get_contents($f->getRealPath()));
    }

    public function test_l_image_est_redressee_reduite_et_sans_metadonnees(): void
    {
        config(['media.max_side.post' => 100]);
        $r = app(ImageProcessor::class)->store($this->jpegExif(400, 200, 6), 'posts/images/2026/01', 'post', thumbnail: true);

        $octets = Storage::disk(media_disk())->get($r['path']);
        [$w, $h] = getimagesizefromstring($octets);
        // 400×200 pivotée de 90° = 200×400, ramenée à 100 de côté maximum = 50×100
        $this->assertSame([50, 100], [$w, $h]);
        $this->assertSame([50, 100], [$r['width'], $r['height']]);
        $this->assertStringNotContainsString('Exif', $octets, 'plus aucun bloc EXIF (donc plus de GPS)');
        $this->assertStringNotContainsString('GPS', $octets);
        $this->assertSame(strlen($octets), $r['size']);
        $this->assertStringEndsWith('.jpg', $r['path']);
        // Après redressement, la moitié rouge qui était à gauche se retrouve en haut
        $im = imagecreatefromstring($octets);
        $haut = imagecolorsforindex($im, imagecolorat($im, 25, 10));
        $bas  = imagecolorsforindex($im, imagecolorat($im, 25, 90));
        $this->assertGreaterThan($haut['blue'], $haut['red'], 'la moitié rouge est en haut');
        $this->assertGreaterThan($bas['red'], $bas['blue'], 'la moitié bleue est en bas');
    }

    public function test_une_petite_image_n_est_jamais_agrandie(): void
    {
        $r = app(ImageProcessor::class)->store($this->jpegExif(120, 80, 1), 'x', 'post');
        $this->assertSame([120, 80], [$r['width'], $r['height']]);
    }

    public function test_miniature_webp_produite_pour_les_images_assez_grandes(): void
    {
        config(['media.max_side.thumb' => 60, 'media.max_side.post' => 300]);
        $r = app(ImageProcessor::class)->store($this->jpegExif(300, 150, 1), 'x', 'post', thumbnail: true);
        $this->assertNotNull($r['thumbnail']);
        $this->assertStringEndsWith('.webp', $r['thumbnail']);
        [$w, $h] = getimagesizefromstring(Storage::disk(media_disk())->get($r['thumbnail']));
        $this->assertSame([60, 30], [$w, $h]);
        // Pas de miniature quand l'image est déjà plus petite
        $petite = app(ImageProcessor::class)->store($this->jpegExif(40, 40, 1), 'x', 'post', thumbnail: true);
        $this->assertNull($petite['thumbnail']);
    }

    public function test_png_transparent_reste_transparent(): void
    {
        $im = imagecreatetruecolor(50, 50); imagesavealpha($im, true); imagealphablending($im, false);
        imagefill($im, 0, 0, imagecolorallocatealpha($im, 0, 0, 0, 127));
        $p = tempnam(sys_get_temp_dir(), 'png').'.png'; imagepng($im, $p);
        $r = app(ImageProcessor::class)->store(new UploadedFile($p, 'a.png', 'image/png', null, true), 'x', 'avatar');
        $this->assertStringEndsWith('.png', $r['path']);
        $out = imagecreatefromstring(Storage::disk(media_disk())->get($r['path']));
        $this->assertSame(127, (imagecolorat($out, 10, 10) >> 24) & 0x7F, 'pixel resté totalement transparent');
    }

    public function test_un_gif_et_un_fichier_non_image_sont_enregistres_tels_quels(): void
    {
        $gif = UploadedFile::fake()->createWithContent('anim.gif', base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7'));
        $r = app(ImageProcessor::class)->store($gif, 'x', 'post');
        $this->assertSame(base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7'), Storage::disk(media_disk())->get($r['path']));
        $this->assertNull($r['width']);
    }

    public function test_image_corrompue_ou_trop_grande_refusee_proprement(): void
    {
        $p = tempnam(sys_get_temp_dir(), 'bad').'.jpg'; file_put_contents($p, "\xFF\xD8\xFF\xE0 pas vraiment une image");
        $faux = new UploadedFile($p, 'faux.jpg', 'image/jpeg', null, true);
        try { app(ImageProcessor::class)->store($faux, 'x', 'post'); $this->fail('devait être refusée'); }
        catch (\Illuminate\Validation\ValidationException $e) { $this->assertArrayHasKey('file', $e->errors()); }

        config(['media.max_pixels' => 1000]);
        try { app(ImageProcessor::class)->store($this->jpegExif(200, 100, 1), 'x', 'post'); $this->fail('devait être refusée'); }
        catch (\Illuminate\Validation\ValidationException $e) { $this->assertStringContainsString('trop grande', $e->errors()['file'][0]); }
    }

    public function test_publication_avec_photo_stocke_miniature_dimensions_et_taille_reelle(): void
    {
        config(['media.max_side.post' => 150, 'media.max_side.thumb' => 50]);
        $u = $this->membre();
        $this->actingAs($u)->post('/posts', ['content' => 'Ma photo', 'privacy' => 'public', 'attachments' => [$this->jpegExif(600, 300, 1)]], ['Accept' => 'application/json'])->assertCreated();
        $m = Post::firstOrFail()->media->first();
        $this->assertSame([150, 75], [$m->width, $m->height]);
        $this->assertNotNull($m->thumbnail);
        $this->assertSame(Storage::disk(media_disk())->size($m->path), $m->size);
        $this->assertTrue(Storage::disk(media_disk())->exists($m->thumbnail));
        $this->assertStringContainsString('/thumbs/', $m->thumbnail_url);
    }

    public function test_image_allegee_a_la_taille_affichee_est_fabriquee_puis_reservie(): void
    {
        // Le forfait Internet coûte cher dans la zone : une photo doit arriver à la taille de l'écran,
        // pas à sa taille d'origine. La version réduite est fabriquée une fois puis gardée.
        config(['media.max_side.post' => 1200, 'media.apercus.moyen' => 120]);
        $u = $this->membre();
        $this->actingAs($u)->post('/posts', ['content' => 'Ma photo', 'privacy' => 'public', 'attachments' => [$this->jpegExif(900, 600, 1)]], ['Accept' => 'application/json'])->assertCreated();
        $m = Post::firstOrFail()->media->first();

        $derive = 'apercus/moyen/'.preg_replace('/\.[A-Za-z0-9]+$/', '', $m->path).'.webp';
        $this->assertFalse(Storage::disk(media_disk())->exists($derive));

        // Un visiteur sans compte y a droit : le média est déjà public.
        $this->get('/apercu/moyen/'.$m->path)->assertRedirect();
        $this->assertTrue(Storage::disk(media_disk())->exists($derive));
        [$w] = getimagesizefromstring(Storage::disk(media_disk())->get($derive));
        $this->assertSame(120, $w);
        $this->assertLessThan(Storage::disk(media_disk())->size($m->path), Storage::disk(media_disk())->size($derive));

        // Chemin inventé ou extension non image : rien n'est fabriqué.
        $this->get('/apercu/moyen/posts/inexistante.jpg')->assertNotFound();
        $this->get('/apercu/moyen/'.$m->path.'.php')->assertNotFound();
    }

    public function test_avatar_couverture_et_pieces_jointes_passent_par_le_traitement(): void
    {
        config(['media.max_side.avatar' => 64]);
        $u = $this->membre();
        $r = $this->actingAs($u)->post('/profile/avatar', ['avatar' => $this->jpegExif(500, 500, 1)], ['Accept' => 'application/json'])->assertOk();
        [$w, $h] = getimagesizefromstring(Storage::disk(media_disk())->get($u->fresh()->avatar));
        $this->assertSame([64, 64], [$w, $h]);
        $this->assertStringNotContainsString('Exif', Storage::disk(media_disk())->get($u->fresh()->avatar));
    }
}
