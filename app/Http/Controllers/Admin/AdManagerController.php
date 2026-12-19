<?php
namespace App\Http\Controllers\Admin;
use App\Http\Controllers\Controller;
use App\Models\AdCampaign;
use App\Models\PostBoost;
use App\Services\Ads\AdService;
use Illuminate\Http\Request;

class AdManagerController extends Controller
{
    public function index() {
        $campaigns = AdCampaign::with('user','account')->latest()->paginate(30);
        $boosts    = PostBoost::with('user','post')->latest()->limit(30)->get();
        return view('admin.ads.index', compact('campaigns','boosts'));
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
