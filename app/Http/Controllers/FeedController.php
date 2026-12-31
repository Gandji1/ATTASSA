<?php
namespace App\Http\Controllers;

use App\Models\Post;
use App\Models\Story;
use App\Services\FeedService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class FeedController extends Controller
{
    public function __construct(private FeedService $feedService, private \App\Services\Ads\AdService $ads) {}

    public function index(Request $request)
    {
        // Visiteur sans compte : découverte en lecture seule (connexion demandée à l'action)
        if (! Auth::check()) {
            return app(VisiteurController::class)->home($request);
        }
        $user  = Auth::user();
        $view  = $request->input('view') === 'chrono' ? 'chrono' : 'algo';
        $sujet = (string) $request->input('sujet', '');
        $sujet = isset(config('targeting.interests')[$sujet]) ? $sujet : null;
        $posts = $this->feedService->getFeedPosts($user, 1, $view, $sujet);

        // Annonce de la plateforme épinglée : première publication du fil pendant toute sa période
        $epingle = app(\App\Services\AnnouncementFeedService::class)->pinned($user);
        if ($epingle) $epingle = $this->feedService->decorateCollection(collect([$epingle]), $user)->first();

        return view('feed.index', [
            'posts'          => $posts,
            'epingle'        => $epingle,
            'view'           => $view,
            'sujet'          => $sujet,
            'sujets'         => collect(config('targeting.interests'))->map(fn ($v) => $v[0])->all(),
            'sponsored'      => $this->ads->pickForFeed($user),
            'stories'        => $this->feedService->getStories($user)->toArray(),
            'suggestions'    => $this->people($this->feedService->getFriendSuggestions($user, 5)),
            'birthdays'      => $this->people($this->feedService->getTodayBirthdays($user)),
            'upcomingEvents' => $this->feedService->getUpcomingEvents($user, 3)->toArray(),
            // Lives en cours : amis d'abord, puis les plus regardés (bandeau « En direct » en haut du fil)
            'livesNow'       => $this->liveStrip($user),
        ]);
    }

    /** La barre des lives et des stories seule, pour qu'elle se mette à jour sans recharger le fil. */
    public function barre()
    {
        $user = Auth::user();
        FeedService::forgetStories($user->id);     // appelée parce qu'il y a du nouveau : pas de copie en cache

        return response()->view('feed._barre', [
            'stories'  => $this->feedService->getStories($user)->toArray(),
            'livesNow' => $this->liveStrip($user),
        ])->header('Cache-Control', 'no-store');
    }

    private function liveStrip($user)
    {
        $amis = $this->feedService->friendIds($user)->flip();
        return \App\Models\Live::discoverFor($user)->sortByDesc(fn ($l) => isset($amis[$l->user_id]) ? 1 : 0)->take(12)->values();
    }

    /** Personnes affichées dans les blocs latéraux : nom, avatar et pseudo (attributs calculés absents de toArray()). */
    private function people($users): array
    {
        return $users->map(fn ($u) => [
            'id'         => $u->id,
            'username'   => $u->username,
            'full_name'  => $u->full_name,
            'avatar_url' => $u->avatar_url,
            'is_online'  => $u->is_online,
        ])->values()->all();
    }

    public function loadMore(Request $request)
    {
        $user  = Auth::user();
        $page  = $request->integer('page', 2);
        $sujet = (string) $request->input('sujet', '');
        $posts = $this->feedService->getFeedPosts($user, $page, $request->input('view') === 'chrono' ? 'chrono' : 'algo',
            isset(config('targeting.interests')[$sujet]) ? $sujet : null);
        // Le fil infini attend le HTML de chaque carte ; un élément sponsorisé s'intercale en 4e position.
        $items = $posts->getCollection()->map(fn ($post) => ['id' => $post->id, 'html' => view('components.post-card', ['post' => $post])->render()])->values();
        if ($sponsored = $this->ads->pickForFeed($user)) {
            $items->splice(min(3, $items->count()), 0, [['id' => 'ad', 'html' => view('components.sponsored', ['sponsored' => $sponsored])->render()]]);
        }
        return response()->json(['data' => $items->all(), 'current_page' => $posts->currentPage(), 'last_page' => $posts->hasMorePages() ? $posts->currentPage() + 1 : $posts->currentPage()]);
    }

    /**
     * Nouvelles publications depuis mon dernier contrôle (fil, page de groupe, profil) : le navigateur les affiche en haut
     * (ou propose « N nouvelles publications » si je suis en train de lire plus bas).
     * GET /feed/fresh?after=ID&since=TIMESTAMP[&scope=group:12|user:5|page:3]
     */
    public function fresh(Request $request)
    {
        $data = $request->validate(['after' => 'nullable|integer|min:0', 'since' => 'nullable|integer', 'scope' => 'nullable|string|max:24']);
        $user = Auth::user();
        $since = isset($data['since']) ? \Carbon\Carbon::createFromTimestamp((int) $data['since']) : null;
        $posts = $this->feedService->freshPosts($user, (int) ($data['after'] ?? 0), $since, $data['scope'] ?? null, 10);
        return response()->json([
            'now'   => now()->timestamp,
            'count' => $posts->count(),
            'items' => $posts->map(fn ($p) => ['id' => $p->id, 'html' => view('components.post-card', ['post' => $p])->render()])->values(),
        ])->header('Cache-Control', 'no-store');
    }

    public function chronological()
    {
        $user  = Auth::user();
        $posts = $this->feedService->getChronologicalFeed($user);
        return response()->json($posts);
    }

    public function saved()
    {
        $user  = Auth::user();
        $posts = $this->savedFor($user);
        return view('feed.saved', compact('posts'));
    }

    /** Publications enregistrées : seulement celles qui sont encore visibles pour moi. */
    private function savedFor(\App\Models\User $user)
    {
        return $user->savedPosts()->whereHas('post', fn ($q) => $q->visibleTo($user))
            ->with('post.user', 'post.media', 'post.reactions')->latest()->paginate(20);
    }
}
