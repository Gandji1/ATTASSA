<?php

namespace App\Http\Controllers;

use App\Models\Reel;
use App\Models\Sound;
use App\Services\FeedService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/** Découvrir les sons (tendance, nouveautés, favoris, recherche) et page d'un son (qui l'a créé, combien de vidéos l'utilisent, toutes ces vidéos). */
class SoundController extends Controller
{
    public function index(Request $request)
    {
        $me = Auth::user();
        $tab = in_array($request->query('tab'), ['trend', 'new', 'fav'], true) ? $request->query('tab') : 'trend';
        $q = trim((string) $request->query('q', ''));
        $week = now()->subDays(7);

        $sounds = Sound::query()->usableBy($me)->with(['user', 'sourceReel'])
            ->withCount([
                'reels as uses_count' => fn ($r) => $r->where('remix_type', 'sound'),
                'reels as week_count' => fn ($r) => $r->where('remix_type', 'sound')->where('reels.created_at', '>=', $week),
            ])
            ->withExists(['favoritedBy as is_fav' => fn ($f) => $f->where('users.id', $me->id)]);
        if ($q !== '') {
            $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], mb_strtolower($q)).'%';
            $sounds->where(fn ($w) => $w->whereRaw('lower(sounds.title) like ?', [$like])->orWhereRaw('lower(sounds.artist) like ?', [$like]));
        }
        if ($tab === 'fav') {
            $sounds->whereIn('sounds.id', DB::table('sound_favorites')->where('user_id', $me->id)->select('sound_id'))->latest('sounds.id');
        } elseif ($tab === 'new') {
            $sounds->latest('sounds.id');
        } else {
            $sounds->orderByDesc('week_count')->orderByDesc('uses_count')->latest('sounds.id');
        }

        return view('sounds.index', ['sounds' => $sounds->paginate(20)->withQueryString(), 'tab' => $tab, 'q' => $q]);
    }

    /** Ajoute ou retire un son des favoris du membre. */
    public function favorite(Sound $sound)
    {
        $me = Auth::user();
        abort_unless($sound->usableBy($me) || $sound->isFavoriteOf($me), 404);
        $sound->favoritedBy()->toggle($me->id);
        return response()->json(['favorite' => $sound->isFavoriteOf($me)]);
    }

    public function show(Sound $sound)
    {
        $me = Auth::user();
        $sound->load(['user', 'sourceReel.user'])->loadCount(['reels as uses_count' => fn ($r) => $r->where('remix_type', 'sound')]);
        $reels = Reel::visibleTo($me)->where('sound_id', $sound->id)->with(['user', 'post'])
            ->orderByRaw('CASE WHEN reels.id = ? THEN 0 ELSE 1 END', [(int) $sound->source_reel_id])->latest('reels.created_at')->paginate(18);

        return view('sounds.show', ['sound' => $sound, 'reels' => $reels, 'usable' => $sound->usableBy($me), 'favorite' => $sound->isFavoriteOf($me)]);
    }
}
