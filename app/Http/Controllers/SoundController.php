<?php

namespace App\Http\Controllers;

use App\Models\Reel;
use App\Models\Sound;
use App\Services\FeedService;
use Illuminate\Support\Facades\Auth;

/** Page d'un son : qui l'a créé, combien de vidéos l'utilisent, et toutes ces vidéos. */
class SoundController extends Controller
{
    public function show(Sound $sound)
    {
        $me = Auth::user();
        $sound->load(['user', 'sourceReel.user'])->loadCount(['reels as uses_count' => fn ($r) => $r->where('remix_type', 'sound')]);
        $reels = Reel::visibleTo($me)->where('sound_id', $sound->id)->with(['user', 'post'])
            ->orderByRaw('CASE WHEN reels.id = ? THEN 0 ELSE 1 END', [(int) $sound->source_reel_id])->latest('reels.created_at')->paginate(18);

        return view('sounds.show', ['sound' => $sound, 'reels' => $reels, 'usable' => $sound->usableBy($me)]);
    }
}
