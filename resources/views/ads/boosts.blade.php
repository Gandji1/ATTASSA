@extends('layouts.app')
@section('title','Mes boosts')
@section('content')
@php
    $etats = ['active'=>[__('En diffusion'),'badge-success'],'paused'=>[__('En pause'),'badge-warning'],'pending_review'=>[__('En examen'),'badge-warning'],'completed'=>[__('Terminé'),'badge-muted'],'cancelled'=>[__('Arrêté'),'badge-muted'],'rejected'=>[__('Refusé'),'badge-danger']];
    $cpm = (float) config('monetization.ads.cpm');
@endphp
<div class="max-w-3xl mx-auto px-4 py-6" x-data="boostsPage()">
    <div class="flex items-center justify-between mb-4 gap-2 flex-wrap">
        <h1 class="text-2xl font-bold"><x-icon name="rocket" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Mes boosts') }}</h1>
        <a href="{{ route('ads.dashboard') }}" class="btn-ghost text-sm"><x-icon name="megaphone" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Campagnes') }}</a>
    </div>
    <div class="grid grid-cols-2 md:grid-cols-4 gap-3 mb-5">
        <div class="card card-body text-center"><p class="text-xl font-bold text-primary">{{ number_format($totals['reach'],0,',',' ') }}</p><p class="text-xs text-muted">{{ __('Personnes atteintes') }}</p></div>
        <div class="card card-body text-center"><p class="text-xl font-bold">{{ number_format($totals['clicks'],0,',',' ') }}</p><p class="text-xs text-muted">{{ __('Clics') }}</p></div>
        <div class="card card-body text-center"><p class="text-xl font-bold">{{ number_format($totals['spent'],0,',',' ') }}</p><p class="text-xs text-muted">{{ __('XOF dépensés') }}</p></div>
        <div class="card card-body text-center"><p class="text-xl font-bold text-green-600">{{ number_format($wallet->partArgent(),0,',',' ') }}</p><p class="text-xs font-bold text-amber-700">🎁 {{ __('Dotation') }} : {{ number_format($wallet->partDotation(),0,',',' ') }}</p><p class="text-xs text-muted">{{ __('XOF disponibles ·') }} <a class="underline" href="{{ route('wallet.index') }}">{{ __('recharger') }}</a></p></div>
    </div>
    <p class="text-sm text-muted mb-4">{{ __('Pour booster : appuyez sur') }} <b><x-icon name="rocket" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Booster') }}</b> {{ __('sous une de vos publications publiques (ou dans son menu') }} <b>⋯</b>{{ __('), à partir de') }} {{ number_format(config('monetization.ads.boost_min_budget'),0,',',' ') }} {{ __('XOF. Le budget est retenu sur votre portefeuille ; ce qui n\'est pas dépensé vous est remboursé automatiquement.') }}</p>

    @forelse($boosts as $b)
    @php [$libelle, $classe] = $etats[$b->status] ?? [$b->status, 'badge-muted']; $pct = $b->budget_held > 0 ? min(100, round((float) $b->spent / (float) $b->budget_held * 100)) : 0; $ctr = $b->impressions ? round($b->clicks / $b->impressions * 100, 1) : 0; @endphp
    <div class="card card-body mb-3" data-boost="{{ $b->id }}">
        <div class="flex items-start justify-between gap-3">
            <div class="min-w-0">
                @if($b->listing_id)
                <a href="{{ route('marketplace.show', $b->listing_id) }}" class="font-semibold underline truncate block"><x-icon name="cart" class="inline-block w-[1em] h-[1em] align-[-0.15em]" /> {{ $b->listing?->title ?? 'Annonce #'.$b->listing_id }}</a>
                @else
                <a href="{{ route('posts.show', $b->post_id) }}" class="font-semibold underline truncate block">{{ \Illuminate\Support\Str::limit(strip_tags($b->post?->content ?: 'Publication #'.$b->post_id), 70) }}</a>
                @endif
                <p class="text-xs text-muted mt-0.5">{{ number_format($b->budget,0,',',' ') }} XOF · {{ $b->durationLabel() }}
                    @if($b->status==='active' && $b->ends_at) · fin {{ $b->ends_at->diffForHumans() }} @endif
                    @if($b->status==='pending_review') · examiné par l'équipe sous peu @endif
                    @if($b->rejection_reason) · {{ $b->rejection_reason }} @endif
                    @if($b->topups_count) · rechargé {{ $b->topups_count }} fois @endif</p>
                @if($b->objective && isset(\App\Services\Ads\AdService::OBJECTIFS[$b->objective]))
                <p class="text-xs text-muted mt-0.5">Objectif : {{ \App\Services\Ads\AdService::OBJECTIFS[$b->objective][0] }}
                    @if($b->reach_goal) · {{ number_format($b->reach_goal, 0, ',', ' ') }} personnes visées @endif</p>
                @endif
                <p class="text-xs text-muted mt-0.5"><x-icon name="users" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> Public : {{ \App\Services\Ads\AudienceTargeting::summary($b->audience) }}</p>
            </div>
            <span class="badge {{ $classe }}">{{ $libelle }}</span>
        </div>
        <div class="h-2 rounded-full mt-3 overflow-hidden" style="background:var(--c-hover)"><div class="h-2 rounded-full" style="width:{{ $pct }}%;background:var(--c-primary,#1877f2)"></div></div>
        <div class="grid grid-cols-4 gap-2 text-center mt-3">
            <div><b>{{ number_format($b->reach,0,',',' ') }}</b><p class="text-[11px] text-muted">{{ __('Atteints') }}</p></div>
            <div><b>{{ number_format($b->impressions,0,',',' ') }}</b><p class="text-[11px] text-muted">{{ __('Affichages') }}</p></div>
            <div><b>{{ number_format($b->clicks,0,',',' ') }}</b><p class="text-[11px] text-muted">{{ __('Clics (') }}{{ $ctr }} %)</p></div>
            <div><b>{{ number_format($b->spent,0,',',' ') }}</b><p class="text-[11px] text-muted">{{ __('XOF dépensés') }}</p></div>
        </div>
        {{-- WhatsApp : numéro qui reçoit les messages des personnes qui voient le boost --}}
        <div class="mt-3 text-sm flex items-center gap-2 flex-wrap" x-data="{ edit:false, num:@js($b->whatsapp_number ?? ''), msg:@js($b->whatsapp_message ?? ''), saved:@js($b->whatsapp_number ?? ''), busy:false, err:'' }">
            <x-icon name="whatsapp" class="w-4 h-4" style="color:#25d366" />
            <span x-show="saved" x-cloak>{{ __('WhatsApp :') }} <b x-text="saved"></b> · {{ number_format($b->whatsapp_clicks,0,',',' ') }} clic{{ $b->whatsapp_clicks > 1 ? 's' : '' }}</span>
            <span x-show="!saved" class="text-muted">{{ __('Aucun numéro WhatsApp : personne ne peut vous écrire depuis ce boost.') }}</span>
            @if(in_array($b->status,['active','paused','pending_review']))
            <button type="button" class="btn-ghost text-sm" @click="edit=!edit" x-text="saved ? trad('Modifier') : 'Ajouter un numéro'"></button>
            <div x-show="edit" x-cloak class="w-full grid gap-2 mt-1">
                <input x-model="num" type="tel" inputmode="tel" class="input-field" placeholder="+229 97 00 00 00" maxlength="30" aria-label="{{ __('Numéro WhatsApp') }}">
                <input x-model="msg" class="input-field" placeholder="{{ __('Message d\'accueil (facultatif)') }}" maxlength="160" aria-label="{{ __('Message d\'accueil') }}">
                <p class="text-xs" style="color:#dc2626" x-show="err" x-text="err"></p>
                <div class="flex gap-2"><button type="button" class="btn-primary text-sm" :disabled="busy" @click="busy=true;err='';fetch('{{ route('ads.boosts.whatsapp', $b) }}',{method:'POST',headers:{'Accept':'application/json','Content-Type':'application/json','X-CSRF-TOKEN':window.csrfToken},body:JSON.stringify({whatsapp_number:num,whatsapp_message:msg})}).then(async r=>{const d=await r.json().catch(()=>({}));if(!r.ok){err=d.message||'Numéro invalide.';return}saved=d.whatsapp_number||'';num=saved;edit=false;window.toast&&toast(saved?'Numéro WhatsApp enregistré.':'Numéro WhatsApp retiré.','success')}).finally(()=>busy=false)">{{ __('Enregistrer') }}</button>
                <button type="button" class="btn-ghost text-sm" @click="num='';msg=''">{{ __('Vider (retirer WhatsApp)') }}</button></div>
            </div>
            @endif
        </div>
        <div class="flex gap-2 mt-3 flex-wrap">
            @if($b->status==='active')<button class="btn-ghost text-sm" @click="act({{ $b->id }},'pause')">{{ __('⏸ Pause') }}</button>@endif
            @if($b->status==='paused')<button class="btn-primary text-sm" @click="act({{ $b->id }},'resume')"><x-icon name="play" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Reprendre') }}</button>@endif
            @if(in_array($b->status,['active','paused','pending_review']))<button class="btn-ghost text-sm" style="color:#dc2626" @click="if(confirm('Arrêter ce boost ? Le reliquat est remboursé sur votre portefeuille.')) act({{ $b->id }},'cancel')">{{ __('⏹ Arrêter et me rembourser') }}</button>@endif
            <button class="btn-ghost text-sm" @click="detail({{ $b->id }})"><x-icon name="trending" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Détail par jour') }}</button>
        </div>
        <div x-show="open==={{ $b->id }}" x-cloak class="mt-3 text-sm">
            <template x-if="rows.length===0"><p class="text-muted">{{ __('Pas encore de données.') }}</p></template>
            <table class="w-full" x-show="rows.length"><thead><tr class="text-muted"><th class="text-left">{{ __('Jour') }}</th><th class="text-right">{{ __('Affichages') }}</th><th class="text-right">{{ __('Clics') }}</th><th class="text-right">{{ __('XOF') }}</th></tr></thead>
                <tbody><template x-for="r in rows" :key="r.date"><tr><td x-text="r.date"></td><td class="text-right" x-text="r.impressions"></td><td class="text-right" x-text="r.clicks"></td><td class="text-right" x-text="Math.round(r.spent)"></td></tr></template></tbody></table>
        </div>
    </div>
    @empty
    <div class="card card-body text-center text-muted py-10">{{ __('Aucun boost pour l\'instant. Faites connaître une publication à plus de monde dès') }} {{ number_format(config('monetization.ads.boost_min_budget'),0,',',' ') }} {{ __('XOF, pour 30 minutes ou plus.') }}</div>
    @endforelse
</div>
<script>
function boostsPage(){return{open:null,rows:[],
 async act(id,a){const r=await fetch('/ads/boosts/'+id+'/'+a,{method:'POST',headers:{'Accept':'application/json','X-CSRF-TOKEN':window.csrfToken}});if(r.ok)location.reload();else{const d=await r.json().catch(()=>({}));alert(d.message||'Action impossible.')}},
 async detail(id){if(this.open===id){this.open=null;return}const r=await fetch('/ads/boosts/'+id+'/stats',{headers:{'Accept':'application/json'}});const d=await r.json();this.rows=d.daily||[];this.open=id}}}
</script>
@endsection
