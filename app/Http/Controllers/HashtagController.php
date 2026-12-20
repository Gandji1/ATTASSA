<?php
namespace App\Http\Controllers;

use App\Models\Hashtag;
use App\Models\Post;
use App\Models\TrendingTopic;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class HashtagController extends Controller
{
    public function show(string $name)
    {
        $hashtag = Hashtag::where('name', mb_strtolower($name))->firstOrFail();
        $viewer = Auth::user();
        // Membre : ce qu'il a le droit de voir (blocages, groupes privés…) ; visiteur : uniquement ce qui est public pour tous
        $posts = Post::query()
            ->when($viewer, fn ($q) => $q->visibleTo($viewer)->forViewer($viewer), fn ($q) => $q->publicToAll())
            ->where('posts.privacy', 'public')
            ->whereIn('posts.id', fn ($s) => $s->select('hashtaggable_id')->from('hashtaggables')
                ->where('hashtag_id', $hashtag->id)->where('hashtaggable_type', Post::class))
            ->select('posts.*')
            ->with('user', 'media', 'reactions')
            ->withCount('reactions', 'allComments')
            ->latest('posts.id')
            ->simplePaginate(20);

        return view('hashtag.show', compact('hashtag', 'posts'));
    }

    public function trending()
    {
        $trending = TrendingTopic::where('type', 'hashtag')->orderByDesc('count')->orderBy('topic')->limit(20)->get(['topic', 'count']);
        return response()->json($trending);
    }

    public function search(Request $request)
    {
        $q = $request->string('q')->trim()->toString();
        $hashtags = Hashtag::whereLike('name', "%{$q}%")
            ->orderByDesc('posts_count')
            ->limit(10)
            ->get(['id', 'name', 'posts_count']);
        return response()->json($hashtags);
    }
}
