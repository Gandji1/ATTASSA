<?php

namespace App\Http\Controllers;

use App\Models\MarketplaceListing;
use App\Models\Post;
use App\Services\OgImage;
use App\Services\SocialShare;
use Illuminate\Http\Response;

/**
 * Pages d'aperçu public et images Open Graph.
 *
 * Facebook et WhatsApp ne sont pas connectés au site : quand on leur envoie un
 * lien, ils vont le lire eux-mêmes, sans session. Un lien vers une page protégée
 * ne leur montrerait que l'écran de connexion. Ces pages-ci sont donc ouvertes,
 * et ne présentent que ce qui est déjà public : une annonce en ligne, ou une
 * publication dont la confidentialité est « tout le monde ».
 */
class ShareController extends Controller
{
    public function __construct(private SocialShare $share, private OgImage $images) {}

    /** Aperçu public d'une annonce Marketplace. */
    public function listing(MarketplaceListing $listing)
    {
        abort_unless($this->listingIsPublic($listing), 404);
        $listing->load(['images', 'seller']);

        return response()
            ->view('share.listing', ['listing' => $listing, 'share' => $this->share])
            ->header('X-Robots-Tag', 'index');
    }

    /** Aperçu public d'une publication. */
    public function post(Post $post)
    {
        abort_unless($this->postIsPublic($post), 404);
        $post->load(['user', 'media']);

        return response()
            ->view('share.post', ['post' => $post, 'share' => $this->share])
            ->header('X-Robots-Tag', 'index');
    }

    /** Image d'aperçu d'une annonce : la photo du produit. */
    public function listingImage(MarketplaceListing $listing): Response
    {
        abort_unless($this->listingIsPublic($listing), 404);

        return $this->jpeg($this->images->forListing($listing->load('images')));
    }

    /** Image d'aperçu d'une publication : sa photo, sinon le portrait de l'auteur. */
    public function postImage(Post $post): Response
    {
        abort_unless($this->postIsPublic($post), 404);

        return $this->jpeg($this->images->forPost($post->load(['media', 'user'])));
    }

    /**
     * Une annonce est partageable si elle est en ligne hors d'un groupe.
     * Les annonces d'un groupe restent réservées à ses membres.
     */
    private function listingIsPublic(MarketplaceListing $listing): bool
    {
        return $listing->group_id === null
            && in_array($listing->status, ['active', 'reserved', 'sold'], true)
            && $listing->seller !== null
            && ! $listing->seller->is_banned;
    }

    /** Seule une publication destinée à tout le monde peut sortir du site. */
    private function postIsPublic(Post $post): bool
    {
        return $post->privacy === 'public'
            && $post->user !== null
            && ! $post->user->is_banned
            && ($post->published_at === null || ! $post->published_at->isFuture());
    }

    private function jpeg(string $binary): Response
    {
        return response($binary, 200, [
            'Content-Type'  => 'image/jpeg',
            'Cache-Control' => 'public, max-age=86400, immutable',
        ]);
    }
}
