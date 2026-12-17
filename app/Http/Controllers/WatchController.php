<?php
namespace App\Http\Controllers;

use App\Models\Post;
use App\Models\VideoPlaylist;
use App\Models\WatchHistory;
use App\Models\SavedVideo;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class WatchController extends Controller
{
    public function index()
    {
        $user = Auth::user();
        $friendIds = $user->friends()->pluck('users.id')->push($user->id);

        $videos = Post::where('type', 'video')
            ->whereIn('user_id', $friendIds)
            ->whereIn('privacy', ['public', 'friends'])
            ->with('user', 'media')
            ->withCount('reactions')
            ->latest()
            ->paginate(20);

        $suggested = Post::where('type', 'video')
            ->where('privacy', 'public')
            ->whereNotIn('user_id', $friendIds)
            ->with('user', 'media')
            ->orderByDesc('views_count')
            ->limit(10)
            ->get();

        $history = WatchHistory::where('user_id', $user->id)
            ->with('post.user', 'post.media')
            ->latest()
            ->limit(10)
            ->get();

        $saved = SavedVideo::where('user_id', $user->id)
            ->with('post.user', 'post.media')
            ->latest()
            ->limit(10)
            ->get();

        $playlists = VideoPlaylist::where(function($q) use ($user) {
            $q->where('user_id', $user->id)
              ->orWhere('privacy', 'public');
        })->with('user')->limit(6)->get();

        return view('watch.index', compact('videos', 'suggested', 'history', 'saved', 'playlists'));
    }

    public function show(Post $post)
    {
        abort_unless($post->type === 'video', 404);
        $this->authorize('view', $post);

        app(\App\Services\ViewCounter::class)->register($post, Auth::user(), 'post');
        WatchHistory::updateOrCreate(
            ['user_id' => Auth::id(), 'post_id' => $post->id],
            ['updated_at' => now()]
        );

        $related = Post::where('type', 'video')
            ->where('id', '!=', $post->id)
            ->where('privacy', 'public')
            ->with('user', 'media')
            ->orderByDesc('views_count')
            ->limit(10)
            ->get();

        return view('watch.show', compact('post', 'related'));
    }

    public function save(Post $post)
    {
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
        $history = WatchHistory::where('user_id', Auth::id())
            ->with('post.user', 'post.media')
            ->latest()
            ->paginate(30);
        return response()->json($history);
    }

    public function clearHistory()
    {
        WatchHistory::where('user_id', Auth::id())->delete();
        return response()->json(['cleared' => true]);
    }

    public function playlist(VideoPlaylist $playlist)
    {
        $playlist->load('videos.user', 'videos.media', 'user');
        return view('watch.playlist', compact('playlist'));
    }

    public function createPlaylist(Request $request)
    {
        $validated = $request->validate([
            'title'       => 'required|string|max:100',
            'description' => 'nullable|string|max:500',
            'privacy'     => 'in:public,private',
        ]);
        $playlist = VideoPlaylist::create([...$validated, 'user_id' => Auth::id()]);
        return response()->json($playlist, 201);
    }

    public function addToPlaylist(Request $request, VideoPlaylist $playlist)
    {
        abort_unless($playlist->user_id === Auth::id(), 403);
        $request->validate(['post_id' => 'required|exists:posts,id']);
        $playlist->videos()->syncWithoutDetaching([$request->post_id => ['sort_order' => $playlist->videos()->count() + 1]]);
        $playlist->increment('videos_count');
        return response()->json(['added' => true]);
    }
}
