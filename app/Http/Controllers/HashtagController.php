<?php
namespace App\Http\Controllers;

use App\Models\Hashtag;
use App\Models\TrendingTopic;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class HashtagController extends Controller
{
    public function show(string $name)
    {
        $hashtag = Hashtag::where('name', mb_strtolower($name))->firstOrFail();
        $posts = $hashtag->posts()
            ->where('privacy', 'public')
            ->with('user', 'media', 'reactions')
            ->withCount('reactions', 'allComments')
            ->latest()
            ->paginate(20);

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
