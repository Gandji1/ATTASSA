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
        // Une publication programmée n'est annoncée qu'à sa parution
        if (! $post->published_at || $post->published_at->lte(now())) {
            broadcast(new PostCreated($post))->toOthers();
            $this->announce($post);
        }
        return response()->json($this->postService->formatPost($post, $user), 201);
    }

    /** Prévient les navigateurs ouverts qu'une publication non privée vient de paraître (voir FeedUpdated). */
    public static function announce(Post $post): void
    {
        if ($post->privacy === 'only_me') return;
        $scope = match ($post->postable_type) {
            \App\Models\Group::class => 'group:'.$post->postable_id,
            \App\Models\Page::class  => 'page:'.$post->postable_id,
            default => 'user:'.$post->user_id,
        };
        try { broadcast(new \App\Events\FeedUpdated('post', $post->id, $post->user_id, $scope))->toOthers(); } catch (\Throwable $e) { report($e); }
    }

    public function show(Post $post)
    {
        if (! Auth::check()) return app(\App\Http\Controllers\VisiteurController::class)->post($post);   // lien partagé ouvert sans compte
        $viewer = Auth::user();

        // Contenu réservé aux adultes ouvert par un lien : avertissement d'abord, le contenu ensuite,
        // et seulement si la personne confirme sa majorité. Rien n'est montré avant.
        $adulte = app(\App\Services\ContenuAdulte::class);
        if ($post->is_sensitive && $post->user_id !== $viewer->id && ! $adulte->accepte($viewer)
            && Post::query()->whereKey($post->id)->visibleTo($viewer, true)->exists()) {
            return response()->view('feed.contenu-adulte', ['post' => $post])
                ->header('X-Robots-Tag', 'noindex, nofollow');
        }

        $this->authorize('view', $post);
        $full = Post::forViewer($viewer)->with(['user', 'media', 'poll.options', 'postable', 'sharedPost.user', 'sharedPost.media'])->findOrFail($post->id);
        app(\App\Services\FeedService::class)->decorateCollection(collect([$full]), $viewer);
        return view('feed.post', ['post' => $full]);
    }

    /**
     * Téléchargement d'un fichier de la publication (bouton « Télécharger »).
     * Refusé (403) quand l'auteur n'a pas autorisé le téléchargement ; l'auteur et la modération gardent l'accès.
     */
    public function download(Post $post, ?int $media = null)
    {
        $this->authorize('view', $post);
        $user = Auth::user();
        abort_unless($post->allow_download || $post->user_id === $user->id || $user->hasRole(['super-admin', 'admin', 'moderator']), 403, "L'auteur n'autorise pas le téléchargement de ce fichier.");
        $m = $post->media()->whereIn('type', ['image', 'video', 'audio'])->when($media, fn ($q) => $q->whereKey($media))->orderBy('sort_order')->first();
        abort_unless($m, 404);
        $disk = \Illuminate\Support\Facades\Storage::disk(media_disk());
        abort_unless($disk->exists($m->path), 404);
        $ext = strtolower(pathinfo($m->path, PATHINFO_EXTENSION)) ?: 'bin';
        return $disk->download($m->path, config('app.name').'-'.$post->id.'-'.$m->id.'.'.$ext);
    }

    public function update(Request $request, Post $post)
    {
        $this->authorize('update', $post);
        $data = $request->validate([
            'content'            => 'required_without_all:privacy,comments_disabled,reactions_disabled,allow_download|nullable|string|max:63206',
            'privacy'            => 'nullable|in:public,friends,only_me,custom',
            'privacy_custom'     => 'nullable|array',
            'privacy_custom.lists'    => 'nullable|array|max:30',
            'privacy_custom.lists.*'  => 'integer',
            'privacy_custom.except'   => 'nullable|array|max:30',
            'privacy_custom.except.*' => 'integer',
            'comments_disabled'  => 'nullable|boolean',
            'reactions_disabled' => 'nullable|boolean',
            'allow_download'     => 'nullable|boolean',
        ]);
        // Une publication de groupe ou de page garde la visibilité de son espace
        if ($post->postable_type !== \App\Models\User::class) {
            unset($data['privacy'], $data['privacy_custom']);
        }
        if (array_key_exists('content', $data)) $data['content'] = app(\App\Services\WordFilterService::class)->apply($data['content']);
        $contentChanged = array_key_exists('content', $data) && $data['content'] !== $post->content;
        $mentions = app(\App\Services\MentionService::class);
        $dejaMentionnes = collect($mentions->resolve($post->content, Auth::user()))->pluck('id')->all();
        $post->fill(collect($data)->only(['content', 'privacy', 'comments_disabled', 'reactions_disabled', 'allow_download'])->all());
        if ($contentChanged) $post->edited_at = now();
        $post->save();
        // La fiche créée pour les duos et collages suit aussitôt le choix de l'auteur sur le téléchargement
        if (array_key_exists('allow_download', $data)) {
            \App\Models\Reel::where('post_id', $post->id)->where('from_post', true)->update(['allow_remix' => (bool) $post->allow_download]);
        }

        if (array_key_exists('privacy', $data) || array_key_exists('privacy_custom', $data)) {
            $this->postService->syncAudience($post, Auth::user(), $data['privacy_custom'] ?? $post->privacy_custom);
        }
        if ($contentChanged) {
            $this->postService->syncHashtags($post);
            $mentions->notifyPost($post, Auth::user(), $dejaMentionnes);
        }
        return response()->json($this->postService->formatPost($post->fresh(), Auth::user()));
    }

    public function destroy(Post $post)
    {
        $this->authorize('delete', $post);
        $this->postService->releaseHashtags($post);
        $post->delete();
        return response()->json(['success' => true]);
    }

    public function react(Request $request, Post $post)
    {
        $request->validate(['type' => 'required|in:like,love,haha,wow,sad,angry,pray']);
        $this->authorize('react', $post);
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
            if ($post->user_id !== $user->id) {
                $post->user->notify(new \App\Notifications\PostReacted($post, $user, $request->type));
            }
        }

        \App\Services\Ranking\EngagementRanker::touch($post->id);
        $counts = $post->reactionCountByType();
        return response()->json(['action' => $action, 'counts' => $counts, 'total' => array_sum($counts)]);
    }

    public function share(Request $request, Post $post)
    {
        $request->validate(['message' => 'nullable|string|max:63206', 'privacy' => 'nullable|in:public,friends,only_me']);
        $user = Auth::user();
        // Le partage d'un partage porte sur la publication d'origine
        $original = ($post->shared_post_id && $post->sharedPost) ? $post->sharedPost : $post;
        $this->authorize('share', $original);

        $shared = $this->postService->sharePost($user, $original, $request->message, $request->privacy ?? $user->privacy_posts_default ?? 'public');
        $original->increment('shares_count');
        app(\App\Services\Direct\CompteursDirects::class)->signaler($original->id);
        \App\Services\Ranking\EngagementRanker::touch($original->id);
        if ($original->user_id !== $user->id) {
            $original->user->notify(new \App\Notifications\PostShared($original, $user));
        }
        app(\App\Services\MentionService::class)->notifyPost($shared, $user);
        return response()->json($this->postService->formatPost($shared->load('user', 'media'), $user), 201);
    }

    public function save(Post $post)
    {
        $this->authorize('view', $post);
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
        $this->authorize('view', $post);
        HiddenPost::firstOrCreate(['user_id' => Auth::id(), 'post_id' => $post->id]);
        return response()->json(['hidden' => true]);
    }

    public function pin(Post $post)
    {
        $this->authorize('update', $post);
        abort_unless($post->postable_type === \App\Models\User::class, 422, 'Seules les publications de votre profil peuvent être épinglées.');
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
        // Une publication enregistrée puis redevenue privée n'est plus montrée (même règle que /saved)
        $posts = $user->savedPosts()->whereHas('post', fn ($q) => $q->visibleTo($user))->with('post.user','post.media')->latest()->paginate(20);
        return view('feed.saved', compact('posts'));
    }
}
