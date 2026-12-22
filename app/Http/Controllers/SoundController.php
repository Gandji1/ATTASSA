<?php

namespace App\Http\Controllers;

use App\Models\Reel;
use App\Models\Sound;
use App\Jobs\ImportSoundJob;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/** Découvrir les sons (tendance, nouveautés, favoris, recherche) et page d'un son (qui l'a créé, combien de vidéos l'utilisent, toutes ces vidéos). */
class SoundController extends Controller
{
    /** Requête des sons visibles par ce membre pour un onglet, une catégorie et une recherche (page des sons et sélecteur du studio). */
    private function listing(\App\Models\User $me, string $tab, ?string $cat, string $q)
    {
        $week = now()->subDays(7);
        // « Mes sons » montre tout ce qui m'appartient, y compris ce qui est en cours de traitement ou refusé ; le reste, uniquement ce que je peux utiliser.
        $sounds = ($tab === 'mine' ? Sound::query()->where('sounds.user_id', $me->id) : Sound::query()->usableBy($me))
            ->with(['user', 'sourceReel'])
            ->select('sounds.*')
            ->selectRaw('(select count(*) from reels where reels.sound_id = sounds.id and reels.remix_type = ? and reels.created_at >= ?) as week_count', ['sound', $week])
            ->selectRaw('(select count(*) from reels where reels.sound_id = sounds.id and reels.remix_type = ?) as uses_count', ['sound'])
            ->selectRaw('(select count(*) from sound_favorites where sound_favorites.sound_id = sounds.id) as fav_count')
            // Tendance : l'usage récent pèse le plus, puis les favoris, puis l'usage total.
            ->selectRaw('((select count(*) from reels where reels.sound_id = sounds.id and reels.remix_type = ? and reels.created_at >= ?) * 5'
                .' + (select count(*) from sound_favorites where sound_favorites.sound_id = sounds.id and sound_favorites.created_at >= ?) * 3'
                .' + (select count(*) from sound_favorites where sound_favorites.sound_id = sounds.id)'
                .' + (select count(*) from reels where reels.sound_id = sounds.id and reels.remix_type = ?)) as trend_score', ['sound', $week, $week, 'sound'])
            ->withExists(['favoritedBy as is_fav' => fn ($f) => $f->where('users.id', $me->id)]);
        if ($cat) $sounds->where('sounds.category', $cat);
        if ($q !== '') {
            $like = '%'.str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], mb_strtolower($q)).'%';
            $sounds->where(fn ($w) => $w->whereRaw('lower(sounds.title) like ?', [$like])->orWhereRaw('lower(sounds.artist) like ?', [$like]));
        }
        if ($tab === 'fav') {
            $sounds->whereIn('sounds.id', DB::table('sound_favorites')->where('user_id', $me->id)->select('sound_id'))->latest('sounds.id');
        } elseif ($tab === 'mine') {
            $sounds->latest('sounds.id');
        } elseif ($tab === 'library') {
            $sounds->where('sounds.origin', 'library')->orderByDesc('trend_score')->latest('sounds.id');
        } elseif ($tab === 'new') {
            $sounds->latest('sounds.id');
        } else {
            $sounds->orderByDesc('trend_score')->latest('sounds.id');
        }

        return $sounds;
    }

    /** Sélecteur de musique du studio de reels : les sons utilisables, en JSON (écoute directe, choix sans quitter le studio). */
    public function pick(Request $request)
    {
        $me = Auth::user();
        $tab = in_array($request->query('tab'), ['trend', 'new', 'fav', 'mine', 'library'], true) ? $request->query('tab') : 'trend';
        $items = $this->listing($me, $tab, null, trim((string) $request->query('q', '')))
            ->where('sounds.status', 'ready')->limit(30)->get()
            ->map(fn ($s) => ['id' => $s->id, 'title' => $s->title, 'artist' => $s->artist ?: $s->user?->full_name, 'duration' => (int) $s->duration,
                'url' => $s->audio_url, 'uses' => (int) $s->uses_count, 'category' => $s->category_label]);
        return response()->json(['sounds' => $items]);
    }

    public function index(Request $request)
    {
        $me = Auth::user();
        $tab = in_array($request->query('tab'), ['trend', 'new', 'fav', 'mine', 'library'], true) ? $request->query('tab') : 'trend';
        $cat = array_key_exists((string) $request->query('cat'), Sound::CATEGORIES) ? $request->query('cat') : null;
        $q = trim((string) $request->query('q', ''));

        $sounds = $this->listing($me, $tab, $cat, $q);

        $processing = $tab === 'mine' ? Sound::where('user_id', $me->id)->where('status', 'processing')->count() : 0;
        return view('sounds.index', ['sounds' => $sounds->paginate(20)->withQueryString(), 'tab' => $tab, 'q' => $q, 'cat' => $cat, 'processing' => $processing]);
    }

    /**
     * Ajoute un son du membre : un fichier audio OU vidéo (n'importe quel format que ffmpeg sait lire) ou un enregistrement fait dans le navigateur.
     * Le fichier est converti en tâche de fond ; la page suit l'avancement avec GET /sounds/{sound}/status.
     */
    public function store(Request $request)
    {
        $me = Auth::user();
        $data = $request->validate([
            // Pas de liste de formats : c'est le contenu qui décide (ffprobe), pas l'extension ni le type annoncé.
            'file'       => 'required|file|max:307200',
            'title'      => 'required|string|max:80',
            'artist'     => 'nullable|string|max:80',
            'category'   => 'nullable|in:'.implode(',', array_keys(Sound::CATEGORIES)),
            'visibility' => 'required|in:private,public',
            'rights'     => 'nullable|boolean',
            'origin'     => 'nullable|in:upload,record',
            'start'      => 'nullable|numeric|min:0|max:86400',
        ], ['file.max' => 'Ce fichier dépasse 300 Mo.', 'file.required' => 'Choisissez un fichier ou faites un enregistrement.']);
        if ($data['visibility'] === 'public' && ! $request->boolean('rights')) {
            return response()->json(['message' => 'Pour partager un son avec tout le monde, confirmez que vous avez le droit de l\'utiliser.', 'errors' => ['rights' => ['Confirmation requise.']]], 422);
        }
        if (Sound::where('user_id', $me->id)->where('origin', '!=', 'reel')->count() >= Sound::MAX_PER_USER) {
            return response()->json(['message' => 'Vous avez atteint la limite de '.Sound::MAX_PER_USER.' sons. Supprimez-en pour en ajouter.'], 422);
        }
        if (Sound::where('user_id', $me->id)->where('status', 'processing')->count() >= 5) {
            return response()->json(['message' => 'Vos sons précédents sont encore en cours de traitement. Réessayez dans un instant.'], 422);
        }

        $path = 'sounds/raw/'.date('Y/m').'/'.Str::random(40);          // sans extension : jamais servi tel quel
        Storage::disk(media_disk())->putFileAs(dirname($path), $request->file('file'), basename($path));
        $sound = Sound::create([
            'user_id' => $me->id, 'title' => trim($data['title']), 'artist' => trim((string) ($data['artist'] ?? '')) ?: null,
            'category' => $data['category'] ?? null, 'visibility' => $data['visibility'],
            'audio_path' => $path, 'duration' => 0, 'origin' => $data['origin'] ?? 'upload', 'status' => 'processing',
            'rights_confirmed_at' => $data['visibility'] === 'public' ? now() : null,
            'import_opts' => ['start' => (float) ($data['start'] ?? 0)],
        ]);
        ImportSoundJob::dispatch($sound->id);

        return response()->json(['id' => $sound->id, 'status' => $sound->fresh()->status, 'status_url' => route('sounds.status', $sound), 'show_url' => route('sounds.show', $sound)], 201);
    }

    /** Avancement du traitement d'un son du membre (sondé par la page pendant la conversion). */
    public function status(Sound $sound)
    {
        abort_unless($sound->isOwnedBy(Auth::user()), 404);
        return response()->json(['status' => $sound->status, 'error' => $sound->error, 'duration' => $sound->duration, 'audio_url' => $sound->audio_url]);
    }

    /** Modifie le titre, l'artiste, la catégorie ou la visibilité d'un son du membre. */
    public function update(Request $request, Sound $sound)
    {
        abort_unless($sound->isOwnedBy(Auth::user()) && $sound->origin !== 'library', 404);
        $data = $request->validate([
            'title' => 'sometimes|required|string|max:80', 'artist' => 'sometimes|nullable|string|max:80',
            'category' => 'sometimes|nullable|in:'.implode(',', array_keys(Sound::CATEGORIES)), 'visibility' => 'sometimes|in:private,public', 'rights' => 'nullable|boolean',
        ]);
        if (($data['visibility'] ?? null) === 'public' && $sound->visibility !== 'public') {
            if (! $request->boolean('rights') && ! $sound->rights_confirmed_at && $sound->origin !== 'reel') {
                return response()->json(['message' => 'Pour partager un son avec tout le monde, confirmez que vous avez le droit de l\'utiliser.'], 422);
            }
            if ($sound->origin !== 'reel' && ! $sound->rights_confirmed_at) $sound->rights_confirmed_at = now();
        }
        // Un son tiré d'un reel suit les réglages du reel (« Utiliser le son ») : on ne le rend pas privé ici.
        if ($sound->origin === 'reel') unset($data['visibility']);
        $sound->fill(collect($data)->only(['title', 'artist', 'category', 'visibility'])->all())->save();
        return response()->json(['ok' => true, 'title' => $sound->title, 'visibility' => $sound->visibility]);
    }

    /**
     * Supprime un son du membre. Les reels déjà publiés avec ce son gardent leur vidéo (le son y est déjà intégré).
     * Le son tiré d'un de ses reels ne se supprime pas ici : il se retire en décochant « Utiliser le son » sous le reel.
     */
    public function destroy(Request $request, Sound $sound)
    {
        abort_unless($sound->isOwnedBy(Auth::user()) && ! in_array($sound->origin, ['library', 'reel'], true), 404);
        $path = $sound->audio_path;
        $sound->delete();
        if ($path && ! preg_match('#^https?://#i', $path) && ! Sound::where('audio_path', $path)->exists()) {
            try { Storage::disk(media_disk())->delete($path); } catch (\Throwable) {}
        }
        return $request->expectsJson() ? response()->json(['ok' => true]) : redirect()->route('sounds.index', ['tab' => 'mine'])->with('success', 'Son supprimé.');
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
        abort_unless($sound->visibleTo($me), 404);
        $sound->load(['user', 'sourceReel.user'])->loadCount(['reels as uses_count' => fn ($r) => $r->where('remix_type', 'sound')]);
        $reels = Reel::visibleTo($me)->where('sound_id', $sound->id)->with(['user', 'post'])
            ->orderByRaw('CASE WHEN reels.id = ? THEN 0 ELSE 1 END', [(int) $sound->source_reel_id])->latest('reels.created_at')->paginate(18);

        return view('sounds.show', ['sound' => $sound, 'reels' => $reels, 'usable' => $sound->usableBy($me), 'favorite' => $sound->isFavoriteOf($me)]);
    }
}
