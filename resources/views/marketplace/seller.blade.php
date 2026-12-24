@extends('layouts.app')
@section('title','Mes annonces')
@section('content')
@php
    $statusLabels = \App\Models\MarketplaceListing::STATUSES;
    $offerLabels = \App\Models\MarketplaceOffer::STATUS_LABELS;
    $fmt = fn ($v) => number_format((float) $v, 0, ',', ' ');
@endphp
<div class="max-w-5xl mx-auto px-4 py-6" x-data="sellerPage()">
    <div class="flex items-center justify-between mb-5">
        <h1 class="text-2xl font-bold">{{ __('Mes annonces') }}</h1>
        <a href="{{ route('marketplace.create') }}" class="btn btn-primary">{{ __('+ Nouvelle annonce') }}</a>
    </div>
    <div class="card card-flush divide-y" style="--tw-divide-opacity:1">
        @forelse($listings as $l)
        <div class="p-0">
        <a href="{{ route('marketplace.show', $l) }}" class="flex items-center gap-3 p-3 hover:bg-hover">
            <img src="{{ $l->first_image_url ?? '/images/placeholder.svg' }}" class="w-16 h-16 rounded object-cover">
            <div class="flex-1 min-w-0"><div class="font-semibold truncate-1">{{ $l->title }}</div>
                <div class="text-sm text-muted">{{ $fmt($l->price) }} XOF · {{ $l->views_count }} vues · {{ $l->saves_count }} ★ · {{ $l->offers_count }} offre(s)@if($l->open_offers_count) · <b class="text-primary">{{ $l->open_offers_count }} à traiter</b>@endif</div></div>
            <span class="badge {{ $l->status==='active' ? 'badge-success' : 'badge-muted' }}">{{ $statusLabels[$l->status] ?? $l->status }}</span>
        </a>
            {{-- Booster depuis « Mes annonces » : plus besoin d'ouvrir l'annonce pour trouver le bouton --}}
            @if($l->status === 'active')
            @php($bEnCours = $l->runningBoost())
            <div class="flex items-center gap-2 px-3 pb-3 -mt-1">
                <button type="button" class="btn btn-primary btn-sm boost-open" data-min="{{ config('monetization.ads.boost_min_budget') }}" data-cpm="{{ config('monetization.ads.cpm') }}" data-phone="{{ auth()->user()->phone }}"
                        onclick="openBoost({{ $l->id }}, '{{ route('marketplace.boost', $l) }}')">
                    <x-icon name="rocket" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ $bEnCours ? 'Recharger le boost' : 'Booster' }}
                </button>
                @if($bEnCours)
                <span class="text-xs" style="color:var(--c-primary)">en diffusion jusqu'au {{ $bEnCours->ends_at->translatedFormat('d/m à H:i') }}</span>
                @else
                <span class="text-xs text-muted">{{ __('dès') }} {{ number_format(config('monetization.ads.boost_min_budget'),0,',',' ') }} {{ __('XOF, remonte en tête et paraît dans le fil') }}</span>
                @endif
            </div>
            @endif
        </div>
        @empty
        <div class="p-10 text-center text-muted">{{ __('Vous n\'avez encore rien mis en vente.') }}</div>
        @endforelse
    </div>
    <div class="mt-4">{{ $listings->links() }}</div>

    <h2 class="text-lg font-bold mt-8 mb-3">{{ __('Offres reçues') }}</h2>
    <div class="card card-flush divide-y" id="offers-received">
        @forelse($received as $o)
        <div class="flex flex-wrap items-center gap-3 p-3">
            <img src="{{ $o->buyer->avatar_url ?? '/images/default-avatar.svg' }}" class="avatar avatar-sm">
            <div class="flex-1 min-w-0 text-sm"><b>{{ $o->buyer->full_name }}</b> {{ __('propose') }} <b>{{ $fmt($o->amount) }} XOF</b> pour « {{ $o->listing->title }} »
                <span class="badge badge-muted">{{ $offerLabels[$o->status] }}</span>
                @if($o->status==='countered')<span class="text-muted">(contre-offre {{ $fmt($o->counter_amount) }} XOF)</span>@endif
                @if($o->message)<div class="text-muted truncate-1">{{ $o->message }}</div>@endif</div>
            @if($o->status==='pending' && $o->listing->status==='active')
            <div class="flex gap-2">
                <button class="btn btn-primary btn-sm" x-on:click="respond({{ $o->id }}, 'accept')">{{ __('Accepter') }}</button>
                <button class="btn btn-ghost btn-sm" x-on:click="counter({{ $o->id }}, {{ (int) $o->listing->price }})">{{ __('Contre-offre') }}</button>
                <button class="btn btn-ghost btn-sm" x-on:click="respond({{ $o->id }}, 'decline')">{{ __('Refuser') }}</button>
            </div>
            @endif
            <span class="text-xs text-muted whitespace-nowrap">{{ $o->created_at->diffForHumans() }}</span>
        </div>
        @empty
        <div class="p-6 text-center text-muted text-sm">{{ __('Aucune offre pour l\'instant.') }}</div>
        @endforelse
    </div>

    <h2 class="text-lg font-bold mt-8 mb-3">{{ __('Offres que j\'ai envoyées') }}</h2>
    <div class="card card-flush divide-y" id="offers-sent">
        @forelse($sent as $o)
        <div class="flex flex-wrap items-center gap-3 p-3">
            <img src="{{ $o->listing->first_image_url ?? '/images/placeholder.svg' }}" class="w-10 h-10 rounded object-cover">
            <div class="flex-1 min-w-0 text-sm">
                <a href="{{ route('marketplace.show', $o->listing) }}" class="font-semibold">{{ $o->listing->title }}</a>
                <div class="text-muted">Mon offre : {{ $fmt($o->amount) }} XOF · <span class="badge badge-muted">{{ $offerLabels[$o->status] }}</span>
                    @if($o->status==='countered') · contre-offre <b>{{ $fmt($o->counter_amount) }} XOF</b>@endif</div>
            </div>
            @if($o->status==='countered')
            <div class="flex gap-2">
                <button class="btn btn-primary btn-sm" x-on:click="respond({{ $o->id }}, 'accept')">{{ __('Accepter') }}</button>
                <button class="btn btn-ghost btn-sm" x-on:click="respond({{ $o->id }}, 'decline')">{{ __('Refuser') }}</button>
            </div>
            @elseif($o->status==='pending')
            <button class="btn btn-ghost btn-sm" x-on:click="respond({{ $o->id }}, 'withdraw')">{{ __('Retirer') }}</button>
            @endif
        </div>
        @empty
        <div class="p-6 text-center text-muted text-sm">{{ __('Vous n\'avez fait aucune offre.') }}</div>
        @endforelse
    </div>
</div>
@push('scripts')
<script>
function sellerPage(){
    return {
        async respond(id, action){ if(action==='decline' && !window.confirm('Refuser cette offre ?')) return; await window.act(`/marketplace-offers/${id}`,'POST',{action}); location.reload(); },
        async counter(id, price){ const v = window.prompt('Montant de votre contre-offre (XOF) :', price); if(!v) return; await window.act(`/marketplace-offers/${id}`,'POST',{action:'counter',counter_amount:Number(v)}); location.reload(); },
    };
}
</script>
@endpush
@endsection
