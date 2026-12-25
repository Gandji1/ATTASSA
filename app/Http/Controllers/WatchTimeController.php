<?php
namespace App\Http\Controllers;

use App\Models\Post;
use App\Services\WatchTimeService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Reçoit le temps réellement joué par le navigateur (vidéos et audios), par paquets.
 * Ouvert aux visiteurs sans compte : leur temps nourrit les statistiques, jamais la rémunération.
 */
class WatchTimeController extends Controller
{
    public function store(Request $request, WatchTimeService $service)
    {
        $data = $request->validate([
            'temps'              => 'required|array|max:20',
            'temps.*.post_id'    => 'required|integer',
            'temps.*.seconds'    => 'required|integer|min:0|max:'.WatchTimeService::MAX_PAR_ENVOI,
            'temps.*.debut'      => 'nullable|boolean',
        ]);

        $viewer = Auth::user();
        $lignes = collect($data['temps'])->keyBy('post_id');
        $posts  = Post::whereIn('id', $lignes->keys())->get();
        $compte = 0;

        foreach ($posts as $post) {
            if (! $this->visible($post, $viewer)) continue;
            $l = $lignes[$post->id];
            $compte += $service->record($post, $viewer, (int) $l['seconds'], (bool) ($l['debut'] ?? false),
                $request->ip(), (string) $request->userAgent());
        }

        return response()->json(['secondes' => $compte]);
    }

    /** Seul le temps passé sur un contenu que la personne a le droit de voir est compté. */
    private function visible(Post $post, $viewer): bool
    {
        return $viewer ? $post->canBeSeenBy($viewer) : Post::publicToAll()->whereKey($post->id)->exists();
    }
}
