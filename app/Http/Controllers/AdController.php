<?php
namespace App\Http\Controllers;
use App\Models\AdAccount;
use App\Models\AdCampaign;
use App\Models\AdSet;
use App\Models\Ad;
use App\Models\PostBoost;
use App\Models\Post;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AdController extends Controller
{
    public function dashboard() {
        $user    = Auth::user();
        $account = $user->adAccount ?? AdAccount::create(['user_id'=>$user->id,'name'=>$user->full_name." - Compte publicitaire"]);
        $campaigns = $account->campaigns()->with('adSets.ads')->latest()->paginate(10);
        return view('ads.dashboard', compact('account','campaigns'));
    }

    public function storeCampaign(Request $request) {
        $validated = $request->validate([
            'name'         =>'required|string|max:100',
            'objective'    =>'required|in:awareness,reach,traffic,engagement,leads,app_installs,video_views,conversions',
            'daily_budget' =>'nullable|numeric|min:500',
            'total_budget' =>'nullable|numeric|min:1000',
            'starts_at'    =>'required|date',
            'ends_at'      =>'nullable|date|after:starts_at',
        ]);
        $user    = Auth::user();
        $account = $user->adAccount ?? AdAccount::create(['user_id'=>$user->id,'name'=>$user->full_name." - Compte pub"]);
        $campaign = $account->campaigns()->create([...$validated,'user_id'=>$user->id,'status'=>'pending_review']);
        return response()->json($campaign, 201);
    }

    public function storeAdSet(Request $request, AdCampaign $campaign) {
        abort_unless($campaign->user_id === Auth::id(), 403);
        $validated = $request->validate([
            'name'       =>'required|string|max:100',
            'audience'   =>'nullable|array',
            'placements' =>'nullable|array',
            'daily_budget'=>'nullable|numeric',
            'bid_strategy'=>'in:lowest_cost,cost_cap,bid_cap',
        ]);
        $adSet = $campaign->adSets()->create($validated);
        return response()->json($adSet, 201);
    }

    public function storeAd(Request $request, AdSet $adSet) {
        abort_unless($adSet->campaign->user_id === Auth::id(), 403);
        $validated = $request->validate([
            'name'           =>'required|string|max:100',
            'format'         =>'required|in:image,video,carousel,story,collection,reel',
            'headline'       =>'nullable|string|max:40',
            'body'           =>'nullable|string|max:125',
            'cta_button'     =>'nullable|string|max:40',
            'destination_url'=>'nullable|url',
            'media'          =>'nullable|array',
            'media.*'        =>'file|max:51200',
        ]);
        $mediaPaths = [];
        foreach ($request->file('media', []) as $file) {
            $mediaPaths[] = $file->store('ads/'.date('Y/m'), media_disk());
        }
        $ad = $adSet->ads()->create([...$validated,'media'=>$mediaPaths]);
        return response()->json($ad, 201);
    }

    public function boostPost(Request $request, Post $post) {
        abort_unless($post->user_id === Auth::id(), 403);
        $validated = $request->validate([
            'budget'       =>'required|numeric|min:1000',
            'duration_days'=>'required|integer|min:1|max:30',
            'audience'     =>'nullable|array',
        ]);
        $boost = PostBoost::create([...$validated,'post_id'=>$post->id,'user_id'=>Auth::id(),'currency'=>'XOF','status'=>'pending_review']);
        return response()->json($boost, 201);
    }

    public function campaignStats(AdCampaign $campaign) {
        abort_unless($campaign->user_id === Auth::id(), 403);
        return response()->json([
            'impressions' => $campaign->impressions,
            'clicks'      => $campaign->clicks,
            'ctr'         => $campaign->ctr,
            'cpm'         => $campaign->cpm,
            'cpc'         => $campaign->cpc,
            'spent'       => $campaign->total_spent,
            'conversions' => $campaign->conversions,
            'daily'       => [] // À remplir depuis logs d'événements
        ]);
    }
}
