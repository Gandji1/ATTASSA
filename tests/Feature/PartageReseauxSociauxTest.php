<?php

namespace Tests\Feature;

use App\Models\MarketplaceImage;
use App\Models\MarketplaceListing;
use App\Models\Post;
use App\Models\PostMedia;
use App\Models\User;
use App\Services\SocialShare;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Partage vers Facebook, WhatsApp et consorts.
 *
 * Ces réseaux lisent la page partagée sans être connectés : l'aperçu public doit
 * répondre à un visiteur anonyme et porter les balises Open Graph, sinon le lien
 * s'affiche nu chez le destinataire. Et seul du contenu déjà public peut sortir.
 */
class PartageReseauxSociauxTest extends TestCase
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
        $u = User::factory()->create();
        $u->assignRole('user');

        return $u;
    }

    /** Une image JPEG réelle, pour que le générateur ait quelque chose à décoder. */
    private function imageJpeg(int $w = 800, int $h = 600): string
    {
        $im = imagecreatetruecolor($w, $h);
        imagefilledrectangle($im, 0, 0, $w, $h, imagecolorallocate($im, 30, 120, 200));
        ob_start();
        imagejpeg($im, null, 90);
        $bin = ob_get_clean();
        imagedestroy($im);

        return $bin;
    }

    private function annonce(array $attrs = []): MarketplaceListing
    {
        return MarketplaceListing::create(array_merge([
            'user_id'  => $this->membre()->id,
            'title'    => 'Toyota Corolla 2018',
            'price'    => 8500000,
            'currency' => 'XOF',
            'category' => 'Véhicules',
            'status'   => 'active',
            'condition'     => 'good',
            'location_name' => 'Dakar, Plateau',
        ], $attrs));
    }

    private function publication(array $attrs = []): Post
    {
        return Post::create(array_merge([
            'user_id'      => $this->membre()->id,
            'content'      => 'Bonjour la communauté',
            'type'         => 'text',
            'privacy'      => 'public',
            'published_at' => now(),
        ], $attrs));
    }

    // ─── Aperçu public : accessible sans compte ──────────────────────────────

    public function test_un_visiteur_non_connecte_voit_lapercu_dune_annonce(): void
    {
        $annonce = $this->annonce();

        $this->get(route('share.listing', $annonce))
            ->assertOk()
            ->assertSee('Toyota Corolla 2018', false);
    }

    public function test_lapercu_dune_annonce_porte_les_balises_open_graph(): void
    {
        $annonce = $this->annonce();
        $html = $this->get(route('share.listing', $annonce))->getContent();

        $this->assertStringContainsString('property="og:image"', $html);
        $this->assertStringContainsString('property="og:title"', $html);
        $this->assertStringContainsString('property="og:description"', $html);
        $this->assertStringContainsString('content="summary_large_image"', $html);
        $this->assertStringContainsString(route('share.listing.image', $annonce), $html);
        // Le prix doit figurer dans l'accroche : c'est lui qui déclenche le clic.
        $this->assertStringContainsString('8 500 000 XOF', $html);
    }

    public function test_un_visiteur_non_connecte_voit_lapercu_dune_publication_publique(): void
    {
        $post = $this->publication();

        $this->get(route('share.post', $post))
            ->assertOk()
            ->assertSee('Bonjour la communauté', false);
    }

    // ─── Confidentialité : rien ne sort au-delà du public ────────────────────

    public function test_une_publication_reservee_aux_amis_nest_pas_partageable(): void
    {
        $post = $this->publication(['privacy' => 'friends']);

        $this->get(route('share.post', $post))->assertNotFound();
        $this->get(route('share.post.image', $post))->assertNotFound();
    }

    public function test_une_annonce_archivee_nest_pas_partageable(): void
    {
        $annonce = $this->annonce(['status' => 'archived']);

        $this->get(route('share.listing', $annonce))->assertNotFound();
        $this->get(route('share.listing.image', $annonce))->assertNotFound();
    }

    public function test_une_annonce_publiee_dans_un_groupe_reste_dans_le_groupe(): void
    {
        $groupe = \App\Models\Group::create([
            'user_id' => $this->membre()->id, 'name' => 'Ventes du quartier',
            'slug' => 'ventes-du-quartier', 'privacy' => 'private',
        ]);

        $this->get(route('share.listing', $this->annonce(['group_id' => $groupe->id])))->assertNotFound();
    }

    public function test_une_publication_dun_compte_suspendu_nest_pas_partageable(): void
    {
        $auteur = $this->membre();
        $auteur->update(['is_banned' => true]);

        $this->get(route('share.post', $this->publication(['user_id' => $auteur->id])))->assertNotFound();
    }

    // ─── Image d'aperçu ─────────────────────────────────────────────────────

    public function test_limage_daperçu_fait_1200_sur_630(): void
    {
        $reponse = $this->get(route('share.listing.image', $this->annonce()));

        $reponse->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $dims = getimagesizefromstring($reponse->getContent());
        $this->assertSame([1200, 630], [$dims[0], $dims[1]]);
    }

    public function test_pour_une_annonce_cest_la_photo_du_produit_qui_est_utilisee(): void
    {
        $avecPhoto = $this->annonce();
        Storage::disk(media_disk())->put('marketplace/produit.jpg', $this->imageJpeg());
        MarketplaceImage::create(['listing_id' => $avecPhoto->id, 'path' => 'marketplace/produit.jpg', 'sort_order' => 0]);

        $sansPhoto = $this->annonce(['title' => 'Annonce sans photo']);

        $avec = $this->get(route('share.listing.image', $avecPhoto))->getContent();
        $sans = $this->get(route('share.listing.image', $sansPhoto))->getContent();

        $this->assertNotSame($sans, $avec, "L'annonce avec photo doit produire une image différente de l'image de secours.");
    }

    public function test_pour_une_publication_sans_image_cest_la_photo_de_profil_qui_sert(): void
    {
        $auteur = $this->membre();
        Storage::disk(media_disk())->put('avatars/portrait.jpg', $this->imageJpeg(512, 512));
        $auteur->update(['avatar' => 'avatars/portrait.jpg']);

        $avecAvatar = $this->publication(['user_id' => $auteur->id]);
        $sansAvatar = $this->publication(['content' => 'Sans portrait']);

        $avec = $this->get(route('share.post.image', $avecAvatar))->getContent();
        $sans = $this->get(route('share.post.image', $sansAvatar))->getContent();

        $this->assertNotSame($sans, $avec, 'Le portrait de l\'auteur doit remplacer l\'image de secours.');
        $dims = getimagesizefromstring($avec);
        $this->assertSame([1200, 630], [$dims[0], $dims[1]]);
    }

    public function test_pour_une_publication_avec_image_cest_cette_image_qui_sert(): void
    {
        $post = $this->publication(['type' => 'photo']);
        Storage::disk(media_disk())->put('posts/photo.jpg', $this->imageJpeg(1600, 900));
        PostMedia::create(['post_id' => $post->id, 'path' => 'posts/photo.jpg', 'type' => 'image', 'sort_order' => 0]);

        $avecImage = $this->get(route('share.post.image', $post))->getContent();
        $sansImage = $this->get(route('share.post.image', $this->publication(['content' => 'Texte seul'])))->getContent();

        $this->assertNotSame($sansImage, $avecImage);
    }

    // ─── Textes et liens de partage ─────────────────────────────────────────

    public function test_le_message_whatsapp_contient_le_prix_et_le_lien(): void
    {
        $annonce = $this->annonce();
        $texte = app(SocialShare::class)->whatsappText($annonce);

        $this->assertStringContainsString('Toyota Corolla 2018', $texte);
        $this->assertStringContainsString('8 500 000 XOF', $texte);
        $this->assertStringContainsString('Dakar, Plateau', $texte);
        $this->assertStringContainsString(route('share.listing', $annonce), $texte);
    }

    public function test_les_boutons_pointent_vers_les_bons_reseaux(): void
    {
        $cibles = app(SocialShare::class)->targets($this->annonce());

        $this->assertStringStartsWith('https://wa.me/?text=', $cibles['whatsapp']['url']);
        $this->assertStringStartsWith('https://www.facebook.com/sharer/sharer.php?u=', $cibles['facebook']['url']);
        $this->assertArrayHasKey('x', $cibles);
        $this->assertArrayHasKey('telegram', $cibles);
    }

    public function test_le_partage_d_une_publication_envoie_toujours_le_lien(): void
    {
        $post = $this->publication(['type' => 'video']);
        $lien = route('share.post', $post);
        $cibles = app(SocialShare::class)->targets($post);

        // WhatsApp : le message contient l'accroche ET le lien (avant, seul le titre partait)
        parse_str((string) parse_url($cibles['whatsapp']['url'], PHP_URL_QUERY), $q);
        $this->assertStringContainsString('Bonjour la communauté', $q['text']);
        $this->assertStringContainsString($lien, $q['text']);
        $this->assertStringContainsString($lien, rawurldecode($cibles['facebook']['url']));
        $this->assertStringContainsString($lien, rawurldecode($cibles['x']['url']));
        $this->assertStringContainsString($lien, rawurldecode($cibles['telegram']['url']));

        // la carte de publication propose bien le menu, avec le lien dans le texte du partage natif
        $html = $this->actingAs($this->membre())->get(route('posts.show', $post))->assertOk()->getContent();
        $this->assertStringContainsString('data-share="whatsapp"', $html);
        $this->assertStringContainsString('shareLinks(', $html);
        // adresse pour « Copier » + texte du partage natif (accroche + lien) : deux fois dans le composant
        $this->assertGreaterThanOrEqual(2, substr_count($html, str_replace('/', '\\/', $lien)));
    }

    public function test_juste_apres_la_publication_le_partage_est_mis_en_avant(): void
    {
        $vendeur = $this->membre();
        $annonce = $this->annonce(['user_id' => $vendeur->id]);

        // Le formulaire renvoie le vendeur sur sa fiche avec ?publiee=1
        $this->actingAs($vendeur)
            ->get(route('marketplace.show', $annonce).'?publiee=1')
            ->assertOk()
            ->assertSee('Faites-la connaître', false);

        // Un autre membre ne voit pas ce message de bienvenue
        $this->actingAs($this->membre())
            ->get(route('marketplace.show', $annonce).'?publiee=1')
            ->assertOk()
            ->assertDontSee('Faites-la connaître', false);
    }

    public function test_une_annonce_gratuite_est_annoncee_comme_telle(): void
    {
        $this->assertSame('Gratuit', app(SocialShare::class)->price($this->annonce(['price' => 0])));
    }

    public function test_la_fiche_dannonce_propose_les_boutons_de_partage(): void
    {
        $annonce = $this->annonce();

        $this->actingAs($this->membre())
            ->get(route('marketplace.show', $annonce))
            ->assertOk()
            ->assertSee('Faire connaître cette annonce', false)
            ->assertSee('wa.me', false);
    }
}
