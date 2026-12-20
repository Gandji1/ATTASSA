<?php

namespace Tests\Feature;

use App\Models\MarketplaceListing;
use App\Models\User;
use App\Services\VideoProcessor;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Vidéo courte sur une annonce Marketplace.
 *
 * Le vendeur envoie la vidéo qu'il a sous la main : c'est l'application qui la
 * simplifie, en ne gardant que ses premières secondes. Aucun montage demandé.
 */
class VideoCourteMarketplaceTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        Storage::fake(media_disk());

        if (! app(VideoProcessor::class)->available()) {
            $this->markTestSkipped('ffmpeg absent : la préparation des vidéos ne peut pas être vérifiée.');
        }
    }

    private function vendeur(): User
    {
        $u = User::factory()->create();
        $u->assignRole('user');

        return $u;
    }

    /** Fabrique un vrai MP4 de la durée demandée. */
    private function video(int $secondes): UploadedFile
    {
        $chemin = tempnam(sys_get_temp_dir(), 'src_').'.mp4';
        exec(sprintf(
            '%s -y -v error -f lavfi -i testsrc=size=320x240:rate=15:duration=%d -f lavfi -i sine=duration=%d '
            .'-c:v libx264 -preset ultrafast -pix_fmt yuv420p -c:a aac -shortest %s 2>&1',
            escapeshellcmd((string) config('media.video.ffmpeg')), $secondes, $secondes, escapeshellarg($chemin)
        ));

        return new UploadedFile($chemin, 'demonstration.mp4', 'video/mp4', null, true);
    }

    private function duree(string $cheminRelatif): float
    {
        $local = tempnam(sys_get_temp_dir(), 'out_').'.mp4';
        file_put_contents($local, Storage::disk(media_disk())->get($cheminRelatif));
        $sortie = [];
        exec(sprintf('%s -v error -show_entries format=duration -of csv=p=0 %s',
            escapeshellcmd((string) config('media.video.ffprobe')), escapeshellarg($local)), $sortie);
        @unlink($local);

        return (float) ($sortie[0] ?? 0);
    }

    private function publier(User $vendeur, array $fichiers)
    {
        return $this->actingAs($vendeur)->post('/marketplace', [
            'title' => 'Groupe électrogène 5 kVA', 'price' => 385000, 'category' => 'home',
            'location_name' => 'Abidjan', 'images' => $fichiers,
        ], ['Accept' => 'application/json']);
    }

    public function test_une_video_trop_longue_est_ramenee_a_la_duree_autorisee(): void
    {
        $max = (int) config('media.listing_video.max_seconds');

        $this->publier($this->vendeur(), [$this->video($max + 12)])->assertCreated();

        $media = MarketplaceListing::firstOrFail()->images()->firstOrFail();
        $this->assertSame('video', $media->type);
        $this->assertSame($max, $media->duration);

        // Tolérance d'une demi-seconde : ffmpeg coupe à l'image près.
        $this->assertEqualsWithDelta($max, $this->duree($media->path), 0.5,
            "La vidéo enregistrée doit durer au plus {$max} secondes.");
    }

    public function test_une_video_deja_courte_garde_sa_duree(): void
    {
        $this->publier($this->vendeur(), [$this->video(4)])->assertCreated();

        $media = MarketplaceListing::firstOrFail()->images()->firstOrFail();
        $this->assertSame(4, $media->duration);
        $this->assertEqualsWithDelta(4, $this->duree($media->path), 0.6);
    }

    public function test_une_image_dapercu_est_produite_pour_la_video(): void
    {
        $this->publier($this->vendeur(), [$this->video(6)])->assertCreated();

        $media = MarketplaceListing::firstOrFail()->images()->firstOrFail();
        $this->assertNotNull($media->thumbnail);
        Storage::disk(media_disk())->assertExists($media->thumbnail);
        $this->assertStringContainsString($media->thumbnail, (string) $media->thumbnail_url);
    }

    public function test_photos_et_video_cohabitent_sur_une_annonce(): void
    {
        $this->publier($this->vendeur(), [
            UploadedFile::fake()->image('avant.jpg', 800, 600),
            $this->video(5),
            UploadedFile::fake()->image('apres.jpg', 800, 600),
        ])->assertCreated();

        $medias = MarketplaceListing::firstOrFail()->images()->orderBy('sort_order')->get();
        $this->assertCount(3, $medias);
        $this->assertSame(['image', 'video', 'image'], $medias->pluck('type')->all());
    }

    public function test_une_seule_video_par_annonce(): void
    {
        $this->publier($this->vendeur(), [$this->video(3), $this->video(3)])->assertCreated();

        $this->assertSame(1, MarketplaceListing::firstOrFail()->images()->where('type', 'video')->count());
    }

    public function test_la_vignette_de_lannonce_est_lapercu_quand_le_premier_media_est_une_video(): void
    {
        $this->publier($this->vendeur(), [$this->video(3)])->assertCreated();

        $annonce = MarketplaceListing::firstOrFail()->load('images');
        $media = $annonce->images->first();

        $this->assertStringContainsString($media->thumbnail, (string) $annonce->first_image_url);
        $this->assertStringNotContainsString('.mp4', (string) $annonce->first_image_url);
    }

    public function test_une_photo_reste_plafonnee_a_dix_megaoctets(): void
    {
        // Régression : en ouvrant l'envoi aux vidéos, la limite des photos était
        // passée de 10 à 60 Mo. Chaque type garde sa propre limite.
        $this->publier($this->vendeur(), [UploadedFile::fake()->create('enorme.jpg', 11 * 1024, 'image/jpeg')])
            ->assertStatus(422)
            ->assertJsonValidationErrors('images.0');

        $this->assertSame(0, MarketplaceListing::count());
    }

    public function test_une_video_depassant_la_taille_denvoi_est_refusee(): void
    {
        $maxMo = (int) config('media.listing_video.max_upload');

        $this->publier($this->vendeur(), [UploadedFile::fake()->create('film.mp4', ($maxMo + 5) * 1024, 'video/mp4')])
            ->assertStatus(422)
            ->assertJsonValidationErrors('images.0');
    }

    public function test_un_fichier_qui_nest_ni_image_ni_video_est_refuse(): void
    {
        $this->publier($this->vendeur(), [UploadedFile::fake()->create('facture.pdf', 120, 'application/pdf')])
            ->assertStatus(422)
            ->assertJsonValidationErrors('images.0');

        $this->assertSame(0, MarketplaceListing::count());
    }

    public function test_la_fiche_affiche_un_lecteur_video(): void
    {
        $vendeur = $this->vendeur();
        $this->publier($vendeur, [$this->video(3)])->assertCreated();

        $this->actingAs($vendeur)
            ->get(route('marketplace.show', MarketplaceListing::firstOrFail()))
            ->assertOk()
            ->assertSee('<video', false);
    }

    public function test_le_formulaire_annonce_la_limite_au_vendeur(): void
    {
        $max = (int) config('media.listing_video.max_seconds');

        $this->actingAs($this->vendeur())
            ->get(route('marketplace.create'))
            ->assertOk()
            ->assertSee("{$max} premières secondes", false)
            ->assertSee('video/mp4', false);
    }
}
