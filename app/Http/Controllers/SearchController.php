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

        if ($q) {
            // Sauvegarder l'historique
            SearchHistory::create(['user_id' => Auth::id(), 'query' => $q, 'type' => $type]);

            if (in_array($type, ['all','people'])) {
                $results['users'] = User::where(fn($q2) =>
                    $q2->whereLike('first_name', "%{$q}%")
                       ->orWhereLike('last_name', "%{$q}%")
                       ->orWhereLike('username', "%{$q}%")
                )->where('is_active',true)->limit(10)->get();
            }
            if (in_array($type, ['all','pages'])) {
                $results['pages'] = Page::whereLike('name', "%{$q}%")->where('is_published',true)->limit(6)->get();
            }
            if (in_array($type, ['all','groups'])) {
                $results['groups'] = Group::whereLike('name', "%{$q}%")->where('privacy','!=','secret')->limit(6)->get();
            }
            if (in_array($type, ['all','hashtags'])) {
                $results['hashtags'] = Hashtag::whereLike('name', "%{$q}%")->orderByDesc('posts_count')->limit(5)->get();
            }
            if (in_array($type, ['all','posts'])) {
                $results['posts'] = \App\Models\Post::whereLike('content', "%{$q}%")
                    ->where('privacy','public')
                    ->with('user','media')
                    ->withCount('reactions','allComments')
                    ->latest()
                    ->limit(10)
                    ->get();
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

        $users = User::select('id','first_name','last_name','username','avatar','is_verified','last_seen_at')
            ->where(fn($q2) =>
                $q2->whereLike('first_name', "%{$q}%")
                   ->orWhereLike('last_name', "%{$q}%")
                   ->orWhereLike('username', "%{$q}%")
            )
            ->where('is_active', true)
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
            ->where('is_published', true)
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
