<?php
namespace App\Services;
use App\Models\User;
use App\Models\Post;
use App\Models\Story;
use App\Models\Event;
use Illuminate\Pagination\LengthAwarePaginator;
use App\Services\Ranking\EngagementRanker;

class FeedService
{
    /** Identifiants de mes amis, calculés UNE fois par requête HTTP (chaque requête SQL coûte un aller-retour vers la base distante). */
    public function friendIds(User $user): \Illuminate\Support\Collection
    {
        $bag = request()->attributes; $k = 'feed.friendIds.'.$user->id;
        if (! $bag->has($k)) $bag->set($k, $user->friends()->pluck('users.id'));
        return $bag->get($k);
    }

    /** Membres que je suis (une seule fois par requête). */
    public function followingIds(User $user): \Illuminate\Support\Collection
    {
        $bag = request()->attributes; $k = 'feed.followingIds.'.$user->id;
        if (! $bag->has($k)) $bag->set($k, \Illuminate\Support\Facades\DB::table('follows')->where('follower_id', $user->id)->pluck('following_id'));
        return $bag->get($k);
    }

    /** Membres bloqués dans un sens ou dans l'autre (une seule fois par requête). */
    public function blockedIds(User $user): \Illuminate\Support\Collection
    {
        $bag = request()->attributes; $k = 'feed.blockedIds.'.$user->id;
        if (! $bag->has($k)) $bag->set($k, $user->blockedUsers()->pluck('blocked_id')->merge($user->blockedBy()->pluck('blocker_id')));
        return $bag->get($k);
    }

    /** Résultat coûteux mais non critique (suggestions, anniversaires…) gardé quelques instants par membre. */
    private function remember(string $name, User $user, int $seconds, \Closure $fn): mixed
    {
        return \Illuminate\Support\Facades\Cache::remember("feedw:{$name}:{$user->id}", $seconds, $fn);
    }

    public static function forgetStories(int $userId): void { \Illuminate\Support\Facades\Cache::forget("feedw:stories:{$userId}"); }

    /**
     * Publications candidates pour mon fil (avant classement) : visibles pour moi (règle unique Post::visibleTo), sans les comptes
     * masqués ni les publications masquées, issues de :
     *  • mes amis, mes abonnements et moi ; les pages que je suis ; les groupes dont je suis membre ;
     *  • la DÉCOUVERTE : publications publiques d'inconnus (profils, groupes publics, pages publiques) qui sont soit toutes
     *    neuves (fenêtre d'exposition de départ), soit déjà remarquées (score d'engagement).
     */
    public function candidates(User $user): \Illuminate\Database\Eloquent\Builder
    {
        $id = $user->id;
        $freshSince = now()->subHours((int) config('feed.fresh_hours', 24));
        $discoverySince = now()->subDays((int) config('feed.discovery_days', 3));
        $viralSince = now()->subDays((int) config('feed.viral_days', 30));
        return Post::visibleTo($user)->forViewer($user)
            // L'annonce épinglée par la plateforme est servie à part, toujours en première position :
            // on l'écarte du classement pour qu'elle n'apparaisse pas deux fois.
            ->where(fn ($q) => $q->whereNull('posts.attachable_type')->orWhere('posts.attachable_type', '!=', \App\Models\SystemAnnouncement::class))
            ->whereNotIn('posts.id', fn ($q) => $q->select('post_id')->from('hidden_posts')->where('user_id', $id))
            ->whereNotIn('posts.user_id', fn ($q) => $q->select('muted_user_id')->from('muted_users')->where('user_id', $id))
            ->where(function ($q) use ($id, $freshSince, $discoverySince, $viralSince) {
                $q->where(fn ($u) => $u->where('posts.postable_type', User::class)
                        ->where(fn ($w) => $w->where('posts.user_id', $id)
                            ->orWhereIn('posts.user_id', fn ($s) => $s->select('following_id')->from('follows')->where('follower_id', $id))
                            ->orWhereIn('posts.user_id', Post::friendIdsQuery($id))))
                  ->orWhere(fn ($p) => $p->where('posts.postable_type', \App\Models\Page::class)
                        ->whereIn('posts.postable_id', fn ($s) => $s->select('page_id')->from('page_followers')->where('user_id', $id)))
                  ->orWhere(fn ($g) => $g->where('posts.postable_type', \App\Models\Group::class)
                        ->whereIn('posts.postable_id', fn ($s) => $s->select('group_id')->from('group_members')->where('user_id', $id)->where('status', 'approved')))
                  // Découverte : publique (visibleTo écarte déjà groupes privés, pages non publiées, publications d'abonnés payants).
                  // Récente : neuve, remarquée ou à la une. Virale : proposée plus longtemps.
                  ->orWhere(fn ($d) => $d->where('posts.privacy', 'public')->where(fn ($choix) => $choix
                        ->where(fn ($r) => $r->whereRaw('COALESCE(posts.published_at, posts.created_at) >= ?', [$discoverySince])
                            ->where(fn ($o) => $o->where('posts.hot_score', '>=', EngagementRanker::DISCOVERY_MIN)
                                ->orWhere('posts.featured_until', '>', now())
                                ->orWhereRaw('COALESCE(posts.published_at, posts.created_at) >= ?', [$freshSince])))
                        ->orWhere(fn ($v) => $v->where('posts.hot_score', '>=', EngagementRanker::DISCOVERY_MIN)
                            ->whereRaw('COALESCE(posts.published_at, posts.created_at) >= ?', [$viralSince]))));
            });
    }

    /**
     * Fil d'actualité. $view = 'algo' (« Pour vous » : tendances et nouveautés entrelacées) ou 'chrono' (« Récent » : du plus récent au plus ancien).
     */
    public function getFeedPosts(User $user, int $page = 1, string $view = 'algo', ?string $sujet = null): \Illuminate\Contracts\Pagination\Paginator
    {
        $q = $this->candidates($user)
            ->with(['user', 'media', 'poll.options', 'postable', 'sharedPost.user', 'sharedPost.media']);
        // Fil filtré par sujet (Sport, Musique, Business…) : le sujet est choisi par l'auteur au moment de publier
        if ($sujet && isset(config('targeting.interests')[$sujet])) {
            $q->where('posts.category', $sujet);
        }
        if ($view === 'chrono') {
            $q->orderByRaw('COALESCE(posts.published_at, posts.created_at) DESC')->orderByDesc('posts.id');
        } else {
            // Ce qui est aimé, commenté, partagé, drôle ou étonnant remonte, sans jamais cacher les nouveautés
            $q->orderByRaw(EngagementRanker::rankSql($user->id, $this->circleIds($user)))->orderByDesc('posts.id');
        }
        // Le nombre de publications envoyées d'un coup est ce qui pèse le plus dans une page de fil.
        // Une page courte coûte moins de données ; la suite arrive au défilement, seulement si la personne descend.
        $parPage = $user->data_saver ? 5 : 8;
        $posts = $q->simplePaginate($parPage, ['posts.*'], 'page', $page);   // sans COUNT(*) : une requête de moins

        return $this->decorate($posts, $user);
    }

    /**
     * Publications ARRIVÉES depuis que le lecteur a chargé son fil, selon les mêmes règles de visibilité.
     * $scope : null (fil), 'group:ID' (page d'un groupe), 'user:ID' (profil).
     */
    public function freshPosts(User $user, int $afterId, ?\Carbon\Carbon $since = null, ?string $scope = null, int $limit = 10): \Illuminate\Support\Collection
    {
        if ($scope && preg_match('/^(group|user|page):(\d+)$/', $scope, $m)) {
            $q = Post::visibleTo($user)->forViewer($user)
                ->where('posts.postable_type', ['group' => \App\Models\Group::class, 'user' => User::class, 'page' => \App\Models\Page::class][$m[1]])
                ->when($m[1] === 'user', fn ($w) => $w->where('posts.user_id', (int) $m[2]), fn ($w) => $w->where('posts.postable_id', (int) $m[2]));
        } else {
            $q = $this->candidates($user);
        }
        // Nouvelle = id plus grand, ou parue (publication programmée) depuis mon dernier contrôle
        $posts = $q->where(fn ($n) => $n->where('posts.id', '>', $afterId)
                ->when($since, fn ($w) => $w->orWhereRaw('COALESCE(posts.published_at, posts.created_at) > ?', [$since])))
            ->where('posts.user_id', '!=', $user->id)
            ->with(['user', 'media', 'poll.options', 'postable', 'sharedPost.user', 'sharedPost.media'])
            ->orderByDesc('posts.id')->limit($limit)->get();
        $this->decorateCollection($posts, $user);
        $posts->each->markSeenBy($user);
        return $posts;
    }

    /** Proches (amis + abonnements) pour pondérer le classement : 60 s de cache, sans incidence sur la confidentialité (visibleTo reste la règle). */
    private function circleIds(User $user): array
    {
        return $this->remember('circle', $user, 60, fn () => $this->friendIds($user)->merge($this->followingIds($user))->unique()->values()->all());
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
    public function decorate(\Illuminate\Contracts\Pagination\Paginator $posts, User $viewer): \Illuminate\Contracts\Pagination\Paginator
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

        // Vidéos et audios de publications ordinaires : nombre de vidéos créées à partir d'elles (duos, collages, sons), pour le lien « N vidéos créées »
        $videoIds = $collection->filter(fn ($p) => $p->type !== 'reel' && ! $p->shared_post_id && $p->relationLoaded('media') && ($p->media->contains('type', 'video') || $p->media->contains('type', 'audio')))->pluck('id');
        $creations = collect();
        if ($videoIds->isNotEmpty()) {
            $originals = \App\Models\Reel::whereIn('post_id', $videoIds)->pluck('id', 'post_id');
            if ($originals->isNotEmpty()) {
                $n = \App\Models\Reel::visibleTo($viewer)->whereIn('reels.original_reel_id', $originals->values())->selectRaw('reels.original_reel_id as o, count(*) as n')->groupBy('reels.original_reel_id')->pluck('n', 'o');
                foreach ($originals as $postId => $reelId) $creations[$postId] = ['reel' => $reelId, 'n' => (int) ($n[$reelId] ?? 0)];
            }
        }

        return $collection->transform(function (Post $post) use ($visibleShared, $viewer, $creations) {
            if (isset($creations[$post->id])) { $post->creations_reel_id = $creations[$post->id]['reel']; $post->creations_count = $creations[$post->id]['n']; }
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

    /**
     * Stories actives visibles par le membre : les siennes, celles de ses amis et de ses abonnements
     * (amis/public), et TOUTES les stories publiques de la plateforme — un statut est fait pour être vu.
     * Hors blocages et hors comptes mis en sourdine.
     */
    public function getStories(User $user): \Illuminate\Support\Collection
    {
        // Les stories d'amis changent peu : 45 s de cache par membre (les siennes : invalidé à la publication)
        return $this->remember('stories', $user, 45, fn () => $this->computeStories($user));
    }

    private function computeStories(User $user): \Illuminate\Support\Collection
    {
        $friendIds  = $this->friendIds($user);
        $procheIds  = $friendIds->merge($this->followingIds($user))->unique();
        $blockedIds = $this->blockedIds($user);

        return Story::where('expires_at', '>', now())
            ->whereNotIn('user_id', $blockedIds)
            ->whereNotIn('user_id', fn ($q) => $q->select('muted_user_id')->from('muted_users')->where('user_id', $user->id))
            ->where(fn ($q) => $q->where('user_id', $user->id)
                // Mes amis et mes abonnements : leurs statuts publics et ceux réservés aux amis
                ->orWhere(fn ($q2) => $q2->whereIn('user_id', $procheIds)->whereIn('privacy', ['public', 'friends']))
                // Tout le monde : les statuts publics, même d'une personne que je ne connais pas encore
                ->orWhere('privacy', 'public'))
            // Un repartage ne contourne pas un blocage avec la personne qui a fait le statut d'origine
            ->where(fn ($q) => $q->whereNull('reshared_story_id')->orWhereDoesntHave('origine', fn ($o) => $o->whereIn('user_id', $blockedIds)))
            ->with('user', 'sharedPost.user', 'sharedPost.media', 'origine.user')
            // Au-delà de ce nombre, on garde les plus récents : le bandeau reste léger à charger.
            ->latest('id')
            ->limit((int) config('feed.stories_max', 150))
            ->get()
            ->sortBy('id')
            ->groupBy('user_id')
            ->map(fn ($stories) => [
                'user'         => ['id' => $stories->first()->user->id, 'first_name' => $stories->first()->user->first_name, 'full_name' => $stories->first()->user->full_name, 'avatar_url' => $stories->first()->user->avatar_url],
                'stories'      => $stories->values(),
                'latest_story' => $stories->last(),
                'is_me'        => $stories->first()->user_id === $user->id,
                'is_close'     => $procheIds->contains($stories->first()->user_id),
                'has_unseen'   => $stories->contains(fn ($s) => !$s->hasBeenViewedBy($user->id)),
                // Sur ma carte : combien de personnes différentes ont vu mes statuts en cours
                'vues'         => $stories->first()->user_id === $user->id
                    ? \Illuminate\Support\Facades\DB::table('story_views')->whereIn('story_id', $stories->pluck('id'))->distinct()->count('user_id') : null,
            ])
            // Mes stories d'abord, puis mes proches, puis les personnes que je ne suis pas encore ;
            // à l'intérieur de chaque groupe, celles que je n'ai pas encore vues passent devant.
            ->sortBy(fn ($g) => [$g['is_me'] ? 0 : 1, $g['is_close'] ? 0 : 1, $g['has_unseen'] ? 0 : 1])
            ->values();
    }

    public function getFriendSuggestions(User $user, int $limit = 6): \Illuminate\Support\Collection
    {
        // Suggestions : 5 min de cache par membre (aléatoire mais stable le temps de naviguer)
        return $this->remember('suggestions'.$limit, $user, 300, function () use ($user, $limit) {
            $existingIds = $this->friendIds($user)
                ->merge($user->sentFriendRequests()->pluck('receiver_id'))
                ->merge($user->receivedFriendRequests()->pluck('sender_id'))
                ->merge($user->blockedUsers()->pluck('blocked_id'))
                ->push($user->id);

            return User::whereNotIn('id', $existingIds)
                ->where('is_active', true)
                ->inRandomOrder()
                ->limit($limit)
                ->get();
        });
    }

    public function getTodayBirthdays(User $user): \Illuminate\Support\Collection
    {
        return $this->remember('birthdays'.now()->format('md'), $user, 900, fn () => User::whereIn('id', $this->friendIds($user))
            ->whereMonth('birth_date', now()->month)
            ->whereDay('birth_date', now()->day)
            ->get());
    }

    public function getUpcomingEvents(User $user, int $limit = 3): \Illuminate\Support\Collection
    {
        return $this->remember('events'.$limit, $user, 300, fn () => Event::whereIn('user_id', $this->friendIds($user))
            ->where('starts_at', '>', now())
            ->orderBy('starts_at')
            ->limit($limit)
            ->get());
    }
}
