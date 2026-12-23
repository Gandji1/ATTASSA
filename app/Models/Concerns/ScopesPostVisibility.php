<?php

namespace App\Models\Concerns;

use App\Models\Group;
use App\Models\GroupMember;
use App\Models\Page;
use App\Models\Post;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Source unique de vérité sur « qui peut voir cette publication ».
 * Utilisée par le fil, le profil, les hashtags, la recherche, les pages, les groupes
 * et par PostPolicy : une règle corrigée ici l'est partout.
 */
trait ScopesPostVisibility
{
    /** Identifiants des amis (amitiés acceptées, dans les deux sens) sous forme de sous-requête. */
    public static function friendIdsQuery(int $userId): \Closure
    {
        return fn ($q) => $q->select('receiver_id')->from('friendships')->where('sender_id', $userId)->where('status', 'accepted')
            ->union(\Illuminate\Support\Facades\DB::table('friendships')->select('sender_id')->where('receiver_id', $userId)->where('status', 'accepted'));
    }

    /**
     * Publications que $viewer a le droit de voir.
     *
     * - programmées : invisibles avant leur date (sauf pour l'auteur) ;
     * - blocages dans les deux sens ;
     * - profil : public / amis / moi seul / personnalisé (listes d'amis) ;
     * - groupe : groupe public ou membre approuvé ;
     * - page : page publiée et non bannie, « abonnés » = abonnés de la page ;
     * - contenu réservé aux adultes : seulement l'auteur et les membres majeurs qui l'ont activé
     *   (voir App\Services\ContenuAdulte) ; jamais un visiteur sans compte.
     */
    /**
     * @param bool $adulteInclus true : on ignore la restriction « réservé aux adultes ». Réservé à la page d'une
     *                           publication ouverte par un lien direct, qui montre d'abord un avertissement.
     */
    public function scopeVisibleTo(Builder $query, User $viewer, bool $adulteInclus = false): Builder
    {
        $id = $viewer->id;
        $friends = self::friendIdsQuery($id);

        if ($viewer->hasRole(['super-admin', 'admin', 'moderator'])) {
            return $query;
        }

        return $query
            // Contenu réservé aux adultes : jamais pour qui ne l'a pas demandé, l'auteur excepté
            ->when(! $adulteInclus && ! app(\App\Services\ContenuAdulte::class)->accepte($viewer),
                fn ($q) => $q->where(fn ($w) => $w->where('posts.is_sensitive', false)->orWhere('posts.user_id', $id)))
            ->where(fn ($q) => $q->where('posts.user_id', $id)
                ->orWhere(fn ($p) => $p->whereNull('posts.published_at')->orWhere('posts.published_at', '<=', now())))
            ->whereNotIn('posts.user_id', fn ($q) => $q->select('blocked_id')->from('user_blocks')->where('blocker_id', $id))
            ->whereNotIn('posts.user_id', fn ($q) => $q->select('blocker_id')->from('user_blocks')->where('blocked_id', $id))
            ->where(function ($q) use ($id, $friends) {
                // 1) Auteur : toujours
                $q->where('posts.user_id', $id)
                // 2) Publications de profil
                ->orWhere(fn ($p) => $p->where('posts.postable_type', User::class)->where(function ($v) use ($id, $friends) {
                    $v->where('posts.privacy', 'public')
                      ->orWhere(fn ($f) => $f->where('posts.privacy', 'friends')->whereIn('posts.user_id', $friends))
                      ->orWhere(fn ($c) => $c->where('posts.privacy', 'custom')->whereIn('posts.user_id', $friends)
                            // Audience personnalisée : ni exclu, et (aucune liste d'inclusion OU membre d'une liste incluse)
                            ->whereNotExists(static::audienceExists($id, 'exclude'))
                            ->where(fn ($i) => $i->whereNotExists(static::audienceAny('include'))->orWhereExists(static::audienceExists($id, 'include'))));
                }))
                // 3) Groupes
                ->orWhere(fn ($g) => $g->where('posts.postable_type', Group::class)
                    ->whereIn('posts.postable_id', Group::query()->where('is_banned', false)
                        ->where(fn ($w) => $w->where('privacy', 'public')
                            ->orWhereIn('id', GroupMember::where('user_id', $id)->where('status', 'approved')->select('group_id')))
                        ->select('id')))
                // 4) Pages
                ->orWhere(fn ($pg) => $pg->where('posts.postable_type', Page::class)
                    ->whereIn('posts.postable_id', Page::query()->where('is_published', true)->where('is_banned', false)->select('id'))
                    ->where(fn ($w) => $w
                        // Publication réservée aux abonnés payants : abonnement actif ou équipe de la page uniquement
                        ->where(fn ($pub) => $pub->where('posts.subscribers_only', false)
                            ->orWhereIn('posts.postable_id', \App\Models\PageSubscription::where('user_id', $id)->where('status', 'active')->where('expires_at', '>', now())->select('page_id'))
                            ->orWhereIn('posts.postable_id', \App\Models\Page::where('user_id', $id)->select('id'))
                            ->orWhereIn('posts.postable_id', \App\Models\PageAdmin::where('user_id', $id)->select('page_id')))
                        ->where(fn ($vis) => $vis->where('posts.privacy', 'public')
                            ->orWhere(fn ($f) => $f->where('posts.privacy', 'page_followers')->whereIn('posts.postable_id',
                                \App\Models\PageFollower::where('user_id', $id)->select('page_id')))
                            ->orWhereIn('posts.postable_id', \App\Models\PageAdmin::where('user_id', $id)->select('page_id'))
                            ->orWhereIn('posts.postable_id', \App\Models\Page::where('user_id', $id)->select('id')))));
            });
    }

    /**
     * Publications qu'un VISITEUR sans compte peut lire : uniquement ce qui est destiné à « tout le monde ».
     * Jamais d'ami, de groupe privé, de page non publiée, de contenu réservé aux abonnés payants,
     * de publication programmée, ni d'auteur banni.
     */
    public function scopePublicToAll(Builder $query): Builder
    {
        return $query
            ->where('posts.privacy', 'public')
            ->where('posts.is_sensitive', false)   // un visiteur sans compte ne voit jamais de contenu adulte
            ->where(fn ($q) => $q->whereNull('posts.published_at')->orWhere('posts.published_at', '<=', now()))
            ->whereIn('posts.user_id', User::query()->where('is_banned', false)->select('id'))
            ->where(fn ($q) => $q
                ->where('posts.postable_type', User::class)
                ->orWhere(fn ($g) => $g->where('posts.postable_type', Group::class)
                    ->whereIn('posts.postable_id', Group::query()->where('is_banned', false)->where('privacy', 'public')->select('id')))
                ->orWhere(fn ($pg) => $pg->where('posts.postable_type', Page::class)->where('posts.subscribers_only', false)
                    ->whereIn('posts.postable_id', Page::query()->where('is_published', true)->where('is_banned', false)->select('id'))));
    }

    private static function audienceExists(int $viewerId, string $mode): \Closure
    {
        return fn ($s) => $s->select(\Illuminate\Support\Facades\DB::raw(1))->from('post_audiences as pa')
            ->join('friend_list_members as flm', 'flm.friend_list_id', '=', 'pa.friend_list_id')
            ->whereColumn('pa.post_id', 'posts.id')->where('pa.mode', $mode)->where('flm.user_id', $viewerId);
    }

    private static function audienceAny(string $mode): \Closure
    {
        return fn ($s) => $s->select(\Illuminate\Support\Facades\DB::raw(1))->from('post_audiences as pa')
            ->whereColumn('pa.post_id', 'posts.id')->where('pa.mode', $mode);
    }

    /** Résultats de visibilité déjà établis pour CETTE instance (par lecteur) : une carte de publication pose 3 questions. */
    protected array $visibilityMemo = [];

    public static function bootScopesPostVisibility(): void
    {
        // Toute modification de la publication invalide les réponses mémorisées.
        static::saved(fn ($post) => $post->visibilityMemo = []);
    }

    public function canBeSeenBy(User $viewer): bool
    {
        if (! $this->exists) {
            return false;
        }
        return $this->visibilityMemo[$viewer->getKey()]
            ??= static::query()->whereKey($this->getKey())->visibleTo($viewer)->exists();
    }

    /**
     * À n'appeler que pour une publication issue d'une requête déjà filtrée par visibleTo($viewer) :
     * évite de reposer la même question à la base pour chaque bouton de la carte.
     */
    public function markSeenBy(User $viewer): static
    {
        $this->visibilityMemo[$viewer->getKey()] = true;
        return $this;
    }
}
