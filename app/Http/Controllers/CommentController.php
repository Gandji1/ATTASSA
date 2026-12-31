<?php
namespace App\Http\Controllers;

use App\Models\Comment;
use App\Models\Post;
use App\Models\Reel;
use App\Models\User;
use App\Services\MentionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class CommentController extends Controller
{
    private const PER_PAGE = 10;

    /** Fil des commentaires racine : épinglé d'abord, puis du plus récent au plus ancien. */
    public function index(Request $request, Post $post)
    {
        $this->authorize('view', $post);
        $viewer = Auth::user();
        $page = Comment::visibleTo($viewer, $post)->where('post_id', $post->id)->whereNull('parent_id')
            ->with('user')->withMyReaction($viewer->id)
            ->orderByDesc('is_pinned')
            // Un commentaire vif qui déclenche des réponses est mis en avant (juste après l'épinglé) : c'est ce qui fait réagir
            ->orderByRaw('(CASE WHEN comments.heat >= 0.5 AND comments.replies_count >= 1 THEN 1 ELSE 0 END) DESC')
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE);

        $vr = $this->videoReplies($page->getCollection(), $viewer);
        return response()->json([
            'data'         => $page->getCollection()->map(fn (Comment $c) => $this->format($c, $post, $viewer, $vr[$c->id] ?? null))->values(),
            'current_page' => $page->currentPage(),
            'last_page'    => $page->lastPage(),
            'total'        => $page->total(),
            'can_comment'  => $viewer->can('comment', $post),
        ]);
    }

    public function store(Request $request, Post $post)
    {
        $this->authorize('comment', $post);
        $viewer = Auth::user();
        $validated = $request->validate([
            'content'   => 'required_without_all:gif_url,sticker_id|nullable|string|max:8000',
            'sticker_id' => 'nullable|integer',
            'parent_id' => 'nullable|integer',
            'gif_url'   => 'nullable|url:https|max:500',
        ]);

        $parent = null;
        if (! empty($validated['parent_id'])) {
            $parent = Comment::where('post_id', $post->id)->find($validated['parent_id']);
            abort_unless($parent, 422, 'Le commentaire auquel vous répondez est introuvable.');
            // Deux niveaux seulement : répondre à une réponse revient à répondre au commentaire racine
            if ($parent->parent_id) $parent = Comment::findOrFail($parent->parent_id);
            abort_if(Comment::visibleTo($viewer, $post)->whereKey($parent->id)->doesntExist(), 403);
        }

        $sticker = empty($validated['sticker_id']) ? null : app(\App\Services\Autocollants::class)->pourEnvoi($viewer, (int) $validated['sticker_id']);
        $mentioned = collect(app(MentionService::class)->resolve($validated['content'] ?? null, $viewer))->pluck('id')->all();
        $contenu = app(\App\Services\WordFilterService::class)->apply($validated['content'] ?? null);
        $comment = $post->allComments()->create([
            'user_id'         => $viewer->id,
            'parent_id'       => $parent?->id,
            'content'         => $contenu,
            'heat'            => \App\Services\Ranking\CommentHeat::score($contenu),
            'gif_url'         => $sticker?->kind === 'gif' ? $sticker->url : ($validated['gif_url'] ?? null),
            'sticker_url'     => $sticker?->kind === 'sticker' ? $sticker->url : null,
            'mentioned_users' => $mentioned ?: null,
        ]);
        if ($parent) $parent->increment('replies_count');
        \App\Services\Ranking\EngagementRanker::touch($post->id);

        $this->notify($post, $comment, $viewer, $parent);

        return response()->json($this->format($comment->load('user'), $post, $viewer), 201);
    }

    /** Auteur de la publication, auteur du commentaire parent et personnes mentionnées : une notification chacun, jamais soi-même. */
    private function notify(Post $post, Comment $comment, User $viewer, ?Comment $parent): void
    {
        $done = [$viewer->id];
        if ($parent && ! in_array($parent->user_id, $done, true) && ! $viewer->isBlockedWith($parent->user)) {
            $parent->user->notify(new \App\Notifications\CommentReplied($post, $viewer, $comment));
            $done[] = $parent->user_id;
        }
        if (! in_array($post->user_id, $done, true) && ! $viewer->isBlockedWith($post->user)) {
            $post->user->notify(new \App\Notifications\PostCommented($post, $viewer, $comment));
            $done[] = $post->user_id;
        }
        app(MentionService::class)->notifyComment($comment, $post, $viewer, $done);
    }

    public function update(Request $request, Comment $comment)
    {
        $this->authorize('update', $comment);
        $request->validate(['content' => 'required|string|max:8000']);
        $contenu = app(\App\Services\WordFilterService::class)->apply($request->content);
        $comment->update(['content' => $contenu, 'heat' => \App\Services\Ranking\CommentHeat::score($contenu), 'edited_at' => now()]);
        \App\Services\Ranking\EngagementRanker::touch($comment->post_id);
        return response()->json($this->format($comment->fresh('user'), $comment->post, Auth::user()));
    }

    public function destroy(Comment $comment)
    {
        $this->authorize('delete', $comment);
        $parent = $comment->parent_id ? Comment::find($comment->parent_id) : null;
        // Supprimer un commentaire racine emporte ses réponses
        if (! $comment->parent_id) {
            Comment::where('parent_id', $comment->id)->delete();
        }
        $comment->delete();
        if ($parent && $parent->replies_count > 0) $parent->decrement('replies_count');
        return response()->json(['deleted' => true]);
    }

    public function react(Request $request, Comment $comment)
    {
        $request->validate(['type' => 'required|in:like,love,haha,wow,sad,angry,pray']);
        $user = Auth::user();
        $this->authorize('react', $comment->post);
        $existing = $comment->reactions()->where('user_id', $user->id)->first();
        if ($existing) {
            $existing->type === $request->type ? $existing->delete() : $existing->update(['type' => $request->type]);
        } else {
            $comment->reactions()->create(['user_id' => $user->id, 'type' => $request->type]);
        }
        $counts = $comment->reactions()->selectRaw('type, COUNT(*) as count')->groupBy('type')->pluck('count', 'type');
        return response()->json(['counts' => $counts, 'total' => (int) $counts->sum(), 'my_reaction' => $comment->reactions()->where('user_id', $user->id)->value('type')]);
    }

    public function pin(Comment $comment)
    {
        $post = $comment->post;
        $this->authorize('update', $post);
        abort_if($comment->parent_id, 422, 'Seuls les commentaires principaux peuvent être épinglés.');
        $post->allComments()->update(['is_pinned' => false]);
        $comment->update(['is_pinned' => true]);
        return response()->json(['pinned' => true]);
    }

    public function unpin(Comment $comment)
    {
        $this->authorize('update', $comment->post);
        $comment->update(['is_pinned' => false]);
        return response()->json(['pinned' => false]);
    }

    public function loadReplies(Comment $comment)
    {
        $post = $comment->post;
        $this->authorize('view', $post);
        $viewer = Auth::user();
        $replies = Comment::visibleTo($viewer, $post)->where('parent_id', $comment->id)
            ->with('user')->withMyReaction($viewer->id)->orderBy('id')->limit(100)->get();
        $vr = $this->videoReplies($replies, $viewer);
        return response()->json($replies->map(fn (Comment $c) => $this->format($c, $post, $viewer, $vr[$c->id] ?? null))->values());
    }

    /**
     * Réponses par vidéo (reels) aux commentaires donnés, visibles par $viewer : [id du commentaire => ['url' => dernier reel, 'count' => nombre]].
     */
    private function videoReplies($comments, User $viewer): array
    {
        $ids = $comments->pluck('id')->all();
        if (! $ids) return [];
        $out = [];
        foreach (Reel::visibleTo($viewer)->whereIn('reply_comment_id', $ids)->select('reels.id', 'reels.reply_comment_id')->orderBy('reels.id')->get() as $r) {
            $out[$r->reply_comment_id] = ['url' => route('reels.show', $r->id), 'count' => ($out[$r->reply_comment_id]['count'] ?? 0) + 1];
        }
        return $out;
    }

    /** Les commentaires d'une publication peuvent recevoir une réponse par vidéo si les commentaires sont ouverts (calculé une fois par publication). */
    private function canVideoReply(Post $post, User $viewer): bool
    {
        static $memo = [];
        return $memo[$post->id.'-'.$viewer->id] ??= $viewer->can('comment', $post);
    }

    private function format(Comment $c, Post $post, User $viewer, ?array $videoReply = null): array
    {
        $counts = $c->reactions()->selectRaw('type, COUNT(*) as count')->groupBy('type')->pluck('count', 'type');
        return [
            'id'           => $c->id,
            'parent_id'    => $c->parent_id,
            'content'      => $c->content,
            'gif_url'      => $c->gif_url,
            'sticker_url'  => $c->sticker_url,
            'is_pinned'    => (bool) $c->is_pinned,
            'is_hot'       => ! $c->parent_id && (float) $c->heat >= 0.5 && (int) $c->replies_count >= 1,
            'replies_count'=> (int) $c->replies_count,
            'created_at'   => $c->created_at?->toIso8601String(),
            'created_human'=> $c->created_at?->diffForHumans(),
            'edited'       => $c->edited_at !== null,
            'user'         => ['id' => $c->user->id, 'name' => $c->user->full_name, 'avatar' => $c->user->avatar_url, 'url' => '/'.($c->user->username ?? $c->user->id), 'verified' => (bool) $c->user->is_verified],
            'reactions'    => $counts,
            'reactions_total' => (int) $counts->sum(),
            'my_reaction'  => $c->my_reaction ?? null,
            'can_edit'     => $viewer->can('update', $c),
            'can_delete'   => $viewer->can('delete', $c),
            'can_pin'      => ! $c->parent_id && $viewer->can('update', $post),
            'can_video_reply' => $this->canVideoReply($post, $viewer) && ($c->user_id === $viewer->id || (bool) ($c->user?->reel_allow_video_reply ?? true)),
            'video_reply'  => $videoReply,
        ];
    }
}
