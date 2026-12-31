<?php

namespace App\Http\Controllers;

use App\Support\DisqueHybride;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\Encoders\WebpEncoder;
use Intervention\Image\ImageManager;

/**
 * Version allégée d'une image, fabriquée à la première demande puis conservée.
 *
 * Pourquoi : dans la sous-région, le mégaoctet coûte cher. Une photo enregistrée en 2048 pixels
 * pèse souvent 400 à 800 ko alors que l'écran d'un téléphone en affiche 390 points de large.
 * La version réduite tombe à quelques dizaines de ko, pour la même image à l'œil.
 *
 * La première personne qui ouvre la photo déclenche la fabrication (une seconde au plus) ; ensuite
 * le fichier existe sur le disque média et c'est lui qui est servi directement, sans passer par PHP.
 */
class MediaApercuController extends Controller
{
    public function __invoke(Request $request, string $taille, string $chemin)
    {
        $tailles = (array) config('media.apercus');
        abort_unless(isset($tailles[$taille]), 404);

        $chemin = ltrim($chemin, '/');
        abort_if(str_contains($chemin, '..') || ! preg_match('#^[A-Za-z0-9_\-/]+\.(jpe?g|png|webp)$#i', $chemin), 404);

        $disque = Storage::disk(media_disk());
        $derive = 'apercus/'.$taille.'/'.preg_replace('/\.[A-Za-z0-9]+$/', '', $chemin).'.webp';

        // Déjà sur place : aucune question au stockage en ligne
        if (media_sur_place($derive)) return $this->vers($derive);

        if (! $disque->exists($derive)) {
            abort_unless($disque->exists($chemin), 404);
            try {
                $image = (new ImageManager(new Driver()))->read($disque->get($chemin));
                $image->scaleDown($tailles[$taille], $tailles[$taille]);
                $disque->put($derive, (string) $image->encode(new WebpEncoder(quality: (int) config('media.apercu_qualite', 72))));
            } catch (\Throwable $e) {
                report($e);
                return redirect()->away(media_url($chemin));    // l'original reste affiché : jamais d'image cassée
            }
        }

        // Fabriqué autrefois et resté en ligne : on le garde désormais sur le serveur
        $adaptateur = $disque->getAdapter();
        if ($adaptateur instanceof DisqueHybride) $adaptateur->rapatrier($derive);
        Cache::forever('apercu:'.$derive, true);

        return $this->vers($derive);
    }

    /** Le nom d'un aperçu découle d'un nom de fichier jamais réutilisé : la redirection peut être gardée longtemps. */
    private function vers(string $derive)
    {
        return redirect()->away(media_url($derive), 302)->header('Cache-Control', 'public, max-age=2592000');
    }
}
