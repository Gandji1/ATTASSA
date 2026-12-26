<?php
namespace App\Services;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Compte une vue par membre, par contenu et par jour, hors vues de l'auteur lui-même.
 * Sert de base aux gains créateurs : actualiser la page ne rapporte rien.
 */
class ViewCounter
{
    public function register(Model $viewable, ?User $viewer, string $type): bool
    {
        if ($viewer && $viewable->user_id === $viewer->id) {
            return false;
        }
        if (!$viewer) {
            return false;
        }

        $nouveau = DB::table('content_views')->insertOrIgnore([
            'viewable_type' => $type, 'viewable_id' => $viewable->getKey(),
            'user_id' => $viewer->id, 'view_date' => now()->toDateString(),
            'created_at' => now(),      // l'heure sert au classement du fil (« déjà vu » recule à la visite suivante)
        ]) === 1;

        if ($nouveau) {
            $viewable->increment('views_count');
        }
        return $nouveau;
    }

    /**
     * Vue d'une publication (tout type : texte, photo, vidéo, audio…).
     * Membre : une vue par jour, jamais celle de l'auteur. Visiteur sans compte : une vue par appareil (IP + navigateur) et par jour,
     * comptée à part (guest_views_count) pour ne pas entrer dans les gains des créateurs.
     */
    public function registerPost(\App\Models\Post $post, ?User $viewer, ?string $ip = null, ?string $agent = null): bool
    {
        if ($viewer) {
            return $this->register($post, $viewer, 'post');
        }
        $key = 'pv:'.$post->id.':'.sha1(($ip ?? '').'|'.($agent ?? '')).':'.now()->toDateString();
        if (! Cache::add($key, 1, 86400)) {
            return false;
        }
        $post->increment('guest_views_count');
        return true;
    }
}
