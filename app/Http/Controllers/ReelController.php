<?php
namespace App\Http\Controllers;

use App\Models\Post;
use App\Models\Reel;
use App\Models\User;
use App\Notifications\ReelRemixed;
use App\Services\FeedService;
use App\Services\PostService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class ReelController extends Controller
{
    /** Fil des reels visibles par le membre (confidentialité, blocages, comptes masqués), le plus récent d'abord. */
    public function index(Request $request, FeedService $feed)
    {
        $me = Auth::user();
        $tab = in_array($request->query('tab'), ['friends', 'mine'], true) ? $request->query('tab') : 'all';

        $q = Reel::visibleTo($me)->with(['user', 'originalReel.user', 'post' => fn ($p) => $p->forViewer($me)->with(['user', 'media', 'postable'])])
            ->withCount('remixes');
        if ($tab === 'mine') $q->where('reels.user_id', $me->id);
        else {
            $q->whereNotIn('reels.post_id', fn ($h) => $h->select('post_id')->from('hidden_posts')->where('user_id', $me->id))
              ->whereNotIn('reels.user_id', fn ($m) => $m->select('muted_user_id')->from('muted_users')->where('user_id', $me->id));
            if ($tab === 'friends') $q->whereIn('reels.user_id', User::friendIdsOf($me->id));
        }
        if ($tab === 'all') {
            // « Pour vous » : les reels les plus aimés/commentés/qui étonnent remontent, le temps les fait redescendre
            $age = \App\Support\Sql::ageHours('reels.created_at');
            $q->orderByRaw('(((SELECT p.hot_score FROM posts p WHERE p.id = reels.post_id) + 1) / POWER(GREATEST('.$age.', 0) + 2, 1.5)) DESC')->orderByDesc('reels.id');
        } else {
            $q->latest('reels.created_at');
        }
        $reels = $q->paginate(8)->withQueryString();
        $feed->decorateCollection($reels->getCollection()->pluck('post')->filter(), $me);

        // Une annonce vidéo s'intercale entre deux reels, seulement quand la page contient des reels populaires
        $ads = app(\App\Services\Ads\AdService::class);
        $sponsored = $tab === 'all' && $reels->getCollection()->contains(fn ($r) => $r->post && $ads->isPopularVideo($r->post))
            ? $ads->pickForVideo($me, null, 'reel') : null;

        return view('reels.index', ['reels' => $reels, 'tab' => $tab, 'sponsored' => $sponsored]);
    }

    public function show(Reel $reel, FeedService $feed)
    {
        $me = Auth::user();
        abort_unless($reel->post && $me->can('view', $reel->post), 404);
        $reel->load(['user', 'originalReel.user', 'post' => fn ($p) => $p->forViewer($me)->with(['user', 'media', 'postable'])])->loadCount('remixes');
        abort_unless($reel->post, 404); // masquée par le membre
        $feed->decorateCollection(collect([$reel->post]), $me);
        $remixes = Reel::visibleTo($me)->where('original_reel_id', $reel->id)->with('user')->latest()->limit(12)->get();

        return view('reels.show', compact('reel', 'remixes'));
    }

    public function create(Request $request)
    {
        $remixOf = null;
        if ($id = $request->query('remix')) {
            $remixOf = Reel::visibleTo(Auth::user())->with('user')->find($id);
            abort_unless($remixOf && $remixOf->allow_remix, 404);
        }
        return view('reels.create', ['remixOf' => $remixOf]);
    }

    /** Publication d'un reel : publication + média + reel, ensemble. */
    public function store(Request $request, PostService $posts)
    {
        $me = Auth::user();
        $data = $request->validate([
            'video'            => 'required|file|mimes:mp4,mov,webm|max:204800', // 200 Mo
            'thumbnail'        => 'nullable|image|max:2048',
            'content'          => 'nullable|string|max:2000',
            'audio_name'       => 'nullable|string|max:255',
            'audio_artist'     => 'nullable|string|max:255',
            'duration'         => 'required|integer|min:1|max:180',     // 3 minutes maximum
            'privacy'          => 'nullable|in:public,friends,only_me',
            'allow_remix'      => 'nullable|boolean',
            'allow_download'   => 'nullable|boolean',
            'trim_start'       => 'nullable|numeric|min:0|max:86400',
            'trim_end'         => 'nullable|numeric|gt:trim_start|max:86400',
            'original_reel_id' => 'nullable|integer|exists:reels,id',
        ]);

        $original = null;
        if (! empty($data['original_reel_id'])) {
            $original = Reel::visibleTo($me)->find($data['original_reel_id']);
            abort_unless($original && $original->allow_remix, 422, 'Ce reel ne peut pas être remixé.');
        }

        $reel = DB::transaction(function () use ($data, $request, $me, $posts, $original) {
            $post = $posts->create($me, [
                'content' => $data['content'] ?? null,
                'privacy' => $data['privacy'] ?? 'public',
                'allow_download' => $request->boolean('allow_download', true),
                'trim_start' => $data['trim_start'] ?? null, 'trim_end' => $data['trim_end'] ?? null,
            ], [$request->file('video')]);
            $post->update(['type' => 'reel']);

            $thumb = $request->hasFile('thumbnail') ? app(\App\Services\ImageProcessor::class)->storePath($request->file('thumbnail'), 'reels/thumbs/' . date('Y/m'), 'thumb') : null;
            $media = $post->media->first();
            $media?->update(['duration' => $data['duration'], 'thumbnail' => $thumb]);

            return Reel::create([
                'user_id' => $me->id, 'post_id' => $post->id, 'video_path' => $media->path, 'thumbnail' => $thumb,
                'duration' => $data['duration'], 'audio_name' => $data['audio_name'] ?? null, 'audio_artist' => $data['audio_artist'] ?? null,
                'original_reel_id' => $original?->id, 'allow_remix' => $request->boolean('allow_remix', true),
            ]);
        });

        if ($original && $original->user_id !== $me->id) $original->user->notify(new ReelRemixed($reel, $me));
        return response()->json(['reel_id' => $reel->id, 'url' => route('reels.show', $reel)], 201);
    }

    /** L'auteur autorise ou non les remix de son reel. */
    public function update(Request $request, Reel $reel)
    {
        abort_unless($reel->user_id === Auth::id(), 403);
        $data = $request->validate(['allow_remix' => 'required|boolean']);
        $reel->update(['allow_remix' => $data['allow_remix']]);
        return response()->json(['allow_remix' => $reel->allow_remix]);
    }

    /** Compteur de vues (compatibilité) : même règle que /posts/{post}/view. */
    public function view(Reel $reel)
    {
        abort_unless($reel->post && Auth::user()->can('view', $reel->post), 404);
        app(\App\Services\ViewCounter::class)->register($reel, Auth::user(), 'reel');
        return response()->json(['views_count' => $reel->fresh()->views_count]);
    }

    public function destroy(Reel $reel)
    {
        $me = Auth::user();
        abort_unless($reel->post ? $me->can('delete', $reel->post) : $reel->user_id === $me->id, 403);
        DB::transaction(function () use ($reel) {
            $post = $reel->post;
            $reel->delete();            // les remix gardent leur vidéo : original_reel_id passe à NULL
            $post?->delete();
        });
        foreach (array_filter([$reel->video_path, $reel->thumbnail]) as $path) {
            if (! str_starts_with($path, 'http')) Storage::disk(media_disk())->delete($path);
        }
        return response()->json(['deleted' => true]);
    }
}
