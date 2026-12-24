<?php
namespace App\Http\Controllers;
use App\Models\AdAccount;
use App\Models\AdCampaign;
use App\Models\AdSet;
use App\Models\Ad;
use App\Models\PostBoost;
use App\Models\Post;
use App\Services\Ads\AdService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AdController extends Controller
{
    public function dashboard() {
        $user    = Auth::user();
        $account = $user->adAccount ?? AdAccount::create(['user_id'=>$user->id,'name'=>$user->full_name." - Compte publicitaire"]);
        $campaigns = $account->campaigns()->with('adSets.ads')->latest()->paginate(10);
        $wallet = \App\Models\Wallet::forUser($user);
        return view('ads.dashboard', compact('account','campaigns','wallet'));
    }

    /**
     * Création d'une campagne complète (campagne + ensemble + annonce) : le budget total est retenu
     * sur le portefeuille, la campagne passe en modération puis est diffusée une fois approuvée.
     */
    public function storeCampaign(Request $request, AdService $ads) {
        $v = $request->validate([
            'name'            => 'required|string|max:100',
            'objective'       => 'required|in:awareness,reach,traffic,engagement,leads,app_installs,video_views,conversions',
            'daily_budget'    => 'nullable|numeric|min:500',
            'total_budget'    => 'required|numeric|min:'.config('monetization.ads.min_budget').'|max:5000000',
            'starts_at'       => 'required|date|after_or_equal:today',
            'ends_at'         => 'nullable|date|after:starts_at',
            'headline'        => 'required|string|max:40',
            'body'            => 'nullable|string|max:125',
            'cta_button'      => 'nullable|string|max:40',
            'destination_url' => 'nullable|url:http,https|max:500',
            'format'          => 'nullable|in:image,video',
            'media'           => 'nullable|array|max:1',
            'media.*'         => 'file|mimes:jpg,jpeg,png,webp,mp4,webm|max:51200',
            'audience'        => 'nullable|array',
            'audience.gender' => 'nullable|in:all,male,female',
            'audience.age_min'=> 'nullable|integer|min:13|max:100',
            'audience.age_max'=> 'nullable|integer|min:13|max:100',
            'audience.cities' => 'nullable|array|max:20',
            'audience.cities.*' => 'nullable|string|max:80',
            'bid_amount'      => 'nullable|numeric|min:1',
        ]);
        abort_if(in_array($v['objective'], ['traffic','leads','conversions','app_installs'], true) && empty($v['destination_url']), 422, 'Une adresse de destination est requise pour cet objectif.');
        abort_if(isset($v['daily_budget']) && $v['daily_budget'] > $v['total_budget'], 422, 'Le budget journalier ne peut pas dépasser le budget total.');

        $paths = [];
        foreach ($request->file('media', []) as $file) {
            $paths[] = app(\App\Services\ImageProcessor::class)->storePath($file, 'ads/'.date('Y/m'), 'ad');
        }

        // Le format se déduit du fichier envoyé : une vidéo est aussi diffusée avant les vidéos populaires et entre les reels
        $format = $v['format'] ?? (collect($paths)->contains(fn ($f) => preg_match('/\.(mp4|webm)$/i', $f)) ? 'video' : 'image');

        $campaign = $ads->createCampaign(Auth::user(),
            ['name'=>$v['name'],'objective'=>$v['objective'],'daily_budget'=>$v['daily_budget'] ?? null,'total_budget'=>$v['total_budget'],'starts_at'=>$v['starts_at'],'ends_at'=>$v['ends_at'] ?? null],
            ['name'=>$v['name'].' — ensemble','audience'=>$v['audience'] ?? null,'placements'=>$format === 'video' ? ['feed', 'video'] : ['feed'],'bid_amount'=>$v['bid_amount'] ?? null],
            ['name'=>$v['name'].' — annonce','format'=>$format,'headline'=>$v['headline'],'body'=>$v['body'] ?? null,'cta_button'=>$v['cta_button'] ?? null,'destination_url'=>$v['destination_url'] ?? null,'media'=>$paths]
        );
        \App\Models\Ad::whereHas('adSet', fn ($q) => $q->where('campaign_id', $campaign->id))->get()->each(fn ($ad) => $this->transcodeVideos($ad));
        return response()->json($campaign, 201);
    }

    /** Convertit les vidéos d'une annonce en MP4 720 p (file « media »). */
    private function transcodeVideos(\App\Models\Ad $ad): void
    {
        foreach (($ad->media ?? []) as $i => $path) {
            if (\App\Jobs\ProcessStoredVideoJob::isVideoPath($path)) \App\Jobs\ProcessStoredVideoJob::dispatch(\App\Models\Ad::class, $ad->id, $i)->afterCommit();
        }
    }

    public function campaignAction(Request $request, AdCampaign $campaign, AdService $ads) {
        abort_unless($campaign->user_id === Auth::id(), 403);
        $action = $request->validate(['action'=>'required|in:pause,resume,cancel'])['action'];
        return response()->json($ads->changeCampaignStatus($campaign, $action)->only(['id','status']));
    }

    /** Pause, reprise ou arrêt (remboursement du reliquat) d'un de mes boosts. */
    public function boostAction(Request $request, PostBoost $boost, AdService $ads, ?string $action = null) {
        abort_unless($boost->user_id === Auth::id(), 403);
        $action = $action ?? 'cancel';
        $b = $action === 'cancel' ? $ads->cancelBoost($boost) : $ads->changeBoostStatus($boost, $action);
        return response()->json($b->only(['id','status']));
    }

    /** « Mes boosts » : résultats en direct, pause, reprise, arrêt. */
    public function boosts() {
        $user = Auth::user();
        $boosts = PostBoost::where('user_id', $user->id)->with('post.media', 'listing')->latest()->get();
        $wallet = \App\Models\Wallet::forUser($user);
        $totals = [
            'spent' => (float) $boosts->sum('spent'), 'reach' => (int) $boosts->sum('reach'),
            'clicks' => (int) $boosts->sum('clicks'), 'active' => $boosts->whereIn('status', ['active', 'paused'])->count(),
        ];
        return view('ads.boosts', compact('boosts', 'wallet', 'totals'));
    }

    /** Détail jour par jour d'un boost. */
    public function boostStats(PostBoost $boost) {
        abort_unless($boost->user_id === Auth::id(), 403);
        return response()->json([
            'impressions' => (int) $boost->impressions, 'reach' => (int) $boost->reach, 'clicks' => (int) $boost->clicks,
            'spent' => (float) $boost->spent, 'budget' => (float) $boost->budget_held, 'status' => $boost->status,
            'daily' => \Illuminate\Support\Facades\DB::table('ad_daily_stats')->where('boost_id', $boost->id)->orderBy('stat_date')->get(['stat_date as date','impressions','clicks','spent']),
        ]);
    }

    /** Impression signalée par le navigateur quand l'annonce est réellement visible. */
    public function impression(string $kind, int $id, AdService $ads) {
        return response()->json(['counted' => $ads->recordImpression($kind, $id, Auth::user())]);
    }

    /** Clic : on mesure puis on redirige vers l'adresse de l'annonceur (http/https uniquement). */
    public function click(string $kind, int $id, AdService $ads) {
        $ads->recordClick($kind, $id, Auth::user());
        if ($kind === 'boost') {
            $boost = PostBoost::findOrFail($id);
            return redirect()->route('posts.show', $boost->post_id);
        }
        $ad  = Ad::findOrFail($id);
        $url = (string) $ad->destination_url;
        abort_unless(preg_match('#^https?://#i', $url) && filter_var($url, FILTER_VALIDATE_URL), 404);
        // Attribution : le pixel de l'annonceur retrouve la publicité d'origine grâce à ce paramètre
        $parts = parse_url($url);
        $query = [];
        parse_str($parts['query'] ?? '', $query);
        $query['atx'] = $ad->id;
        $rebuilt = ($parts['scheme'] ?? 'https').'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '').($parts['path'] ?? '/')
            .'?'.http_build_query($query).(isset($parts['fragment']) ? '#'.$parts['fragment'] : '');
        return redirect()->away($rebuilt);
    }

    public function billing() {
        $user    = Auth::user();
        $account = $user->adAccount ?? AdAccount::create(['user_id'=>$user->id,'name'=>$user->full_name.' - Compte publicitaire']);
        $wallet  = \App\Models\Wallet::forUser($user);
        $campaigns = $account->campaigns()->latest()->get();
        $boosts    = PostBoost::where('user_id', $user->id)->latest()->get();
        $enCours   = round($campaigns->whereIn('status',['active','paused','pending_review'])->sum(fn($c)=>(float)$c->budget_held-(float)$c->total_spent)
                   + $boosts->whereIn('status',['active','paused','pending_review'])->sum(fn($b)=>(float)$b->budget_held-(float)$b->spent), 2);
        $ledger = $wallet->transactions()->where(fn($q)=>$q->where('reference','like','ADHOLD-%')->orWhere('reference','like','ADREFUND-%'))->latest()->limit(50)->get();
        return view('ads.billing', compact('account','wallet','campaigns','boosts','enCours','ledger'));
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
            'media.*'        =>'file|mimes:jpg,jpeg,png,webp,gif,mp4,webm|max:51200',
        ]);
        $mediaPaths = [];
        foreach ($request->file('media', []) as $file) {
            $mediaPaths[] = app(\App\Services\ImageProcessor::class)->storePath($file, 'ads/'.date('Y/m'), 'ad');
        }
        $ad = $adSet->ads()->create([...$validated,'media'=>$mediaPaths]);
        $this->transcodeVideos($ad);
        return response()->json($ad, 201);
    }

    /** Règles communes au boost d'une publication et au boost d'une annonce Marketplace. */
    private function boostRules(): array
    {
        return [
            'budget'       =>'required|numeric|min:'.config('monetization.ads.boost_min_budget').'|max:2000000',
            'duration_days'=>'required_without:duration_minutes|nullable|integer|min:1|max:'.config('monetization.ads.boost_max_days', 30),
            'duration_minutes'=>'required_without:duration_days|nullable|integer|min:'.config('monetization.ads.boost_min_minutes', 30).'|max:'.(config('monetization.ads.boost_max_days', 30) * 1440),
            'audience'     =>'nullable|array',
            'audience.gender' => 'nullable|in:all,male,female',
            'audience.age_min' => 'nullable|integer|min:13|max:90',
            'audience.age_max' => 'nullable|integer|min:13|max:90',
            'audience.cities'  => 'nullable|array|max:10',
            'audience.cities.*' => 'nullable|string|max:60',
            'audience.countries' => 'nullable|array|max:20', 'audience.countries.*' => 'string|max:3',
            'audience.regions' => 'nullable|array|max:20', 'audience.regions.*' => 'string|max:30',
            'audience.categories' => 'nullable|array|max:10', 'audience.categories.*' => 'string|max:30',
            'audience.interests' => 'nullable|array|max:12', 'audience.interests.*' => 'string|max:30',
            'objective'    => 'nullable|in:'.implode(',', array_keys(\App\Services\Ads\AdService::OBJECTIFS)),
            'reach_goal'   => 'nullable|integer|min:1|max:5000000',
            'whatsapp_number'  => 'nullable|string|max:30',
            'whatsapp_message' => 'nullable|string|max:160',
        ];
    }

    public function boostPost(Request $request, Post $post, AdService $ads) {
        abort_unless($post->user_id === Auth::id(), 403);
        abort_if($post->attachable_type === \App\Models\MarketplaceListing::class, 422, 'Pour booster une annonce, ouvrez-la sur Marketplace et appuyez sur « Booster cette annonce ».');
        $validated = $request->validate($this->boostRules());
        $wa = $this->cleanWhatsapp($validated['whatsapp_number'] ?? null);
        $boost = $ads->createBoost(Auth::user(), $post, (float) $validated['budget'], (int) ($validated['duration_minutes'] ?? ($validated['duration_days'] * 1440)), $validated['audience'] ?? null, $wa, $wa ? $this->cleanMessage($validated['whatsapp_message'] ?? null) : null, null, $validated['objective'] ?? null, isset($validated['reach_goal']) ? (int) $validated['reach_goal'] : null);
        return response()->json($boost->only(['id','status','budget','duration_days','duration_minutes','starts_at','ends_at','topups_count']), 201);
    }

    /**
     * Booster une annonce Marketplace : c'est ce qui la fait paraître dans le fil d'actualité (en plus de Marketplace où elle remonte).
     * La carte de l'annonce est créée dans le fil le temps du boost, puis retirée dès qu'il s'arrête.
     */
    public function boostListing(Request $request, \App\Models\MarketplaceListing $listing, AdService $ads) {
        abort_unless($listing->user_id === Auth::id(), 403);
        abort_unless($listing->status === 'active', 422, 'Seule une annonce en ligne peut être boostée.');
        $validated = $request->validate($this->boostRules());
        $wa = $this->cleanWhatsapp($validated['whatsapp_number'] ?? null);
        $feed = app(\App\Services\FeedAnnouncementService::class);
        $post = $feed->publish($listing, false, true);
        abort_unless($post, 422, 'Cette annonce ne peut pas être diffusée dans le fil.');
        try {
            $boost = $ads->createBoost(Auth::user(), $post, (float) $validated['budget'], (int) ($validated['duration_minutes'] ?? ($validated['duration_days'] * 1440)), $validated['audience'] ?? null, $wa, $wa ? $this->cleanMessage($validated['whatsapp_message'] ?? null) : null, $listing->id, $validated['objective'] ?? null, isset($validated['reach_goal']) ? (int) $validated['reach_goal'] : null);
        } catch (\Throwable $e) {
            if (! $listing->hasLiveBoost()) $feed->retract($listing);   // le boost n'a pas démarré : la carte ne reste pas dans le fil
            throw $e;
        }
        return response()->json($boost->only(['id','status','budget','duration_days','duration_minutes','starts_at','ends_at','topups_count']) + ['listing_id' => $listing->id], 201);
    }

    /** Numéro WhatsApp saisi → forme « +indicatif… » ; 422 si ce n'est pas un numéro. */
    private function cleanWhatsapp(?string $raw): ?string
    {
        if (trim((string) $raw) === '') return null;
        $n = \App\Support\Phone::normalize($raw);
        abort_if($n === null, 422, 'Numéro WhatsApp invalide : écrivez-le avec l\'indicatif du pays (ex. +229 97 00 00 00).');
        return $n;
    }

    private function cleanMessage(?string $m): ?string
    {
        $m = trim(strip_tags((string) $m));
        return $m === '' ? null : mb_substr($m, 0, 160);
    }

    /** Modifier (ou retirer) le numéro WhatsApp d'un de mes boosts, même en cours de diffusion. */
    public function boostWhatsapp(Request $request, PostBoost $boost) {
        abort_unless($boost->user_id === Auth::id(), 403);
        $v = $request->validate(['whatsapp_number' => 'nullable|string|max:30', 'whatsapp_message' => 'nullable|string|max:160']);
        $wa = $this->cleanWhatsapp($v['whatsapp_number'] ?? null);
        $boost->update(['whatsapp_number' => $wa, 'whatsapp_message' => $wa ? $this->cleanMessage($v['whatsapp_message'] ?? null) : null]);
        return response()->json($boost->only(['id', 'whatsapp_number', 'whatsapp_message']));
    }

    /** Clic sur « Écrire sur WhatsApp » : compté, puis redirection vers la conversation (ouvert aussi aux visiteurs). */
    public function whatsappClick(PostBoost $boost, AdService $ads) {
        abort_unless($boost->status === 'active', 404);
        $url = $boost->whatsappUrl();
        abort_if($url === null, 404);
        $boost->increment('whatsapp_clicks');
        if (Auth::check()) { try { $ads->recordClick('boost', $boost->id, Auth::user()); } catch (\Throwable $e) { report($e); } }
        return redirect()->away($url);
    }

    /** Choix proposés dans le formulaire de boost (pays, régions, catégories de personnes, centres d'intérêt). */
    public function targetingOptions() {
        return response()->json(\App\Services\Ads\AudienceTargeting::options() + [
            'objectives' => collect(AdService::OBJECTIFS)->map(fn ($v, $k) => ['key' => $k, 'label' => $v[0], 'hint' => $v[1]])->values()->all(),
            'cpm'        => (float) config('monetization.ads.cpm'),
        ]);
    }

    /**
     * Boost déjà en cours sur cette publication : la fenêtre de boost s'en sert pour annoncer que le budget
     * et la durée vont s'ajouter à ce qui reste, au lieu de laisser croire qu'un second boost démarre de zéro.
     */
    public function boostEnCours(Post $post) {
        abort_unless($post->user_id === Auth::id(), 403);
        return $this->etatBoost(\App\Models\PostBoost::where('post_id', $post->id)
            ->whereIn('status', ['active', 'paused', 'pending_review'])->orderByDesc('id')->first());
    }

    /** Même réponse pour une annonce Marketplace : son boost porte sur la carte publiée dans le fil. */
    public function boostListingEnCours(\App\Models\MarketplaceListing $listing) {
        abort_unless($listing->user_id === Auth::id(), 403);
        return $this->etatBoost($listing->boosts()
            ->whereIn('status', ['active', 'paused', 'pending_review'])->orderByDesc('id')->first());
    }

    private function etatBoost(?\App\Models\PostBoost $b) {
        if (! $b) return response()->json(['en_cours' => false]);

        $restant = $b->ends_at ? max(0, (int) now()->diffInMinutes($b->ends_at, false)) : 0;
        return response()->json([
            'en_cours'     => true,
            'statut'       => $b->status,
            'budget'       => (float) $b->budget_held,
            'depense'      => (float) $b->spent,
            'minutes_restantes' => $restant,
            'fin'          => $b->ends_at?->toIso8601String(),
            'rechargements' => (int) $b->topups_count,
            'objectif'     => $b->objective,
            'audience'     => $b->audience,
        ]);
    }

    /** Taille estimée de l'audience pour un ciblage donné (affichée en direct dans le formulaire de boost). */
    public function audienceEstimate(Request $request, \App\Services\Ads\AudienceTargeting $t) {
        $v = $request->validate(['audience' => 'nullable|array']);
        $a = \App\Services\Ads\AudienceTargeting::clean($v['audience'] ?? null);
        $e = $t->estimate($a);
        // Jamais de chiffre exact sous 20 personnes : on ne doit pas pouvoir cibler un individu
        $exact = (int) $e['match'];
        $petit = $e['targeted'] && $exact < 20;
        $e['match'] = $petit ? 0 : $exact;
        $e['match_label'] = $petit ? 'moins de 20' : number_format($exact, 0, ',', ' ');
        $e['summary'] = \App\Services\Ads\AudienceTargeting::summary($a);
        return response()->json($e);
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
            'budget'      => $campaign->budget_held,
            'remaining'   => max((float) $campaign->budget_held - (float) $campaign->total_spent, 0),
            'daily'       => \Illuminate\Support\Facades\DB::table('ad_daily_stats')->where('campaign_id', $campaign->id)->orderBy('stat_date')->get(['stat_date as date','impressions','clicks','spent'])
        ]);
    }
}
