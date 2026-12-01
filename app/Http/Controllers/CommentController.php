<?php
namespace App\Http\Controllers;
use App\Models\Comment;
use App\Models\Post;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class CommentController extends Controller
{
    public function store(Request $request, Post $post)
    {
        $this->authorize('view', $post);
        $validated = $request->validate([
            'content'         => 'required_without:gif_url|nullable|string|max:8000',
            'parent_id'       => 'nullable|exists:comments,id',
            'gif_url'         => 'nullable|url',
            'mentioned_users' => 'nullable|array',
        ]);
        $comment = $post->allComments()->create([
            ...$validated,
            'user_id' => Auth::id(),
        ]);
        if ($comment->parent_id) {
            Comment::find($comment->parent_id)?->increment('replies_count');
        }
        if ($post->user_id !== Auth::id()) {
            $post->user->notify(new \App\Notifications\PostCommented($post, Auth::user(), $comment));
        }
        return response()->json($comment->load('user'), 201);
    }

    public function update(Request $request, Comment $comment)
    {
        $this->authorize('update', $comment);
        $request->validate(['content' => 'required|string|max:8000']);
        $comment->update(['content' => $request->content]);
        return response()->json($comment);
    }

    public function destroy(Comment $comment)
    {
        $this->authorize('delete', $comment);
        $comment->delete();
        if ($comment->parent_id) {
            Comment::find($comment->parent_id)?->decrement('replies_count');
        }
        return response()->json(['deleted' => true]);
    }

    public function react(Request $request, Comment $comment)
    {
        $request->validate(['type' => 'required|in:like,love,haha,wow,sad,angry,pray']);
        $user     = Auth::user();
        $existing = $comment->reactions()->where('user_id', $user->id)->first();
        if ($existing) {
            $existing->type === $request->type ? $existing->delete() : $existing->update(['type' => $request->type]);
        } else {
            $comment->reactions()->create(['user_id' => $user->id, 'type' => $request->type]);
        }
        return response()->json(['counts' => $comment->reactions()->selectRaw('type,COUNT(*) as count')->groupBy('type')->pluck('count','type')]);
    }

    public function pin(Comment $comment)
    {
        $post = $comment->post;
        $this->authorize('update', $post);
        $post->allComments()->update(['is_pinned' => false]);
        $comment->update(['is_pinned' => true]);
        return response()->json(['pinned' => true]);
    }

    public function loadReplies(Comment $comment)
    {
        $replies = $comment->replies()->with('user','reactions')->latest()->get();
        return response()->json($replies);
    }
}
