<?php
namespace App\Http\Controllers;

use App\Models\User;
use App\Models\Page;
use App\Models\Group;
use App\Models\Hashtag;
use App\Models\MarketplaceListing;
use App\Models\SearchHistory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class SearchController extends Controller
{
    public function index(Request $request)
    {
        $q    = $request->string('q')->trim()->toString();
        $type = $request->string('type', 'all')->toString();

        $results = ['listings'=>collect(),'users'=>collect(),'pages'=>collect(),'groups'=>collect(),'hashtags'=>collect(),'posts'=>collect(),'reels'=>collect(),'events'=>collect(),'jobs'=>collect()];

        $type = in_array($type, ['all','products','people','pages','groups','hashtags','posts','videos','events','jobs'], true) ? $type : 'all';
        $q = mb_substr($q, 0, 100);

        // « porno », « sexuel », « vidéo intime »… : ces mots-clés référencent les contenus réservés aux
        // adultes, même quand le mot ne figure pas dans le texte de la publication.
        $adulte      = app(\App\Services\ContenuAdulte::class);
        $motAdulte   = $q !== '' && $adulte->detecte($q);
        $adulteActif = $adulte->accepte(Auth::user());

        if ($q) {
            // Historique : une seule ligne par requête (la plus récente remonte)
            SearchHistory::where('user_id', Auth::id())->where('query', $q)->delete();
            SearchHistory::create(['user_id' => Auth::id(), 'query' => $q, 'type' => $type]);

            // Les produits de Marketplace passent en premier : un mot-clé de produit les fait remonter devant tout le reste
            if (in_array($type, ['all','products'])) {
                $results['listings'] = $this->listingsFor($q, $type === 'products' ? 24 : 6);
            }
            if (in_array($type, ['all','people'])) {
                $results['users'] = User::searchableBy(Auth::user(), $q)->limit(10)->get();
            }
            if (in_array($type, ['all','pages'])) {
                $results['pages'] = Page::whereLike('name', "%{$q}%")->where('is_published',true)->where('is_banned',false)->limit(6)->get();
            }
            if (in_array($type, ['all','groups'])) {
                $results['groups'] = Group::whereLike('name', "%{$q}%")->where('privacy','!=','secret')->limit(6)->get();
            }
            if (in_array($type, ['all','hashtags'])) {
                $results['hashtags'] = Hashtag::whereLike('name', "%{$q}%")->orderByDesc('posts_count')->limit(5)->get();
            }
            if (in_array($type, ['all','posts'])) {
                // Seulement ce que la personne a le droit de voir (blocages, amis, groupes, programmation…)
                $posts = \App\Models\Post::visibleTo(Auth::user())->forViewer(Auth::user())
                    ->where(fn ($w) => $w->whereLike('posts.content', '%'.addcslashes($q, '%_\\').'%')
                        ->when($motAdulte && $adulteActif, fn ($a) => $a->orWhere('posts.is_sensitive', true)))
                    ->with('user','media','poll.options','postable','sharedPost.user','sharedPost.media')
                    ->orderByRaw('COALESCE(posts.published_at, posts.created_at) DESC')
                    ->limit($type === 'posts' ? 30 : 10)
                    ->get();
                $posts->each->markSeenBy(Auth::user());   // issues de visibleTo
                $results['posts'] = app(\App\Services\FeedService::class)->decorateCollection($posts, Auth::user());
            }

            // Vidéos : le texte d'un reel est celui de sa publication, et on ne montre que le visible
            if (in_array($type, ['all','videos'])) {
                $motif = '%'.addcslashes($q, '%_\\').'%';
                $results['reels'] = \App\Models\Reel::visibleTo(Auth::user())
                    ->where('reels.video_path', 'not like', \App\Services\ReelComposer::AUDIO_CARD_DIR.'%')   // un audio se trouve par sa publication
                    ->where(fn ($w) => $w->whereHas('post', fn ($p) => $p->whereLike('posts.content', $motif))
                        ->orWhereLike('reels.audio_name', $motif)
                        ->orWhereLike('reels.audio_artist', $motif)
                        ->when($motAdulte && $adulteActif,
                            fn ($a) => $a->orWhereHas('post', fn ($p) => $p->where('posts.is_sensitive', true))))
                    ->with('user', 'post')->orderByDesc('reels.created_at')
                    ->limit($type === 'videos' ? 24 : 6)->get();
            }
            if (in_array($type, ['all','events'])) {
                $results['events'] = \App\Models\Event::visibleTo(Auth::user())
                    ->where(fn ($w) => $w->whereLike('events.title', "%{$q}%")->orWhereLike('events.location_name', "%{$q}%"))
                    ->where('events.is_cancelled', false)
                    ->orderBy('events.starts_at')->limit($type === 'events' ? 20 : 5)->get();
            }
            if (in_array($type, ['all','jobs'])) {
                $results['jobs'] = \App\Models\Job::visibleTo(Auth::user())->open()
                    ->where(fn ($w) => $w->whereLike('jobs_postings.title', "%{$q}%")->orWhereLike('jobs_postings.location', "%{$q}%"))
                    ->with('page')->orderByDesc('jobs_postings.created_at')->limit($type === 'jobs' ? 20 : 5)->get();
            }
        }

        $history = SearchHistory::where('user_id', Auth::id())->latest()->limit(8)->get();

        // Mot-clé à caractère sexuel : les résultats réservés aux adultes ne sortent que pour les membres
        // majeurs qui les ont activés. Pour les autres, on dit que cela existe et comment l'activer.
        // Le mot-clé référence bien ces contenus : on annonce combien il y en a, sans rien dévoiler.
        // Rien n'est montré tant que la personne n'a pas confirmé sa majorité — elle touche, et cela s'ouvre.
        $adulteCaches = 0;
        if ($motAdulte && ! $adulteActif && Auth::check()) {
            $adulteCaches = \App\Models\Post::visibleTo(Auth::user(), true)
                ->where('posts.is_sensitive', true)
                ->count();
        }

        return view('search.index', compact('results','q','type','history','motAdulte','adulteActif','adulteCaches'));
    }

    /** Annonces visibles par le membre dont le titre, la description ou la catégorie contiennent TOUS les mots cherchés ; boostées d'abord. */
    private function listingsFor(string $q, int $limit)
    {
        $mots = collect(preg_split('/\s+/u', $q, -1, PREG_SPLIT_NO_EMPTY))->map(fn ($m) => mb_substr($m, 0, 40))->take(6);
        $cats = \App\Http\Controllers\MarketplaceController::CATEGORIES;
        $query = MarketplaceListing::visibleTo(Auth::user(), browse: true)->with('images', 'seller')
            ->select('marketplace_listings.*')->selectRaw(MarketplaceListing::boostedSql().' as boosted');
        foreach ($mots as $mot) {
            $like = '%'.addcslashes($mot, '%_\\').'%';
            $codes = collect($cats)->filter(fn ($label) => mb_stripos($label, $mot) !== false)->keys()->all();
            $query->where(fn ($w) => $w->whereLike('marketplace_listings.title', $like)->orWhereLike('marketplace_listings.description', $like)
                ->when($codes, fn ($o) => $o->orWhereIn('marketplace_listings.category', $codes)));
        }
        return $query->orderByRaw(MarketplaceListing::boostedSql().' DESC')->orderByRaw(MarketplaceController::relevanceSql().' DESC')
            ->orderByDesc('marketplace_listings.id')->limit($limit)->get();
    }

    public function suggest(Request $request)
    {
        $q = $request->string('q')->trim()->toString();
        if (strlen($q) < 2) {
            return response()->json(['listings'=>[],'users'=>[],'pages'=>[],'groups'=>[],'hashtags'=>[]]);
        }

        $users = User::select('users.id','users.first_name','users.last_name','users.username','users.avatar','users.is_verified','users.last_seen_at')
            ->searchableBy(Auth::user(), $q)
            ->limit(5)
            ->get()
            ->map(fn($u) => [
                'id'           => $u->id,
                'first_name'   => $u->first_name,
                'last_name'    => $u->last_name,
                'username'     => $u->username,
                'avatar_url'   => $u->avatar_url,
                'is_verified'  => $u->is_verified,
                'is_online'    => $u->is_online,
                'mutual_count' => 0, // optimisation : calculé côté client si besoin
            ]);

        $pages = Page::select('id','name','slug','avatar','category','followers_count','is_verified')
            ->whereLike('name', "%{$q}%")
            ->where('is_published', true)->where('is_banned', false)
            ->limit(3)
            ->get()
            ->map(fn($p) => [
                'id'       => $p->id,
                'name'     => $p->name,
                'slug'     => $p->slug,
                'avatar_url'=> $p->avatar_url,
                'category' => $p->category,
            ]);

        $groups = Group::select('id','name','slug','avatar','privacy','members_count')
            ->whereLike('name', "%{$q}%")
            ->where('privacy','!=','secret')
            ->limit(3)
            ->get();

        $hashtags = Hashtag::whereLike('name', "%{$q}%")
            ->orderByDesc('posts_count')
            ->limit(3)
            ->get(['id','name','posts_count']);

        $listings = $this->listingsFor($q, 3)->map(fn ($l) => [
            'id' => $l->id, 'title' => $l->title, 'price' => number_format((float) $l->price, 0, ',', ' ').' '.($l->currency ?: 'XOF'),
            'image' => $l->first_image_url, 'url' => route('marketplace.show', $l), 'boosted' => (bool) $l->boosted,
        ])->values();

        return response()->json(compact('listings','users','pages','groups','hashtags'));
    }

    public function clearHistory()
    {
        SearchHistory::where('user_id', Auth::id())->delete();
        return response()->json(['cleared' => true]);
    }
}
