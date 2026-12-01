<?php
namespace App\Http\Controllers;

use App\Models\Post;
use App\Models\Story;
use App\Services\FeedService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class FeedController extends Controller
{
    public function __construct(private FeedService $feedService) {}

    public function index(Request $request)
    {
        $user  = Auth::user();
        $posts = $this->feedService->getFeedPosts($user);

        // Injecter my_reaction pour chaque post
        $userId = $user->id;
        $posts->getCollection()->transform(function ($post) use ($userId) {
            $post->my_reaction    = $post->getMyReactionForUser($userId);
            $post->reactions_count= $post->reactions()->count();
            $post->comments_count = $post->allComments()->count();
            return $post;
        });

        return view('feed.index', [
            'posts'          => $posts,
            'stories'        => $this->feedService->getStories($user)->toArray(),
            'suggestions'    => $this->feedService->getFriendSuggestions($user, 5)->toArray(),
            'birthdays'      => $this->feedService->getTodayBirthdays($user)->toArray(),
            'upcomingEvents' => $this->feedService->getUpcomingEvents($user, 3)->toArray(),
        ]);
    }

    public function loadMore(Request $request)
    {
        $user  = Auth::user();
        $page  = $request->integer('page', 2);
        $posts = $this->feedService->getFeedPosts($user, $page);
        $userId = $user->id;
        $posts->getCollection()->transform(function ($post) use ($userId) {
            $post->my_reaction    = $post->getMyReactionForUser($userId);
            $post->reactions_count= $post->reactions()->count();
            $post->comments_count = $post->allComments()->count();
            return $post;
        });
        return response()->json($posts);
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
        $posts = $user->savedPosts()->with('post.user','post.media','post.reactions')->latest()->paginate(20);
        return view('feed.saved', compact('posts'));
    }
}
