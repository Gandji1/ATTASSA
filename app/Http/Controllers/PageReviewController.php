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
        $reviews   = PageReview::where('page_id', $page->id)->with('user')->latest()->paginate(20);
        $avgRating = PageReview::where('page_id', $page->id)->avg('rating') ?? 0;
        $userReview = PageReview::where('page_id', $page->id)->where('user_id', Auth::id())->first();

        return view('pages.reviews', compact('page', 'reviews', 'avgRating', 'userReview'));
    }

    public function store(Request $request, Page $page)
    {
        $request->validate(['rating' => 'required|integer|min:1|max:5', 'comment' => 'nullable|string|max:1000']);
        abort_if(PageReview::where('page_id', $page->id)->where('user_id', Auth::id())->exists(), 400, 'Déjà évalué.');

        $review = PageReview::create([
            'page_id' => $page->id,
            'user_id' => Auth::id(),
            'rating'  => $request->rating,
            'comment' => $request->comment,
        ]);

        // Mettre à jour la note moyenne
        $avg = PageReview::where('page_id', $page->id)->avg('rating');
        $page->update(['rating' => $avg]);

        return response()->json($review->load('user'), 201);
    }

    public function destroy(PageReview $review)
    {
        abort_unless($review->user_id === Auth::id() || Auth::user()->hasRole(['super-admin','admin']), 403);
        $review->delete();
        return response()->json(['deleted' => true]);
    }
}
