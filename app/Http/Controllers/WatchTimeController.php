<?php
namespace App\Http\Controllers;

use App\Models\Live;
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
            'temps.*.post_id'    => 'required_without:temps.*.live_id|integer',
            'temps.*.live_id'    => 'nullable|integer',   // rediffusion d'un live
            'temps.*.seconds'    => 'required|integer|min:0|max:'.WatchTimeService::MAX_PAR_ENVOI,
            'temps.*.debut'      => 'nullable|boolean',
        ]);

        $viewer = Auth::user();
        $recus  = collect($data['temps']);
        $posts  = $recus->whereNotNull('post_id')->keyBy('post_id');
        $lives  = $recus->whereNotNull('live_id')->keyBy('live_id');
        $compte = 0;

        foreach (Post::whereIn('id', $posts->keys())->get() as $post) {
            if (! $this->visible($post, $viewer)) continue;
            $l = $posts[$post->id];
            $compte += $service->record($post, $viewer, (int) $l['seconds'], (bool) ($l['debut'] ?? false),
                $request->ip(), (string) $request->userAgent());
        }
        foreach (Live::whereIn('id', $lives->keys())->get() as $live) {
            if (! $live->replayVisibleTo($viewer)) continue;
            $l = $lives[$live->id];
            $compte += $service->recordLive($live, $viewer, (int) $l['seconds'], (bool) ($l['debut'] ?? false),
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
