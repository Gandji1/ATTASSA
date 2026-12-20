<?php

namespace App\Services;

use App\Models\MarketplaceListing;
use App\Models\Post;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\ImageManager;
use Throwable;

/**
 * Fabrique l'image d'aperçu (1200×630) que Facebook et WhatsApp affichent
 * quand on leur envoie un lien.
 *
 * - Annonce Marketplace : la photo du produit, et elle seule, recadrée pour
 *   remplir tout le cadre. C'est le produit qui doit accrocher l'œil.
 * - Publication : sa première image ; à défaut, la photo de profil de l'auteur,
 *   posée sur un fond flouté tiré de cette même photo.
 * - En dernier recours : un fond aux couleurs du site avec son icône.
 *
 * Le résultat est gardé en cache : les robots des réseaux sociaux demandent
 * la même image plusieurs fois.
 */
class OgImage
{
    public const WIDTH  = 1200;
    public const HEIGHT = 630;

    private ImageManager $manager;

    public function __construct()
    {
        $this->manager = new ImageManager(new Driver());
    }

    /** Image d'une annonce : uniquement la photo du produit. */
    public function forListing(MarketplaceListing $listing): string
    {
        return $this->remember('og:listing:'.$listing->id.':'.optional($listing->updated_at)->timestamp, function () use ($listing) {
            $premier = $listing->images->first();
            // Pour une vidéo, c'est son image d'aperçu qui part sur les réseaux.
            $source = $this->bytesOf($premier?->isVideo() ? $premier->thumbnail : $premier?->path);

            return $source ? $this->cover($source) : $this->brandCanvas();
        });
    }

    /** Image d'une publication : sa photo, sinon le portrait de l'auteur. */
    public function forPost(Post $post): string
    {
        return $this->remember('og:post:'.$post->id.':'.optional($post->updated_at)->timestamp, function () use ($post) {
            foreach ($post->media as $media) {
                // Pour une vidéo, c'est sa vignette qui sert d'aperçu.
                $chemin = $media->type === 'image' ? $media->path : $media->thumbnail;
                if ($source = $this->bytesOf($chemin)) {
                    return $this->cover($source);
                }
            }

            if ($avatar = $this->bytesOf($post->user?->avatar)) {
                return $this->portrait($avatar);
            }

            return $this->brandCanvas();
        });
    }

    /** L'image remplit tout le cadre, en gardant ses proportions (recadrage centré). */
    private function cover(string $bytes): string
    {
        try {
            return (string) $this->manager->read($bytes)
                ->cover(self::WIDTH, self::HEIGHT)
                ->toJpeg(85);
        } catch (Throwable) {
            return $this->brandCanvas();
        }
    }

    /**
     * Portrait : le même cliché sert deux fois, flouté et agrandi en fond,
     * net et centré au premier plan. Une photo de profil carrée ne peut pas
     * remplir un cadre 1200×630 sans être massacrée.
     */
    private function portrait(string $bytes): string
    {
        try {
            // Le flou est appliqué sur une vignette puis réétiré : flouter directement
            // une image de 1200×630 coûte plus d'une seconde, pour le même rendu.
            $fond = $this->manager->read($bytes)
                ->cover(240, 126)
                ->blur(12)
                ->resize(self::WIDTH, self::HEIGHT)
                ->brightness(-12);

            $taille = 380;
            $cadre  = $this->manager->create($taille + 16, $taille + 16)->fill('ffffff');
            $cadre->place($this->manager->read($bytes)->cover($taille, $taille), 'center');

            $fond->place($cadre, 'center');

            return (string) $fond->toJpeg(85);
        } catch (Throwable) {
            return $this->cover($bytes);
        }
    }

    /** Fond aux couleurs du site, avec son icône au centre. */
    private function brandCanvas(): string
    {
        try {
            $image = $this->manager->create(self::WIDTH, self::HEIGHT)->fill('f97316');

            $icone = public_path('icons/icon-512.png');
            if (is_file($icone)) {
                $image->place($this->manager->read($icone)->scale(height: 300), 'center');
            }

            return (string) $image->toJpeg(85);
        } catch (Throwable) {
            // Un pixel orange vaut mieux qu'une erreur 500 devant un robot Facebook.
            return base64_decode(
                '/9j/4AAQSkZJRgABAQEAYABgAAD/2wBDAAgGBgcGBQgHBwcJCQgKDBQNDAsLDBkSEw8UHRofHh0a'
                .'HBwgJC4nICIsIxwcKDcpLDAxNDQ0Hyc5PTgyPC4zNDL/wAALCAABAAEBAREA/8QAFAABAAAAAAAA'
                .'AAAAAAAAAAAACf/EABQQAQAAAAAAAAAAAAAAAAAAAAD/2gAIAQEAAD8AKp//2Q=='
            );
        }
    }

    /** Contenu d'un fichier du disque média ; null si absent ou distant. */
    private function bytesOf(?string $path): ?string
    {
        if (! $path || preg_match('#^(https?:)?//#i', $path)) {
            return null; // une image hébergée ailleurs n'est pas retéléchargée
        }

        try {
            $disk = Storage::disk(media_disk());

            return $disk->exists($path) ? $disk->get($path) : null;
        } catch (Throwable) {
            return null;
        }
    }

    /** @param  callable():string  $build */
    private function remember(string $key, callable $build): string
    {
        try {
            return Cache::remember($key, now()->addDays(7), $build);
        } catch (Throwable) {
            return $build();
        }
    }
}
