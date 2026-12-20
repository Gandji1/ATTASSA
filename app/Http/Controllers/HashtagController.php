<?php
namespace App\Http\Controllers;

use App\Models\Hashtag;
use App\Models\Post;
use App\Models\TrendingTopic;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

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

        $following = $viewer ? DB::table('hashtag_follows')->where('user_id', $viewer->id)->where('hashtag_id', $hashtag->id)->exists() : false;
        return view('hashtag.show', compact('hashtag', 'posts', 'following'));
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

    /** Suivre / ne plus suivre un hashtag : on est prévenu des nouvelles publications qui l'utilisent. */
    public function follow(string $name)
    {
        $hashtag = Hashtag::where('name', mb_strtolower($name))->firstOrFail();
        $q = DB::table('hashtag_follows')->where('user_id', Auth::id())->where('hashtag_id', $hashtag->id);
        if ($q->exists()) {
            $q->delete();
            return response()->json(['following' => false]);
        }
        if (DB::table('hashtag_follows')->where('user_id', Auth::id())->count() >= 100) {
            return response()->json(['message' => 'Vous suivez déjà 100 hashtags : retirez-en un avant d\'en ajouter.'], 422);
        }
        DB::table('hashtag_follows')->insert(['user_id' => Auth::id(), 'hashtag_id' => $hashtag->id, 'created_at' => now(), 'updated_at' => now()]);
        return response()->json(['following' => true]);
    }
}
