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
            // Annonce de la plateforme épinglée : les visiteurs la voient aussi, en premier
            'epingle'  => app(\App\Services\AnnouncementFeedService::class)->pinned(),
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
            // L'annonce épinglée est servie à part, en tête : elle ne doit pas réapparaître dans la liste
            ->where(fn ($w) => $w->whereNull('posts.attachable_type')->orWhere('posts.attachable_type', '!=', \App\Models\SystemAnnouncement::class))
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

    // ─── Liens partagés : tout s'ouvre sans compte, la connexion n'est demandée qu'à l'interaction ───

    /** Une publication « tout le monde » : la carte complète (vidéo, photos, sondage…), les actions invitent à se connecter. */
    public function post(Post $post)
    {
        $full = Post::publicToAll()->select('posts.*')->withCount(['reactions', 'allComments'])
            ->with(['user', 'media', 'poll.options', 'postable', 'sharedPost.user', 'sharedPost.media'])->findOrFail($post->id);
        $full->comments_count = $full->all_comments_count ?? $full->comments_count;
        if ($full->shared_post_id && $full->sharedPost && $full->sharedPost->privacy !== 'public') {
            $full->setRelation('sharedPost', null);
            $full->shared_unavailable = true;
        }
        $share = app(\App\Services\SocialShare::class);

        return view('visiteur.post', ['post' => $full, 'share' => $share]);
    }

    /** Un reel : c'est la page de sa publication (vidéo en lecture, connexion demandée pour réagir). */
    public function reel(\App\Models\Reel $reel)
    {
        abort_unless($reel->post_id, 404);
        return redirect()->route('posts.show', $reel->post_id);
    }

    /** Une annonce en ligne (hors groupe) : photos, prix, vendeur ; acheter, contacter ou négocier demande un compte. */
    public function listing(MarketplaceListing $listing)
    {
        $l = $this->listingsQuery(null)->whereKey($listing->id)->firstOrFail();
        $images = $l->images->map(fn ($i) => $i->thumbnail_url ?? $i->url ?? null)->filter()->values()->all();

        return view('visiteur.fiche', [
            'titre'  => $l->title,
            'image'  => $images[0] ?? null, 'galerie' => array_slice($images, 1, 5),
            'badges' => array_filter([number_format((float) $l->price, 0, ',', ' ').' '.($l->currency ?: 'XOF'), $l->price_negotiable ? 'Prix négociable' : null, $l->status === 'reserved' ? 'Réservé' : null]),
            'infos'  => array_filter([$l->location_name ? '📍 '.$l->location_name : null, 'Vendu par '.($l->seller?->full_name ?? 'un membre')]),
            'texte'  => $l->description,
            'actions' => [['Acheter / Contacter le vendeur', 'acheter ou contacter le vendeur'], ['Faire une offre', 'faire une offre']],
            'retour' => ['Toutes les annonces', route('visiteur.marketplace')],
            'og'     => ['type' => 'product', 'lien' => route('marketplace.show', $l), 'image' => app(\App\Services\SocialShare::class)->imageUrl($l)],
        ]);
    }

    /** Événements publics à venir. */
    public function events()
    {
        $items = \App\Models\Event::public()->where('is_cancelled', false)->where('starts_at', '>', now()->subHours(3))->orderBy('starts_at')->limit(40)->get()
            ->map(fn ($e) => ['url' => route('events.show', $e), 'titre' => $e->title, 'image' => $e->cover_url, 'sous' => $e->starts_at->translatedFormat('d M Y · H:i').($e->location_name ? ' · '.$e->location_name : '')]);

        return view('visiteur.liste', ['titre' => 'Événements', 'description' => 'Les événements publics à venir.', 'items' => $items, 'vide' => 'Aucun événement public à venir pour le moment.']);
    }

    public function event(\App\Models\Event $event)
    {
        abort_unless($event->privacy === 'public' && $event->organizer && ! $event->organizer->is_banned, 404);

        return view('visiteur.fiche', [
            'titre'  => $event->title, 'image' => $event->cover_url, 'galerie' => [],
            'badges' => array_filter([$event->is_cancelled ? 'Annulé' : null, $event->is_paid ? 'Payant' : 'Gratuit', $event->going_count.' participants']),
            'infos'  => array_filter(['🗓 '.$event->starts_at->translatedFormat('l d F Y · H:i'), $event->location_name ? '📍 '.$event->location_name : null, $event->online_link ? '💻 En ligne' : null, 'Organisé par '.$event->organizer->full_name]),
            'texte'  => $event->description,
            'actions' => [['Je participe', 'participer à cet événement'], ['Ça m\'intéresse', 'vous intéresser à cet événement']],
            'retour' => ['Tous les événements', route('events.index')],
            'og'     => ['type' => 'website', 'lien' => route('events.show', $event), 'image' => $event->cover_url],
        ]);
    }

    /** Offres d'emploi ouvertes. */
    public function jobs()
    {
        $items = \App\Models\Job::open()->whereIn('jobs_postings.page_id', Page::where('is_published', true)->where('is_banned', false)->select('id'))
            ->with('page')->latest('jobs_postings.id')->limit(40)->get()
            ->map(fn ($j) => ['url' => route('jobs.show', $j), 'titre' => $j->title, 'image' => $j->page?->avatar_url, 'sous' => trim(($j->page?->name ?? '').' · '.($j->is_remote ? 'À distance' : ($j->location ?: '')), ' ·')]);

        return view('visiteur.liste', ['titre' => 'Emplois', 'description' => 'Les offres d\'emploi ouvertes.', 'items' => $items, 'vide' => 'Aucune offre ouverte pour le moment.']);
    }

    public function job(\App\Models\Job $job)
    {
        abort_unless($job->isOpen() && $job->page && $job->page->is_published && ! $job->page->is_banned, 404);

        return view('visiteur.fiche', [
            'titre'  => $job->title, 'image' => $job->page->avatar_url, 'galerie' => [],
            'badges' => array_filter([$job->type, $job->is_remote ? 'À distance' : null, $job->salary_min ? number_format((float) $job->salary_min, 0, ',', ' ').($job->salary_max ? ' – '.number_format((float) $job->salary_max, 0, ',', ' ') : '').' '.($job->salary_currency ?: 'XOF') : null]),
            'infos'  => array_filter([$job->page->name, $job->location ? '📍 '.$job->location : null]),
            'texte'  => $job->description,
            'actions' => [['Postuler', 'postuler à cette offre']],
            'retour' => ['Toutes les offres', route('jobs.index')],
            'og'     => ['type' => 'website', 'lien' => route('jobs.show', $job), 'image' => $job->page->avatar_url],
        ]);
    }

    /** Groupes publics. */
    public function groups()
    {
        $items = \App\Models\Group::public()->where('is_active', true)->where('is_banned', false)->orderByDesc('members_count')->limit(40)->get()
            ->map(fn ($g) => ['url' => route('groups.show', $g), 'titre' => $g->name, 'image' => $g->avatar_url, 'sous' => number_format($g->members_count).' membres']);

        return view('visiteur.liste', ['titre' => 'Groupes', 'description' => 'Les groupes publics de la communauté.', 'items' => $items, 'vide' => 'Aucun groupe public pour le moment.']);
    }

    public function group(\App\Models\Group $group)
    {
        abort_unless($group->privacy === 'public' && $group->is_active && ! $group->is_banned, 404);

        return view('visiteur.fiche', [
            'titre'  => $group->name, 'image' => $group->cover_url, 'galerie' => [],
            'badges' => array_filter(['Groupe public', number_format($group->members_count).' membres', $group->category]),
            'infos'  => array_filter([$group->location ? '📍 '.$group->location : null]),
            'texte'  => $group->description.($group->rules ? "\n\nRègles : ".$group->rules : ''),
            'actions' => [['Rejoindre le groupe', 'rejoindre ce groupe']],
            'retour' => ['Tous les groupes', route('groups.index')],
            'og'     => ['type' => 'website', 'lien' => route('groups.show', $group), 'image' => $group->cover_url],
        ]);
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
