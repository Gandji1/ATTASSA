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
        $user  = Auth::user();
        $posts = $this->feedService->getFeedPosts($user);

        return view('feed.index', [
            'posts'          => $posts,
            'sponsored'      => $this->ads->pickForFeed($user),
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
        // Le fil infini attend le HTML de chaque carte ; un élément sponsorisé s'intercale en 4e position.
        $items = $posts->getCollection()->map(fn ($post) => ['id' => $post->id, 'html' => view('components.post-card', ['post' => $post])->render()])->values();
        if ($sponsored = $this->ads->pickForFeed($user)) {
            $items->splice(min(3, $items->count()), 0, [['id' => 'ad', 'html' => view('components.sponsored', ['sponsored' => $sponsored])->render()]]);
        }
        return response()->json(['data' => $items->all(), 'current_page' => $posts->currentPage(), 'last_page' => $posts->hasMorePages() ? $posts->currentPage() + 1 : $posts->currentPage()]);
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
