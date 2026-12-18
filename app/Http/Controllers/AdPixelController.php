<?php
namespace App\Http\Controllers;

use App\Models\Ad;
use App\Models\AdAccount;
use App\Models\AdPixel;
use App\Models\AdPixelEvent;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/** Pixels de suivi : gestion par l'annonceur, script de chargement public et réception des événements. */
class AdPixelController extends Controller
{
    private const MAX_PIXELS = 5;

    // ─── Espace annonceur ────────────────────────────────────────────────────
    public function index()
    {
        $account = $this->account();
        $pixels  = $account->pixels()->latest()->get()->each(function (AdPixel $p) {
            $since = now()->subDays(30);
            $p->setAttribute('token_value', $p->token);
            $p->setAttribute('by_event', $p->events()->where('created_at', '>=', $since)->select('event', DB::raw('count(*) as total'), DB::raw('count(distinct visitor_hash) as visitors'), DB::raw('coalesce(sum(value),0) as value'))->groupBy('event')->orderByDesc('total')->get());
            $p->setAttribute('by_ad', $p->events()->whereNotNull('ad_id')->where('created_at', '>=', $since)->select('ad_id', DB::raw('count(*) as total'), DB::raw('coalesce(sum(value),0) as value'))->groupBy('ad_id')->orderByDesc('total')->limit(10)->with('ad:id,headline')->get());
        });
        return view('ads.pixels', compact('account', 'pixels'));
    }

    public function store(Request $request)
    {
        $data    = $request->validate(['name' => 'required|string|max:80']);
        $account = $this->account();
        abort_if($account->pixels()->count() >= self::MAX_PIXELS, 422, 'Maximum '.self::MAX_PIXELS.' pixels par compte publicitaire.');
        $pixel = AdPixel::generateFor($account, $data['name']);
        return response()->json(['id' => $pixel->id, 'pixel_id' => $pixel->pixel_id], 201);
    }

    public function rotateToken(AdPixel $pixel)
    {
        $this->authorizeOwner($pixel);
        $pixel->update(['token' => \Illuminate\Support\Str::random(64)]);
        return response()->json(['rotated' => true]);
    }

    public function destroy(AdPixel $pixel)
    {
        $this->authorizeOwner($pixel);
        $pixel->delete();
        return response()->json(['deleted' => true]);
    }

    private function account(): AdAccount
    {
        $user = Auth::user();
        return AdAccount::firstOrCreate(['user_id' => $user->id], ['name' => $user->full_name.' - Compte publicitaire']);
    }

    private function authorizeOwner(AdPixel $pixel): void
    {
        abort_unless($pixel->account && $pixel->account->user_id === Auth::id(), 403);
    }

    // ─── Public : script de chargement ───────────────────────────────────────
    public function script(string $pixelId)
    {
        abort_unless(AdPixel::where('pixel_id', $pixelId)->exists(), 404);
        $base = rtrim(url('/'), '/');
        $js = <<<JS
(function(w,d){
  var P=%s,B=%s,S;
  try{S=w.localStorage}catch(e){S=null}
  function rnd(){var a=new Uint8Array(12);(w.crypto||w.msCrypto).getRandomValues(a);return Array.prototype.map.call(a,function(x){return ('0'+x.toString(16)).slice(-2)}).join('')}
  /* Consentement : à la charge de l'annonceur (sa propre bannière). window.atxConsent = true | false avant le chargement, ou atx.consent(true|false) ensuite.
     - true  : identifiant de visiteur et origine publicitaire conservés dans le navigateur (localStorage) ;
     - non renseigné : mode sans stockage — rien n'est écrit dans le navigateur du visiteur, un identifiant de la page seulement ;
     - false : aucun événement n'est envoyé et tout ce qui a été stocké est effacé. */
  var consent=w.atxConsent, vid=rnd(), ad='';
  function load(){
    ad=''; var m=/[?&]atx=(\d+)/.exec(w.location.search);
    if(consent===false){try{S&&(S.removeItem('atx_vid'),S.removeItem('atx_ad'))}catch(e){} return}
    if(consent===true&&S){try{var v=S.getItem('atx_vid');if(!v){S.setItem('atx_vid',vid)}else{vid=v}
        if(m){S.setItem('atx_ad',m[1])}ad=S.getItem('atx_ad')||''}catch(e){}}
    else if(m){ad=m[1]}
  }
  load();
  w.atx=function(ev,data){
    if(consent===false)return;
    data=data||{};
    var q='ev='+encodeURIComponent(ev||'PageView')+'&u='+encodeURIComponent(w.location.href.slice(0,500))+'&vid='+vid+(ad?'&ad='+ad:'');
    if(data.value!=null)q+='&v='+encodeURIComponent(data.value);
    if(data.currency)q+='&cur='+encodeURIComponent(data.currency);
    (new Image()).src=B+'/px/'+P+'/event?'+q;
  };
  w.atx.consent=function(ok){var first=consent===undefined;consent=ok===true?true:ok===false?false:undefined;load();if(first&&consent===true)w.atx('PageView')};
  w.atx('PageView');
})(window,document);
JS;
        $js = sprintf($js, json_encode($pixelId), json_encode($base));
        return response($js, 200, ['Content-Type' => 'application/javascript; charset=utf-8', 'Cache-Control' => 'public, max-age=3600', 'Access-Control-Allow-Origin' => '*']);
    }

    // ─── Public : réception d'un événement (navigateur : image 1×1 ; serveur : jeton Bearer) ──
    public function event(Request $request, string $pixelId)
    {
        $pixel = AdPixel::where('pixel_id', $pixelId)->first();
        $gif   = base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7');
        $reply = fn (int $status = 200) => response($request->isMethod('GET') ? $gif : '', $request->isMethod('GET') ? 200 : $status, [
            'Content-Type' => $request->isMethod('GET') ? 'image/gif' : 'text/plain', 'Cache-Control' => 'no-store', 'Access-Control-Allow-Origin' => '*',
        ]);
        if (! $pixel) return $reply(404);
        if ($request->isMethod('HEAD')) return response('', 200, ['Cache-Control' => 'no-store']);   // un HEAD ne compte pas comme un événement

        $v = validator($request->all(), [
            'ev'  => ['nullable', 'regex:/^[A-Za-z][A-Za-z0-9_]{1,39}$/'],
            'u'   => 'nullable|url|max:500',
            'v'   => 'nullable|numeric|min:0|max:100000000',
            'cur' => 'nullable|alpha|size:3',
            'vid' => ['nullable', 'regex:/^[A-Za-z0-9_-]{8,64}$/'],
            'ad'  => 'nullable|integer',
        ]);
        if ($v->fails()) return $reply(422);

        // Source de confiance : un appel serveur à serveur présente le jeton secret du pixel
        $bearer  = $request->bearerToken();
        $trusted = $bearer && hash_equals($pixel->token, $bearer);
        if ($request->isMethod('POST') && ! $trusted) return $reply(401);

        $vid = $request->input('vid');
        // Sans identifiant de visiteur : empreinte (IP + navigateur) salée, jamais l'IP en clair
        $visitor = hash('sha256', $pixel->pixel_id.'|'.($vid ?: $request->ip().'|'.$request->userAgent()).'|'.config('app.key'));
        $adId    = $request->filled('ad') && Ad::whereKey($request->integer('ad'))->exists() ? $request->integer('ad') : null;

        DB::transaction(function () use ($pixel, $request, $visitor, $adId) {
            AdPixelEvent::create([
                'ad_pixel_id'  => $pixel->id,
                'event'        => $request->input('ev', 'PageView'),
                'url'          => $request->input('u'),
                'value'        => $request->filled('v') ? $request->input('v') : null,
                'currency'     => $request->filled('cur') ? strtoupper($request->input('cur')) : null,
                'visitor_hash' => $visitor,
                'ad_id'        => $adId,
            ]);
            $pixel->increment('events_count', 1, ['last_event_at' => now()]);
        });
        return $reply();
    }
}
