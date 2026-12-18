<?php
namespace App\Services;
use App\Models\User;
use App\Models\Post;
use App\Models\Story;
use App\Models\Event;
use Illuminate\Pagination\LengthAwarePaginator;

class FeedService
{
    /**
     * Fil d'actualité : publications visibles (règle unique Post::visibleTo) de mes amis et abonnements,
     * des pages que je suis et des groupes dont je suis membre ; sans les comptes masqués ni les posts masqués.
     */
    public function getFeedPosts(User $user, int $page = 1): LengthAwarePaginator
    {
        $id = $user->id;
        $posts = Post::visibleTo($user)->forViewer($user)
            ->whereNotIn('posts.id', fn ($q) => $q->select('post_id')->from('hidden_posts')->where('user_id', $id))
            ->whereNotIn('posts.user_id', fn ($q) => $q->select('muted_user_id')->from('muted_users')->where('user_id', $id))
            ->where(function ($q) use ($id) {
                $q->where(fn ($u) => $u->where('posts.postable_type', User::class)
                        ->where(fn ($w) => $w->where('posts.user_id', $id)
                            ->orWhereIn('posts.user_id', fn ($s) => $s->select('following_id')->from('follows')->where('follower_id', $id))
                            ->orWhereIn('posts.user_id', Post::friendIdsQuery($id))))
                  ->orWhere(fn ($p) => $p->where('posts.postable_type', \App\Models\Page::class)
                        ->whereIn('posts.postable_id', fn ($s) => $s->select('page_id')->from('page_followers')->where('user_id', $id)))
                  ->orWhere(fn ($g) => $g->where('posts.postable_type', \App\Models\Group::class)
                        ->whereIn('posts.postable_id', fn ($s) => $s->select('group_id')->from('group_members')->where('user_id', $id)->where('status', 'approved')));
            })
            ->with(['user', 'media', 'poll.options', 'postable', 'sharedPost.user', 'sharedPost.media'])
            ->orderByRaw('COALESCE(posts.published_at, posts.created_at) DESC')
            ->orderByDesc('posts.id')
            ->paginate(15, ['posts.*'], 'page', $page);

        return $this->decorate($posts, $user);
    }

    public function getChronologicalFeed(User $user): LengthAwarePaginator
    {
        $posts = Post::visibleTo($user)->forViewer($user)
            ->where(fn ($q) => $q->where('posts.user_id', $user->id)->orWhereIn('posts.user_id', Post::friendIdsQuery($user->id)))
            ->where('posts.postable_type', User::class)
            ->with('user', 'media')->orderByRaw('COALESCE(posts.published_at, posts.created_at) DESC')->paginate(15);

        return $this->decorate($posts, $user);
    }

    /**
     * Prépare les cartes : compteurs (une seule requête), ma réaction, et masque l'original d'un partage
     * que le lecteur n'a pas le droit de voir.
     */
    public function decorate(LengthAwarePaginator $posts, User $viewer): LengthAwarePaginator
    {
        // Ces publications viennent toutes d'une requête Post::visibleTo($viewer) (fil, profil, page).
        $posts->getCollection()->each->markSeenBy($viewer);
        $this->decorateCollection($posts->getCollection(), $viewer);
        return $posts;
    }

    /** Même préparation pour une collection quelconque (page d'une publication, hashtags, recherche…). */
    public function decorateCollection(\Illuminate\Support\Collection $collection, User $viewer): \Illuminate\Support\Collection
    {
        $sharedIds  = $collection->pluck('shared_post_id')->filter()->unique()->values();
        $visibleShared = $sharedIds->isEmpty() ? collect() : Post::visibleTo($viewer)->whereIn('posts.id', $sharedIds)->pluck('posts.id');

        return $collection->transform(function (Post $post) use ($visibleShared, $viewer) {
            $post->comments_count = $post->all_comments_count ?? $post->comments_count;
            if ($post->shared_post_id && ! $visibleShared->contains($post->shared_post_id)) {
                $post->setRelation('sharedPost', null);
                $post->shared_unavailable = true;
            } elseif ($post->shared_post_id && $post->relationLoaded('sharedPost') && $post->sharedPost) {
                $post->sharedPost->markSeenBy($viewer);
            }
            return $post;
        });
    }

    /** Stories actives visibles par le membre : les siennes, celles de ses amis (privacy amis/public), hors blocages. */
    public function getStories(User $user): \Illuminate\Support\Collection
    {
        $friendIds  = $user->friends()->pluck('users.id');
        $blockedIds = $user->blockedUsers()->pluck('blocked_id')->merge($user->blockedBy()->pluck('blocker_id'));

        return Story::where('expires_at', '>', now())
            ->whereNotIn('user_id', $blockedIds)
            ->where(fn ($q) => $q->where('user_id', $user->id)
                ->orWhere(fn ($q2) => $q2->whereIn('user_id', $friendIds)->whereIn('privacy', ['public', 'friends'])))
            ->with('user')
            ->oldest()
            ->get()
            ->groupBy('user_id')
            ->map(fn ($stories) => [
                'user'         => ['id' => $stories->first()->user->id, 'first_name' => $stories->first()->user->first_name, 'full_name' => $stories->first()->user->full_name, 'avatar_url' => $stories->first()->user->avatar_url],
                'stories'      => $stories->values(),
                'latest_story' => $stories->last(),
                'is_me'        => $stories->first()->user_id === $user->id,
                'has_unseen'   => $stories->contains(fn ($s) => !$s->hasBeenViewedBy($user->id)),
            ])
            // Mes stories d'abord, puis celles que je n'ai pas encore vues.
            ->sortBy(fn ($g) => [$g['is_me'] ? 0 : 1, $g['has_unseen'] ? 0 : 1])
            ->values();
    }

    public function getFriendSuggestions(User $user, int $limit = 6): \Illuminate\Support\Collection
    {
        $existingIds = $user->friends()->pluck('users.id')
            ->merge($user->sentFriendRequests()->pluck('receiver_id'))
            ->merge($user->receivedFriendRequests()->pluck('sender_id'))
            ->merge($user->blockedUsers()->pluck('blocked_id'))
            ->push($user->id);

        return User::whereNotIn('id', $existingIds)
            ->where('is_active', true)
            ->inRandomOrder()
            ->limit($limit)
            ->get();
    }

    public function getTodayBirthdays(User $user): \Illuminate\Support\Collection
    {
        $friendIds = $user->friends()->pluck('users.id');
        return User::whereIn('id', $friendIds)
            ->whereMonth('birth_date', now()->month)
            ->whereDay('birth_date', now()->day)
            ->get();
    }

    public function getUpcomingEvents(User $user, int $limit = 3): \Illuminate\Support\Collection
    {
        $friendIds = $user->friends()->pluck('users.id');
        return Event::whereIn('user_id', $friendIds)
            ->where('starts_at', '>', now())
            ->orderBy('starts_at')
            ->limit($limit)
            ->get();
    }
}
