<?php
namespace App\Http\Controllers\Admin;
use App\Http\Controllers\Controller;
use App\Models\AdCampaign;
use Illuminate\Http\Request;

class AdManagerController extends Controller
{
    public function index() {
        $campaigns = AdCampaign::with('user','account')->latest()->paginate(30);
        return view('admin.ads.index', compact('campaigns'));
    }

    public function approve(AdCampaign $campaign) {
        $campaign->update(['status'=>'active']);
        $campaign->user->notify(new \App\Notifications\CampaignApproved($campaign));
        return response()->json(['approved'=>true]);
    }

    public function reject(Request $request, AdCampaign $campaign) {
        $request->validate(['reason'=>'required|string|max:500']);
        $campaign->update(['status'=>'rejected','rejection_reason'=>$request->reason]);
        $campaign->user->notify(new \App\Notifications\CampaignRejected($campaign, $request->reason));
        return response()->json(['rejected'=>true]);
    }
}
