<?php
namespace App\Http\Controllers;

use App\Models\Page;
use App\Models\PageReview;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class PageReviewController extends Controller
{
    public function index(Page $page)
    {
        $this->authorize('view', $page);
        $reviews    = PageReview::where('page_id', $page->id)->with('user')->latest()->paginate(20);
        $userReview = PageReview::where('page_id', $page->id)->where('user_id', Auth::id())->first();
        $avgRating  = (float) $page->rating;
        $distribution = PageReview::where('page_id', $page->id)->selectRaw('rating, COUNT(*) as n')->groupBy('rating')->pluck('n', 'rating');

        return view('pages.reviews', compact('page', 'reviews', 'avgRating', 'userReview', 'distribution'));
    }

    /** Un avis par personne : le renvoyer met l'avis à jour. L'équipe de la page ne s'auto-évalue pas. */
    public function store(Request $request, Page $page)
    {
        $this->authorize('view', $page);
        $data = $request->validate(['rating' => 'required|integer|min:1|max:5', 'comment' => 'nullable|string|max:1000']);
        abort_if($page->userRole(Auth::id()) !== null, 403, 'Vous ne pouvez pas évaluer votre propre page.');
        abort_if($page->owner && Auth::user()->isBlockedWith($page->owner), 403);

        $review = PageReview::updateOrCreate(
            ['page_id' => $page->id, 'user_id' => Auth::id()],
            ['rating' => $data['rating'], 'comment' => $data['comment'] ?? null],
        );
        $page->refreshRating();
        app(\App\Services\FeedAnnouncementService::class)->publishSafely($review);

        return response()->json($review->load('user'), $review->wasRecentlyCreated ? 201 : 200);
    }

    public function destroy(PageReview $review)
    {
        $page = $review->page;
        abort_unless($review->user_id === Auth::id() || ($page && Auth::user()->can('moderate', $page)), 403);
        $review->delete();
        $page?->refreshRating();
        return response()->json(['deleted' => true]);
    }
}
