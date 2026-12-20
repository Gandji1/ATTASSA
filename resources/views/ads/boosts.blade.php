@extends('layouts.app')
@section('title','Mes boosts')
@section('content')
@php
    $etats = ['active'=>['En diffusion','badge-success'],'paused'=>['En pause','badge-warning'],'pending_review'=>['En examen','badge-warning'],'completed'=>['Terminé','badge-muted'],'cancelled'=>['Arrêté','badge-muted'],'rejected'=>['Refusé','badge-danger']];
    $cpm = (float) config('monetization.ads.cpm');
@endphp
<div class="max-w-3xl mx-auto px-4 py-6" x-data="boostsPage()">
    <div class="flex items-center justify-between mb-4 gap-2 flex-wrap">
        <h1 class="text-2xl font-bold"><x-icon name="rocket" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> Mes boosts</h1>
        <a href="{{ route('ads.dashboard') }}" class="btn-ghost text-sm"><x-icon name="megaphone" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> Campagnes</a>
    </div>
    <div class="grid grid-cols-2 md:grid-cols-4 gap-3 mb-5">
        <div class="card card-body text-center"><p class="text-xl font-bold text-primary">{{ number_format($totals['reach'],0,',',' ') }}</p><p class="text-xs text-muted">Personnes atteintes</p></div>
        <div class="card card-body text-center"><p class="text-xl font-bold">{{ number_format($totals['clicks'],0,',',' ') }}</p><p class="text-xs text-muted">Clics</p></div>
        <div class="card card-body text-center"><p class="text-xl font-bold">{{ number_format($totals['spent'],0,',',' ') }}</p><p class="text-xs text-muted">XOF dépensés</p></div>
        <div class="card card-body text-center"><p class="text-xl font-bold text-green-600">{{ number_format($wallet->balance,0,',',' ') }}</p><p class="text-xs text-muted">XOF disponibles · <a class="underline" href="{{ route('wallet.index') }}">recharger</a></p></div>
    </div>
    <p class="text-sm text-muted mb-4">Pour booster : ouvrez le menu <b>⋯</b> d'une de vos publications publiques → <b><x-icon name="rocket" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> Booster</b>, à partir de {{ number_format(config('monetization.ads.boost_min_budget'),0,',',' ') }} XOF. Le budget est retenu sur votre portefeuille ; ce qui n'est pas dépensé vous est remboursé automatiquement.</p>

    @forelse($boosts as $b)
    @php [$libelle, $classe] = $etats[$b->status] ?? [$b->status, 'badge-muted']; $pct = $b->budget_held > 0 ? min(100, round((float) $b->spent / (float) $b->budget_held * 100)) : 0; $ctr = $b->impressions ? round($b->clicks / $b->impressions * 100, 1) : 0; @endphp
    <div class="card card-body mb-3" data-boost="{{ $b->id }}">
        <div class="flex items-start justify-between gap-3">
            <div class="min-w-0">
                <a href="{{ route('posts.show', $b->post_id) }}" class="font-semibold underline truncate block">{{ \Illuminate\Support\Str::limit(strip_tags($b->post?->content ?: 'Publication #'.$b->post_id), 70) }}</a>
                <p class="text-xs text-muted mt-0.5">{{ number_format($b->budget,0,',',' ') }} XOF · {{ $b->duration_days }} j
                    @if($b->status==='active' && $b->ends_at) · fin {{ $b->ends_at->diffForHumans() }} @endif
                    @if($b->status==='pending_review') · examiné par l'équipe sous peu @endif
                    @if($b->rejection_reason) · {{ $b->rejection_reason }} @endif</p>
            </div>
            <span class="badge {{ $classe }}">{{ $libelle }}</span>
        </div>
        <div class="h-2 rounded-full mt-3 overflow-hidden" style="background:var(--c-hover)"><div class="h-2 rounded-full" style="width:{{ $pct }}%;background:var(--c-primary,#1877f2)"></div></div>
        <div class="grid grid-cols-4 gap-2 text-center mt-3">
            <div><b>{{ number_format($b->reach,0,',',' ') }}</b><p class="text-[11px] text-muted">Atteints</p></div>
            <div><b>{{ number_format($b->impressions,0,',',' ') }}</b><p class="text-[11px] text-muted">Affichages</p></div>
            <div><b>{{ number_format($b->clicks,0,',',' ') }}</b><p class="text-[11px] text-muted">Clics ({{ $ctr }} %)</p></div>
            <div><b>{{ number_format($b->spent,0,',',' ') }}</b><p class="text-[11px] text-muted">XOF dépensés</p></div>
        </div>
        <div class="flex gap-2 mt-3 flex-wrap">
            @if($b->status==='active')<button class="btn-ghost text-sm" @click="act({{ $b->id }},'pause')">⏸ Pause</button>@endif
            @if($b->status==='paused')<button class="btn-primary text-sm" @click="act({{ $b->id }},'resume')"><x-icon name="play" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> Reprendre</button>@endif
            @if(in_array($b->status,['active','paused','pending_review']))<button class="btn-ghost text-sm" style="color:#dc2626" @click="if(confirm('Arrêter ce boost ? Le reliquat est remboursé sur votre portefeuille.')) act({{ $b->id }},'cancel')">⏹ Arrêter et me rembourser</button>@endif
            <button class="btn-ghost text-sm" @click="detail({{ $b->id }})"><x-icon name="trending" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> Détail par jour</button>
        </div>
        <div x-show="open==={{ $b->id }}" x-cloak class="mt-3 text-sm">
            <template x-if="rows.length===0"><p class="text-muted">Pas encore de données.</p></template>
            <table class="w-full" x-show="rows.length"><thead><tr class="text-muted"><th class="text-left">Jour</th><th class="text-right">Affichages</th><th class="text-right">Clics</th><th class="text-right">XOF</th></tr></thead>
                <tbody><template x-for="r in rows" :key="r.date"><tr><td x-text="r.date"></td><td class="text-right" x-text="r.impressions"></td><td class="text-right" x-text="r.clicks"></td><td class="text-right" x-text="Math.round(r.spent)"></td></tr></template></tbody></table>
        </div>
    </div>
    @empty
    <div class="card card-body text-center text-muted py-10">Aucun boost pour l'instant. Faites connaître une publication à plus de monde dès {{ number_format(config('monetization.ads.boost_min_budget'),0,',',' ') }} XOF.</div>
    @endforelse
</div>
<script>
function boostsPage(){return{open:null,rows:[],
 async act(id,a){const r=await fetch('/ads/boosts/'+id+'/'+a,{method:'POST',headers:{'Accept':'application/json','X-CSRF-TOKEN':window.csrfToken}});if(r.ok)location.reload();else{const d=await r.json().catch(()=>({}));alert(d.message||'Action impossible.')}},
 async detail(id){if(this.open===id){this.open=null;return}const r=await fetch('/ads/boosts/'+id+'/stats',{headers:{'Accept':'application/json'}});const d=await r.json();this.rows=d.daily||[];this.open=id}}}
</script>
@endsection
