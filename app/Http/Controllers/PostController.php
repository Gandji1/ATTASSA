<?php
namespace App\Http\Controllers;

use App\Http\Requests\Post\CreatePostRequest;
use App\Models\Post;
use App\Models\Reaction;
use App\Models\SavedPost;
use App\Models\HiddenPost;
use App\Services\PostService;
use App\Services\MediaService;
use App\Events\PostCreated;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class PostController extends Controller
{
    public function __construct(
        private PostService  $postService,
        private MediaService $mediaService,
    ) {}

    public function store(CreatePostRequest $request)
    {
        $user = Auth::user();
        $post = $this->postService->create($user, $request->validated(), $request->file('attachments', []));
        broadcast(new PostCreated($post))->toOthers();
        return response()->json($this->postService->formatPost($post, $user), 201);
    }

    public function show(Post $post)
    {
        $this->authorize('view', $post);
        return view('feed.post', ['post' => $this->postService->formatPost($post, Auth::user())]);
    }

    public function update(Request $request, Post $post)
    {
        $this->authorize('update', $post);
        $request->validate(['content' => 'required|string|max:63206', 'privacy' => 'in:public,friends,only_me']);
        $post->update($request->only(['content','privacy']));
        return response()->json($this->postService->formatPost($post->fresh(), Auth::user()));
    }

    public function destroy(Post $post)
    {
        $this->authorize('delete', $post);
        $post->delete();
        return response()->json(['success' => true]);
    }

    public function react(Request $request, Post $post)
    {
        $request->validate(['type' => 'required|in:like,love,haha,wow,sad,angry,pray']);
        $user = Auth::user();
        $existing = $post->reactions()->where('user_id', $user->id)->first();

        if ($existing) {
            if ($existing->type === $request->type) {
                $existing->delete();
                $action = 'removed';
            } else {
                $existing->update(['type' => $request->type]);
                $action = 'updated';
            }
        } else {
            $post->reactions()->create(['user_id' => $user->id, 'type' => $request->type]);
            $action = 'added';
            // Notifier le propriétaire
            if ($post->user_id !== $user->id) {
                $post->user->notify(new \App\Notifications\PostReacted($post, $user, $request->type));
            }
        }

        return response()->json([
            'action' => $action,
            'counts' => $post->reactionCountByType(),
            'total'  => $post->reactions()->count(),
        ]);
    }

    public function share(Request $request, Post $post)
    {
        $request->validate(['message' => 'nullable|string|max:63206', 'privacy' => 'in:public,friends,only_me']);
        $this->authorize('view', $post);
        $user = Auth::user();
        $shared = $this->postService->sharePost($user, $post, $request->message, $request->privacy ?? 'friends');
        $post->increment('shares_count');
        return response()->json($this->postService->formatPost($shared, $user), 201);
    }

    public function save(Post $post)
    {
        $user = Auth::user();
        $saved = SavedPost::firstOrCreate(['user_id' => $user->id, 'post_id' => $post->id]);
        return response()->json(['saved' => $saved->wasRecentlyCreated]);
    }

    public function unsave(Post $post)
    {
        SavedPost::where(['user_id' => Auth::id(), 'post_id' => $post->id])->delete();
        return response()->json(['saved' => false]);
    }

    public function hide(Post $post)
    {
        HiddenPost::firstOrCreate(['user_id' => Auth::id(), 'post_id' => $post->id]);
        return response()->json(['hidden' => true]);
    }

    public function pin(Post $post)
    {
        $this->authorize('update', $post);
        Post::where('user_id', Auth::id())->where('is_pinned', true)->update(['is_pinned' => false]);
        $post->update(['is_pinned' => true]);
        return response()->json(['pinned' => true]);
    }

    public function unpin(Post $post)
    {
        $this->authorize('update', $post);
        $post->update(['is_pinned' => false]);
        return response()->json(['pinned' => false]);
    }

    public function saved(Request $request)
    {
        $user = Auth::user();
        $posts = $user->savedPosts()->with('post.user','post.media')->latest()->paginate(20);
        return view('feed.saved', compact('posts'));
    }
}
