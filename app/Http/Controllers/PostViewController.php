<?php
namespace App\Http\Controllers;

use App\Models\Post;
use App\Models\Reel;
use App\Services\ViewCounter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Compte les vues des publications (membres et visiteurs) : une vue par personne et par jour, jamais celle de l'auteur.
 * Appelé par le navigateur quand une publication est restée visible à l'écran, et à la lecture d'une vidéo / d'un audio.
 */
class PostViewController extends Controller
{
    public function store(Post $post, ViewCounter $counter, Request $request)
    {
        abort_unless($this->allowed($post), 403);
        $counted = $this->count($post, $counter, $request);
        return response()->json(['counted' => $counted, 'views' => $post->fresh()->total_views]);
    }

    /** Plusieurs publications d'un coup (le navigateur regroupe les vues toutes les quelques secondes). */
    public function batch(Request $request, ViewCounter $counter)
    {
        $ids = collect($request->input('ids', []))->filter(fn ($i) => is_numeric($i))->map(fn ($i) => (int) $i)->unique()->take(30)->values();
        $out = [];
        foreach (Post::whereIn('id', $ids)->get() as $post) {
            if (! $this->allowed($post)) continue;     // jamais le total d'une publication que la personne ne peut pas voir
            $this->count($post, $counter, $request);
            $out[$post->id] = $post->fresh()->total_views;
        }
        return response()->json(['views' => (object) $out]);
    }

    /** Seules les publications que cette personne a le droit de voir comptent (publiques pour un visiteur). */
    private function allowed(Post $post): bool
    {
        $viewer = Auth::user();
        return $viewer ? $post->canBeSeenBy($viewer) : Post::publicToAll()->whereKey($post->id)->exists();
    }

    private function count(Post $post, ViewCounter $counter, Request $request): bool
    {
        $viewer = Auth::user();
        $counted = $counter->registerPost($post, $viewer, $request->ip(), (string) $request->userAgent());
        // Un reel est aussi compté sur son propre compteur (page Reels, gains)
        if ($post->type === 'reel' && ($reel = Reel::where('post_id', $post->id)->first())) {
            $counter->register($reel, $viewer, 'reel');
        }
        return $counted;
    }
}
