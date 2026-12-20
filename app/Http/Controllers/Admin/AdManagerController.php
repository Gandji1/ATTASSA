<?php
namespace App\Http\Controllers\Admin;
use App\Http\Controllers\Controller;
use App\Models\AdCampaign;
use App\Models\PostBoost;
use App\Services\Ads\AdService;
use Illuminate\Http\Request;

class AdManagerController extends Controller
{
    public const STATUSES = ['pending_review' => 'En attente', 'active' => 'Actives', 'paused' => 'En pause', 'completed' => 'Terminées', 'rejected' => 'Rejetées', 'cancelled' => 'Annulées'];

    public function index(Request $request) {
        $status = array_key_exists((string) $request->status, self::STATUSES) ? $request->status : null;
        // À traiter d'abord (en attente), puis les plus récentes
        $pendingFirst = "CASE WHEN status = 'pending_review' THEN 0 ELSE 1 END";
        $campaigns = AdCampaign::with(['user', 'account', 'adSets.ads'])
            ->when($status, fn ($q) => $q->where('status', $status))
            ->orderByRaw($pendingFirst)->latest('id')->paginate(15, ['*'], 'cpage')->withQueryString();
        $boosts = PostBoost::with(['user', 'post.user', 'post.media'])
            ->when($status, fn ($q) => $q->where('status', $status))
            ->orderByRaw($pendingFirst)->latest('id')->paginate(15, ['*'], 'bpage')->withQueryString();
        $stats = [
            'pending_campaigns' => AdCampaign::where('status', 'pending_review')->count(),
            'pending_boosts'    => PostBoost::where('status', 'pending_review')->count(),
            'active_campaigns'  => AdCampaign::where('status', 'active')->count(),
            'active_boosts'     => PostBoost::where('status', 'active')->count(),
            'spent_total'       => (float) AdCampaign::sum('total_spent') + (float) PostBoost::sum('spent'),
            'held'              => (float) AdCampaign::whereIn('status', ['pending_review', 'active', 'paused'])->sum('budget_held') + (float) PostBoost::whereIn('status', ['pending_review', 'active', 'paused'])->sum('budget_held'),
        ];
        return view('admin.ads.index', ['campaigns' => $campaigns, 'boosts' => $boosts, 'stats' => $stats, 'statuses' => self::STATUSES, 'status' => $status]);
    }

    public function approve(AdCampaign $campaign, AdService $ads) {
        $ads->approveCampaign($campaign);
        $campaign->user->notify(new \App\Notifications\CampaignApproved($campaign));
        \App\Support\Audit::log('campaign_approved', $campaign);
        return response()->json(['approved'=>true]);
    }

    /** Refus motivé : le budget retenu est restitué intégralement à l'annonceur. */
    public function reject(Request $request, AdCampaign $campaign, AdService $ads) {
        $request->validate(['reason'=>'required|string|max:500']);
        $ads->rejectCampaign($campaign, $request->reason);
        $campaign->user->notify(new \App\Notifications\CampaignRejected($campaign, $request->reason));
        \App\Support\Audit::log('campaign_rejected', $campaign, ['reason' => $request->reason]);
        return response()->json(['rejected'=>true]);
    }

    public function approveBoost(PostBoost $boost, AdService $ads) {
        $ads->approveBoost($boost);
        try { $boost->user?->notify(new \App\Notifications\BoostStatus($boost->fresh(), 'started')); } catch (\Throwable $e) { report($e); }
        \App\Support\Audit::log('boost_approved', $boost);
        return response()->json(['approved'=>true]);
    }

    public function rejectBoost(Request $request, PostBoost $boost, AdService $ads) {
        $request->validate(['reason'=>'required|string|max:500']);
        $ads->rejectBoost($boost, $request->reason);
        \App\Support\Audit::log('boost_rejected', $boost, ['reason' => $request->reason]);
        return response()->json(['rejected'=>true]);
    }

    /** Arrêt d'un boost en cours (contenu contraire aux règles) : le reliquat est remboursé, l'annonceur est prévenu. */
    public function stopBoost(Request $request, PostBoost $boost, AdService $ads) {
        $request->validate(['reason'=>'required|string|max:500']);
        $ads->stopBoostByAdmin($boost, $request->reason);
        \App\Support\Audit::log('boost_stopped', $boost, ['reason' => $request->reason]);
        return response()->json(['stopped'=>true]);
    }
}
