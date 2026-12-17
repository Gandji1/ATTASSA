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
            'reels'  => \App\Models\CreatorEarning::where('user_id', $user->id)->where('source', 'reels')->sum('amount'),
            'watch'  => \App\Models\CreatorEarning::where('user_id', $user->id)->where('source', 'watch')->sum('amount'),
            'badges' => LiveBadge::where('receiver_id', $user->id)->sum('amount'),
            'tips'   => Tip::where('receiver_id', $user->id)->sum('amount'),
            'stars'  => Star::where('receiver_id', $user->id)->sum('total_price'),
        ];

        $balance = $user->wallet?->balance ?? 0;   // les gains sont versés sur le portefeuille
        $pin_defined = (bool) $user->wallet?->pin_hash;
        $methods = $user->paymentMethods()->whereIn('type', ['mobile_money', 'bank', 'paypal'])->get();

        $stats = [
            'reel_views'     => Reel::where('user_id', $user->id)->sum('views_count'),
            'watch_views'    => Post::where('user_id', $user->id)->where('type', 'video')->sum('views_count'),
            'followers'      => $user->followers()->count(),
            'engagement_rate'=> $this->calculateEngagementRate($user),
            'stars_received' => Star::where('receiver_id', $user->id)->sum('amount'),
            'stars_value'    => Star::where('receiver_id', $user->id)->sum('total_price'),
        ];

        return view('creator.dashboard', compact('program', 'earnings', 'balance', 'stats', 'pin_defined', 'methods'));
    }

    public function apply()
    {
        $user = Auth::user();
        abort_if($user->creatorProgram, 400, 'Déjà inscrit au programme.');

        $service   = app(\App\Services\CreatorEarningsService::class);
        $followers = $user->followers()->count();
        $elig      = $service->eligibility($user->id, $followers);
        $status    = ($elig['followers'] && $elig['views_60days']) ? 'active' : 'pending';
        $vues      = $service->currentViews($user->id);   // seules les vues futures seront rémunérées

        $program = CreatorProgram::create([
            'user_id'          => $user->id,
            'status'           => $status,
            'eligibility_met'  => $elig,
            'approved_at'      => $status === 'active' ? now() : null,
            'total_earnings'   => 0,
            'reel_views_paid'  => $vues['reels'],
            'watch_views_paid' => $vues['watch'],
        ]);

        return response()->json(['status' => $program->status]);
    }

    /** Les revenus créateur sont versés sur le portefeuille ; le retrait se demande depuis celui-ci. */
    public function withdraw(Request $request, \App\Services\WithdrawalService $withdrawals)
    {
        $data = $request->validate([
            'amount'            => 'required|numeric|min:'.config('monetization.withdrawal.min'),
            'payment_method_id' => 'required|integer',
            'pin'               => 'required|string',
        ]);

        $user    = Auth::user();
        $program = $user->creatorProgram;
        abort_unless($program && $program->status === 'active', 403, 'Programme créateur requis.');

        $wallet = $user->wallet;
        abort_unless($wallet && $wallet->pin_hash, 422, 'Définissez d\'abord votre code PIN.');
        abort_unless($wallet->checkPin($data['pin']), 400, 'PIN incorrect.');

        $retrait = $withdrawals->request($user, (float) $data['amount'], $user->paymentMethods()->findOrFail($data['payment_method_id']));

        return response()->json(['success' => true, 'reference' => $retrait->reference, 'remaining' => $wallet->fresh()->balance], 201);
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
