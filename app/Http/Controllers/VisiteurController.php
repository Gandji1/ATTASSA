<?php

namespace App\Http\Controllers;

use App\Models\Hashtag;
use App\Models\MarketplaceListing;
use App\Models\Page;
use App\Models\Post;
use App\Models\User;
use App\Services\Ranking\EngagementRanker;
use Illuminate\Http\Request;

/**
 * Parcours d'un visiteur SANS compte (comme sur TikTok) : il découvre les publications, les annonces
 * et la recherche, mais ne voit que ce qui est destiné à « tout le monde ». Dès qu'il veut agir
 * (réagir, commenter, enregistrer, partager, acheter), la connexion lui est demandée.
 */
class VisiteurController extends Controller
{
    private const PAR_PAGE = 12;

    /** Page d'accueil d'un visiteur : les publications publiques les plus aimées et les plus récentes. */
    public function home(Request $request)
    {
        $posts = $this->posts($request->integer('page', 1));

        return view('visiteur.home', [
            'posts'    => $posts,
            'listings' => $this->listings(null, 6),
            'tags'     => Hashtag::orderByDesc('posts_count')->limit(8)->get(),
        ]);
    }

    /** Suite du défilement infini (HTML des cartes). */
    public function more(Request $request)
    {
        $posts = $this->posts(max(1, $request->integer('page', 2)), trim((string) $request->input('q')),
            $request->integer('user') ?: null, $request->boolean('videos'));
        $items = $posts->getCollection()->map(fn ($p) => ['id' => $p->id, 'html' => view('components.post-card', ['post' => $p])->render()])->values();

        return response()->json([
            'data' => $items->all(),
            'current_page' => $posts->currentPage(),
            'last_page' => $posts->hasMorePages() ? $posts->currentPage() + 1 : $posts->currentPage(),
        ])->header('Cache-Control', 'no-store');
    }

    /** Recherche par mot-clé : publications, annonces, personnes et pages publiques. */
    public function search(Request $request)
    {
        $q = mb_substr(trim((string) $request->input('q')), 0, 100);
        $posts = $q === '' ? null : $this->posts(1, $q);

        return view('visiteur.search', [
            'q'        => $q,
            'posts'    => $posts,
            'listings' => $q === '' ? collect() : $this->listings($q, 8),
            'people'   => $q === '' ? collect() : User::query()->where('is_active', true)->where('is_banned', false)
                ->where(fn ($w) => $w->whereLike('first_name', '%'.addcslashes($q, '%_\\').'%')
                    ->orWhereLike('last_name', '%'.addcslashes($q, '%_\\').'%')
                    ->orWhereLike('username', '%'.addcslashes($q, '%_\\').'%'))
                ->limit(8)->get(),
            'pages'    => $q === '' ? collect() : Page::where('is_published', true)->where('is_banned', false)
                ->whereLike('name', '%'.addcslashes($q, '%_\\').'%')->limit(6)->get(),
        ]);
    }

    /** Vidéos publiques (équivalent visiteur de Reels / Watch). */
    public function videos(Request $request)
    {
        return view('visiteur.videos', ['posts' => $this->posts($request->integer('page', 1), '', null, true)]);
    }

    /**
     * Profil vu par un visiteur : identité et publications « tout le monde » seulement.
     * Si le profil est réservé aux amis ou privé, seule la carte de visite est montrée.
     */
    public function profile(User $profile)
    {
        abort_if(! $profile->is_active || $profile->is_banned, 404);
        $ouvert = ($profile->privacy_profile ?? 'public') === 'public';

        return view('visiteur.profile', [
            'profile' => $profile,
            'ouvert'  => $ouvert,
            'posts'   => $ouvert ? $this->posts(1, '', $profile->id) : null,
            'amis'    => $ouvert ? \App\Models\Friendship::where('status', 'accepted')
                ->where(fn ($w) => $w->where('sender_id', $profile->id)->orWhere('receiver_id', $profile->id))->count() : null,
        ]);
    }

    /** Annonces Marketplace visibles sans compte. */
    public function marketplace(Request $request)
    {
        $q = mb_substr(trim((string) $request->input('q')), 0, 100);
        $category = $request->input('category');
        $query = $this->listingsQuery($q ?: null)
            ->when($category && array_key_exists($category, MarketplaceController::CATEGORIES), fn ($w) => $w->where('category', $category));

        return view('visiteur.marketplace', [
            'listings'   => $query->paginate(24)->withQueryString(),
            'categories' => MarketplaceController::CATEGORIES,
            'q' => $q, 'category' => $category,
        ]);
    }

    /** Publications publiques, classées par engagement (récentes d'abord à égalité). */
    private function posts(int $page, string $q = '', ?int $userId = null, bool $videos = false)
    {
        $query = Post::publicToAll()
            ->select('posts.*')->withCount(['reactions', 'allComments'])
            ->with(['user', 'media', 'poll.options', 'postable', 'sharedPost.user', 'sharedPost.media'])
            ->when($userId, fn ($w) => $w->where('posts.user_id', $userId)->where('posts.postable_type', User::class))
            ->when($videos, fn ($w) => $w->whereHas('media', fn ($m) => $m->where('type', 'video')))
            ->when($q !== '', fn ($w) => $w->whereLike('posts.content', '%'.addcslashes($q, '%_\\').'%'))
            ->when($q === '' && ! $userId, fn ($w) => $w->where(fn ($t) => $t->where('posts.published_at', '>=', now()->subDays(30))
                ->orWhere(fn ($u) => $u->whereNull('posts.published_at')->where('posts.created_at', '>=', now()->subDays(30)))));

        $query = ($q === '' && ! $userId)
            ? $query->orderByRaw(EngagementRanker::rankSql(0, []).' DESC')->orderByDesc('posts.id')
            : $query->orderByRaw('COALESCE(posts.published_at, posts.created_at) DESC')->orderByDesc('posts.id');

        $posts = $query->simplePaginate(self::PAR_PAGE, ['posts.*'], 'page', $page);
        $posts->getCollection()->transform(function (Post $post) {
            $post->comments_count = $post->all_comments_count ?? $post->comments_count;
            if ($post->shared_post_id && $post->relationLoaded('sharedPost') && $post->sharedPost && $post->sharedPost->privacy !== 'public') {
                $post->setRelation('sharedPost', null);
                $post->shared_unavailable = true;
            }
            return $post;
        });

        return $posts;
    }

    private function listingsQuery(?string $q)
    {
        return MarketplaceListing::query()->with('images', 'seller')
            ->whereIn('marketplace_listings.status', ['active', 'reserved'])
            ->whereNull('marketplace_listings.group_id')
            ->whereIn('marketplace_listings.user_id', User::query()->where('is_banned', false)->select('id'))
            ->when($q, fn ($w) => $w->where(fn ($s) => $s->whereLike('title', '%'.addcslashes($q, '%_\\').'%')
                ->orWhereLike('description', '%'.addcslashes($q, '%_\\').'%')))
            ->orderByRaw(MarketplaceController::relevanceSql().' DESC')->orderByDesc('marketplace_listings.id');
    }

    private function listings(?string $q, int $limit)
    {
        return $this->listingsQuery($q)->limit($limit)->get();
    }
}
