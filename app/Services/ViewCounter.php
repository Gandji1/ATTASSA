<?php
namespace App\Services;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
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
        ]) === 1;

        if ($nouveau) {
            $viewable->increment('views_count');
        }
        return $nouveau;
    }
}
