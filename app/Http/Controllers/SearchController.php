<?php
namespace App\Http\Controllers;

use App\Models\User;
use App\Models\Page;
use App\Models\Group;
use App\Models\Hashtag;
use App\Models\SearchHistory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class SearchController extends Controller
{
    public function index(Request $request)
    {
        $q    = $request->string('q')->trim()->toString();
        $type = $request->string('type', 'all')->toString();

        $results = ['users'=>collect(),'pages'=>collect(),'groups'=>collect(),'hashtags'=>collect(),'posts'=>collect()];

        $type = in_array($type, ['all','people','pages','groups','hashtags','posts'], true) ? $type : 'all';
        $q = mb_substr($q, 0, 100);

        if ($q) {
            // Historique : une seule ligne par requête (la plus récente remonte)
            SearchHistory::where('user_id', Auth::id())->where('query', $q)->delete();
            SearchHistory::create(['user_id' => Auth::id(), 'query' => $q, 'type' => $type]);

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
                    ->whereLike('posts.content', '%'.addcslashes($q, '%_\\').'%')
                    ->with('user','media','poll.options','postable','sharedPost.user','sharedPost.media')
                    ->orderByRaw('COALESCE(posts.published_at, posts.created_at) DESC')
                    ->limit($type === 'posts' ? 30 : 10)
                    ->get();
                $posts->each->markSeenBy(Auth::user());   // issues de visibleTo
                $results['posts'] = app(\App\Services\FeedService::class)->decorateCollection($posts, Auth::user());
            }
        }

        $history = SearchHistory::where('user_id', Auth::id())->latest()->limit(8)->get();

        return view('search.index', compact('results','q','type','history'));
    }

    public function suggest(Request $request)
    {
        $q = $request->string('q')->trim()->toString();
        if (strlen($q) < 2) {
            return response()->json(['users'=>[],'pages'=>[],'groups'=>[],'hashtags'=>[]]);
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

        return response()->json(compact('users','pages','groups','hashtags'));
    }

    public function clearHistory()
    {
        SearchHistory::where('user_id', Auth::id())->delete();
        return response()->json(['cleared' => true]);
    }
}
