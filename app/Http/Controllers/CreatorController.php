<?php
namespace App\Http\Controllers;

use App\Models\CreatorProgram;
use App\Models\Star;
use App\Models\Tip;
use App\Models\LiveBadge;
use App\Models\Post;
use App\Models\Reel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class CreatorController extends Controller
{
    public function dashboard()
    {
        $user    = Auth::user();
        $program = $user->creatorProgram;

        $earnings = [
            'reels'  => 0, // Calculé via vues × taux
            'watch'  => 0,
            'badges' => LiveBadge::where('receiver_id', $user->id)->sum('amount'),
            'tips'   => Tip::where('receiver_id', $user->id)->sum('amount'),
            'stars'  => Star::where('receiver_id', $user->id)->sum('total_price'),
        ];

        $balance = $program?->total_earnings ?? 0;

        $stats = [
            'reel_views'     => Reel::where('user_id', $user->id)->sum('views_count'),
            'watch_views'    => Post::where('user_id', $user->id)->where('type', 'video')->sum('views_count'),
            'followers'      => $user->followers()->count(),
            'engagement_rate'=> $this->calculateEngagementRate($user),
            'stars_received' => Star::where('receiver_id', $user->id)->sum('amount'),
            'stars_value'    => Star::where('receiver_id', $user->id)->sum('total_price'),
        ];

        return view('creator.dashboard', compact('program', 'earnings', 'balance', 'stats'));
    }

    public function apply()
    {
        $user = Auth::user();
        abort_if($user->creatorProgram, 400, 'Déjà inscrit au programme.');

        $followers   = $user->followers()->count();
        $reelViews   = Reel::where('user_id', $user->id)->where('created_at', '>=', now()->subDays(60))->sum('views_count');
        $watchViews  = Post::where('user_id', $user->id)->where('type', 'video')->where('created_at', '>=', now()->subDays(60))->sum('views_count');

        $status = ($followers >= 1000 && ($reelViews + $watchViews) >= 10000) ? 'active' : 'pending';

        $program = CreatorProgram::create([
            'user_id'          => $user->id,
            'status'           => $status,
            'eligibility_met'  => [
                'followers'   => $followers >= 1000,
                'views_60days'=> ($reelViews + $watchViews) >= 10000,
            ],
            'approved_at'      => $status === 'active' ? now() : null,
            'total_earnings'   => 0,
        ]);

        return response()->json(['status' => $program->status]);
    }

    public function withdraw(Request $request)
    {
        $request->validate([
            'amount'            => 'required|numeric|min:5000',
            'payment_method_id' => 'required|exists:payment_methods,id',
        ]);

        $user    = Auth::user();
        $program = $user->creatorProgram;
        abort_unless($program && $program->status === 'active', 403, 'Programme créateur requis.');
        abort_if($program->total_earnings < $request->amount, 400, 'Solde insuffisant.');

        // Débit du solde créateur
        $program->decrement('total_earnings', $request->amount);

        return response()->json(['success' => true, 'remaining' => $program->fresh()->total_earnings]);
    }

    private function calculateEngagementRate($user): float
    {
        $followers = max(1, $user->followers()->count());
        $recentPosts = Post::where('user_id', $user->id)->where('created_at', '>=', now()->subDays(30))->get();
        if ($recentPosts->isEmpty()) return 0;
        $totalEngagements = $recentPosts->sum(fn($p) => $p->reactions()->count() + $p->allComments()->count());
        return round(($totalEngagements / ($recentPosts->count() * $followers)) * 100, 2);
    }
}
