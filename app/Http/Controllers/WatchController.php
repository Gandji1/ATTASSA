<?php
namespace App\Http\Controllers;

use App\Models\Page;
use App\Models\Post;
use App\Models\SavedVideo;
use App\Models\User;
use App\Models\VideoPlaylist;
use App\Models\WatchHistory;
use App\Services\FeedService;
use App\Services\ViewCounter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

class WatchController extends Controller
{
    /** Vidéos (type « video ») que le membre peut voir, hors publications et auteurs masqués. */
    private function videos(User $me)
    {
        return Post::visibleTo($me)->forViewer($me)->where('posts.type', 'video')
            ->whereNotIn('posts.id', fn ($q) => $q->select('post_id')->from('hidden_posts')->where('user_id', $me->id))
            ->whereNotIn('posts.user_id', fn ($q) => $q->select('muted_user_id')->from('muted_users')->where('user_id', $me->id))
            ->with(['user', 'media', 'postable']);
    }

    private function visibleIds(User $me)
    {
        return Post::visibleTo($me)->where('posts.type', 'video')->select('posts.id');
    }

    public function index(FeedService $feed)
    {
        if (! Auth::check()) return redirect()->route('visiteur.videos');
        $me = Auth::user();
        $circle = fn ($q) => $q->where('posts.user_id', $me->id)
            ->orWhereIn('posts.user_id', User::friendIdsOf($me->id))
            ->orWhereIn('posts.user_id', fn ($s) => $s->select('following_id')->from('follows')->where('follower_id', $me->id))
            ->orWhere(fn ($p) => $p->where('posts.postable_type', Page::class)->whereIn('posts.postable_id', fn ($s) => $s->select('page_id')->from('page_followers')->where('user_id', $me->id)));

        $videos = $this->videos($me)->where($circle)->orderByRaw('COALESCE(posts.published_at, posts.created_at) DESC')->paginate(18);
        $shown = $videos->getCollection()->pluck('id');
        $suggested = $this->videos($me)->whereNotIn('posts.id', $shown)->where('posts.privacy', 'public')->where('posts.user_id', '!=', $me->id)
            ->orderByDesc('posts.views_count')->limit(12)->get();

        $mapHistory = fn ($q) => $q->whereIn('watch_histories.post_id', $this->visibleIds($me));
        $history = WatchHistory::where('user_id', $me->id)->tap($mapHistory)->with('post.user', 'post.media')->latest('updated_at')->limit(24)->get();
        $resume = $history->filter(fn ($h) => ! $h->completed && $h->watched_seconds >= 5)->take(6)->values();
        $saved = SavedVideo::where('user_id', $me->id)->whereIn('post_id', $this->visibleIds($me))->with('post.user', 'post.media')->latest()->limit(24)->get();

        $playlists = VideoPlaylist::with('user')
            ->where(fn ($q) => $q->where('user_id', $me->id)
                ->orWhere(fn ($o) => $o->where('privacy', 'public')
                    ->whereNotIn('user_id', fn ($b) => $b->select('blocked_id')->from('user_blocks')->where('blocker_id', $me->id))
                    ->whereNotIn('user_id', fn ($b) => $b->select('blocker_id')->from('user_blocks')->where('blocked_id', $me->id))))
            ->orderByRaw('user_id = ? DESC', [$me->id])->latest()->limit(24)->get();

        return view('watch.index', compact('videos', 'suggested', 'history', 'resume', 'saved', 'playlists'));
    }

    /**
     * Environnement vidéo : plein écran, une vidéo par écran, on déroule et il n'y a que des vidéos.
     * On commence par celle que la personne vient de toucher, puis viennent les autres, les plus vues d'abord.
     */
    public function fil(Request $request, ?Post $post = null)
    {
        if (! Auth::check()) return redirect()->route('visiteur.videos');
        $me = Auth::user();

        if ($post) {
            abort_unless($post->type === 'video' || $post->media()->where('type', 'video')->exists(), 404);
            $this->authorize('view', $post);
            // Contenu réservé aux adultes : on passe par l'avertissement de la page de la publication
            if ($post->is_sensitive && $post->user_id !== $me->id
                && ! app(\App\Services\ContenuAdulte::class)->accepte($me)) {
                return redirect()->route('posts.show', $post);
            }
        }

        $depart = $post ? Post::forViewer($me)->with(['user', 'media', 'postable'])->find($post->id) : null;

        $suite = $this->videos($me)
            ->when($depart, fn ($q) => $q->where('posts.id', '!=', $depart->id))
            ->orderByRaw('COALESCE(posts.published_at, posts.created_at) DESC')
            ->limit(20)->get();

        $videos = $depart ? collect([$depart])->concat($suite) : $suite;
        app(FeedService::class)->decorateCollection($videos, $me);

        return view('watch.fil', ['videos' => $videos]);
    }

    public function show(Request $request, Post $post, FeedService $feed)
    {
        $me = Auth::user();
        abort_unless($post->type === 'video', 404);
        $this->authorize('view', $post);

        app(ViewCounter::class)->register($post, $me, 'post');
        $history = WatchHistory::firstOrCreate(['user_id' => $me->id, 'post_id' => $post->id]);
        $history->touch();

        $full = Post::forViewer($me)->with(['user', 'media', 'postable'])->findOrFail($post->id);
        $feed->decorateCollection(collect([$full]), $me);

        // Contexte de lecture : playlist visible → précédente / suivante
        $playlist = null; $prev = $next = null;
        if ($listId = $request->query('list')) {
            $pl = VideoPlaylist::find($listId);
            if ($pl && $pl->canBeSeenBy($me)) {
                $ids = $pl->videos()->whereIn('posts.id', $this->visibleIds($me))->pluck('posts.id')->all();
                $i = array_search($post->id, $ids, true);
                if ($i !== false) {
                    $playlist = $pl;
                    $prev = $ids[$i - 1] ?? null; $next = $ids[$i + 1] ?? null;
                }
            }
        }

        $related = $this->videos($me)->where('posts.id', '!=', $post->id)
            ->orderByRaw('(posts.user_id = ?) DESC', [$post->user_id])->orderByDesc('posts.views_count')->limit(12)->get();

        return view('watch.show', [
            'preroll' => app(\App\Services\Ads\AdService::class)->pickForVideo($me, $full, 'watch'),
            'post' => $full, 'related' => $related, 'playlist' => $playlist, 'prevId' => $prev, 'nextId' => $next,
            'saved' => SavedVideo::where(['user_id' => $me->id, 'post_id' => $post->id])->exists(),
            'resumeAt' => ($history->completed || $history->watched_seconds < 5) ? 0 : (int) $history->watched_seconds,
        ]);
    }

    /** Position de lecture (reprise) et fin de lecture. */
    public function progress(Request $request, Post $post)
    {
        abort_unless($post->type === 'video', 404);
        $this->authorize('view', $post);
        $d = $request->validate(['seconds' => 'required|integer|min:0|max:86400', 'completed' => 'nullable|boolean']);
        $completed = $request->boolean('completed');
        WatchHistory::updateOrCreate(['user_id' => Auth::id(), 'post_id' => $post->id], [
            'watched_seconds' => $completed ? 0 : $d['seconds'], 'completed' => $completed,
        ]);
        return response()->json(['ok' => true]);
    }

    public function save(Post $post)
    {
        abort_unless($post->type === 'video', 404);
        $this->authorize('view', $post);
        SavedVideo::firstOrCreate(['user_id' => Auth::id(), 'post_id' => $post->id]);
        return response()->json(['saved' => true]);
    }

    public function unsave(Post $post)
    {
        SavedVideo::where(['user_id' => Auth::id(), 'post_id' => $post->id])->delete();
        return response()->json(['saved' => false]);
    }

    public function history()
    {
        $me = Auth::user();
        $rows = WatchHistory::where('user_id', $me->id)->whereIn('post_id', $this->visibleIds($me))
            ->with('post.user', 'post.media')->latest('updated_at')->paginate(30);
        return response()->json($rows);
    }

    public function removeFromHistory(Post $post)
    {
        WatchHistory::where(['user_id' => Auth::id(), 'post_id' => $post->id])->delete();
        return response()->json(['removed' => true]);
    }

    public function clearHistory()
    {
        WatchHistory::where('user_id', Auth::id())->delete();
        return response()->json(['cleared' => true]);
    }

    // ───── Playlists ─────

    public function playlist(VideoPlaylist $playlist)
    {
        $me = Auth::user();
        abort_unless($playlist->canBeSeenBy($me), 404);
        $videos = $playlist->videos()->whereIn('posts.id', $this->visibleIds($me))->with(['user', 'media'])->get();
        $playlist->load('user', 'page');
        return view('watch.playlist', ['playlist' => $playlist, 'videos' => $videos, 'canManage' => $playlist->canBeManagedBy($me)]);
    }

    /** Mes playlists (et celles de mes pages) ; avec ?post=ID, indique lesquelles contiennent déjà la vidéo. */
    public function mine(Request $request)
    {
        $me = Auth::user();
        $managedPages = Page::where('user_id', $me->id)->orWhereIn('id', \App\Models\PageAdmin::select('page_id')->where('user_id', $me->id)->whereIn('role', ['admin', 'editor']))->pluck('id');
        $lists = VideoPlaylist::where(fn ($q) => $q->where('user_id', $me->id)->orWhereIn('page_id', $managedPages))->latest()->get(['id', 'title', 'privacy', 'videos_count']);
        $postId = (int) $request->query('post');
        $has = $postId ? DB::table('playlist_videos')->where('post_id', $postId)->whereIn('playlist_id', $lists->pluck('id'))->pluck('playlist_id')->all() : [];
        return response()->json($lists->map(fn ($l) => $l->toArray() + ['has' => in_array($l->id, $has, true)]));
    }

    public function createPlaylist(Request $request)
    {
        $me = Auth::user();
        $v = $request->validate([
            'title' => 'required|string|max:100', 'description' => 'nullable|string|max:500',
            'privacy' => 'nullable|in:public,private', 'page_id' => 'nullable|integer|exists:pages,id',
        ]);
        if (! empty($v['page_id'])) abort_unless($me->can('publish', Page::findOrFail($v['page_id'])), 403, 'Vous ne pouvez pas créer de playlist pour cette page.');
        abort_if(VideoPlaylist::where('user_id', $me->id)->count() >= 100, 422, 'Nombre maximum de playlists atteint.');
        $playlist = VideoPlaylist::create([...$v, 'privacy' => $v['privacy'] ?? 'public', 'user_id' => $me->id]);
        return response()->json($playlist, 201);
    }

    public function updatePlaylist(Request $request, VideoPlaylist $playlist)
    {
        abort_unless($playlist->canBeManagedBy(Auth::user()), 403);
        $playlist->update($request->validate(['title' => 'sometimes|required|string|max:100', 'description' => 'nullable|string|max:500', 'privacy' => 'sometimes|in:public,private']));
        return response()->json($playlist);
    }

    public function destroyPlaylist(VideoPlaylist $playlist)
    {
        abort_unless($playlist->canBeManagedBy(Auth::user()), 403);
        $playlist->delete();
        return response()->json(['deleted' => true]);
    }

    public function addToPlaylist(Request $request, VideoPlaylist $playlist)
    {
        $me = Auth::user();
        abort_unless($playlist->canBeManagedBy($me), 403);
        $request->validate(['post_id' => 'required|integer|exists:posts,id']);
        $post = Post::findOrFail($request->post_id);
        abort_unless($post->type === 'video' && $me->can('view', $post), 422, 'Cette vidéo ne peut pas être ajoutée.');

        DB::transaction(function () use ($playlist, $post) {
            $next = (int) DB::table('playlist_videos')->where('playlist_id', $playlist->id)->max('sort_order') + 1;
            $playlist->videos()->syncWithoutDetaching([$post->id => ['sort_order' => $next]]);
            $playlist->recount();
        });
        return response()->json(['added' => true, 'videos_count' => $playlist->videos_count]);
    }

    public function removeFromPlaylist(VideoPlaylist $playlist, Post $post)
    {
        abort_unless($playlist->canBeManagedBy(Auth::user()), 403);
        $playlist->videos()->detach($post->id);
        $playlist->recount();
        return response()->json(['removed' => true, 'videos_count' => $playlist->videos_count]);
    }

    /** Nouvel ordre : liste d'identifiants de vidéos (celles qui n'y figurent pas sont ignorées). */
    public function reorderPlaylist(Request $request, VideoPlaylist $playlist)
    {
        abort_unless($playlist->canBeManagedBy(Auth::user()), 403);
        $d = $request->validate(['order' => 'required|array|min:1|max:500', 'order.*' => 'integer']);
        DB::transaction(function () use ($playlist, $d) {
            $in = DB::table('playlist_videos')->where('playlist_id', $playlist->id)->pluck('post_id')->all();
            $i = 1;
            foreach (array_values(array_unique($d['order'])) as $postId) {
                if (in_array($postId, $in, true)) DB::table('playlist_videos')->where(['playlist_id' => $playlist->id, 'post_id' => $postId])->update(['sort_order' => $i++]);
            }
            // Les vidéos non citées passent à la suite, dans leur ordre actuel
            foreach (DB::table('playlist_videos')->where('playlist_id', $playlist->id)->whereNotIn('post_id', $d['order'])->orderBy('sort_order')->pluck('post_id') as $postId) {
                DB::table('playlist_videos')->where(['playlist_id' => $playlist->id, 'post_id' => $postId])->update(['sort_order' => $i++]);
            }
        });
        return response()->json(['ok' => true]);
    }
}
