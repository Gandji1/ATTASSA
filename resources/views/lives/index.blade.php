@extends('layouts.app')
@section('title','Lives')
@section('content')
@include('partials.live-icons')
<div class="max-w-5xl mx-auto px-4 py-6" x-data="{ tab: location.hash === '#rediffusions' ? 'replay' : 'all' }">
    <div class="flex flex-wrap items-center justify-between gap-3 mb-5">
        <div>
            <h1 class="text-2xl font-bold">{{ __('Lives en direct') }}</h1>
            <p class="text-sm text-muted">{{ __('Rejoignez un direct, envoyez des cœurs, offrez des cadeaux. Glissez vers le haut pour passer au suivant.') }}</p>
        </div>
        <div class="flex gap-2">
            <a href="{{ route('lives.stats') }}" class="btn btn-ghost">{{ __('Mes statistiques') }}</a>
            <a href="{{ route('lives.create') }}" class="btn btn-primary"><svg class="lv-i lv-i-sm"><use href="#i-video"/></svg> {{ __('Passer en direct') }}</a>
        </div>
    </div>

    <div class="tabs mb-4">
        <button type="button" class="tab" :class="{ active: tab==='all' }" @click="tab='all'">{{ __('Tous les lives') }}</button>
        <button type="button" class="tab" :class="{ active: tab==='fav' }" @click="tab='fav'"><svg class="lv-i lv-i-sm lv-c-star lv-i-fill"><use href="#i-star"/></svg> {{ __('Favoris') }}</button>
        <button type="button" class="tab" :class="{ active: tab==='replay' }" @click="tab='replay'"><svg class="lv-i lv-i-sm"><use href="#i-play"/></svg> {{ __('Rediffusions') }}</button>
    </div>

    <div x-show="tab==='replay'" x-cloak data-replays>
        @include('partials.live-my-replays')
        @include('partials.live-replays-grid')
    </div>

    @if($scheduled->count())
    <div class="card card-body mb-5">
        <div class="font-semibold mb-2"><svg class="lv-i lv-i-sm"><use href="#i-calendar"/></svg> {{ __('Vos lives programmés') }}</div>
        @foreach($scheduled as $s)
        <div class="flex items-center gap-3 py-1 text-sm">
            <span class="flex-1 truncate">{{ $s->title ?: 'Live sans titre' }} · {{ $s->scheduled_at?->format('d/m à H:i') }}</span>
            <a href="{{ route('lives.show', $s) }}" class="btn btn-primary btn-sm">{{ __('Ouvrir') }}</a>
        </div>
        @endforeach
    </div>
    @endif

    <div x-show="tab!=='replay'" data-direct="lives" data-direct-quand="live" data-signature="{{ md5($lives->pluck('id')->implode(',')) }}">
    @if($lives->count())
    <div class="lv-grid">
        @foreach($lives as $live)
        @php $fav = $favoriteHosts->contains($live->user_id) || $favoriteLiveIds->contains($live->id); @endphp
        <a x-show="tab==='all' || {{ $fav ? 'true' : 'false' }}" href="{{ route('lives.show', $live) }}" class="lv-card-grid" @if($live->user_id !== auth()->id()) data-live-preview="{{ $live->id }}" @endif @if($live->thumbnail_url) style="background-image:url('{{ $live->thumbnail_url }}')" @else style="background-image:linear-gradient(160deg,#3b0764,#be123c)" @endif>
            <span class="live-badge">{{ __('● EN DIRECT') }}</span>
            <span class="lv-card-count"><svg class="lv-i lv-i-sm"><use href="#i-eye"/></svg> {{ number_format(max($live->watching_count, 0)) }}</span>
            @if($fav)<span class="lv-card-fav"><svg class="lv-i lv-i-sm lv-i-fill"><use href="#i-star"/></svg></span>@endif
            @unless($live->thumbnail_url)<img src="{{ $live->user->avatar_url }}" class="lv-card-avatar" alt="">@endunless
            @if($amis->contains($live->user_id))<span class="lv-card-friend">{{ __('AMI') }}</span>@endif
            <div class="lv-card-info">
                <b>{{ $live->title ?: 'Live de '.$live->user->first_name }}</b>
                <small>{{ $live->user->full_name }}@if($live->gifts_total > 0) · {{ number_format($live->gifts_total, 0, ',', ' ') }} XOF @endif</small>
            </div>
        </a>
        @endforeach
    </div>
    <div class="card card-body text-center py-14" x-show="tab==='fav' && {{ $lives->filter(fn ($l) => $favoriteHosts->contains($l->user_id) || $favoriteLiveIds->contains($l->id))->count() }} === 0" x-cloak>
        <svg class="lv-i lv-i-xl lv-c-star mx-auto mb-3"><use href="#i-star"/></svg>
        <p class="font-semibold">{{ __('Aucun de vos favoris n\'est en direct') }}</p>
        <p class="text-muted text-sm">{{ __('Touchez l\'étoile pendant un live pour le mettre en favori : vous serez prévenu de ses prochains directs.') }}</p>
    </div>
    @else
    <div class="card card-body text-center py-14">
        <svg class="lv-i lv-i-xl mx-auto mb-3"><use href="#i-video"/></svg>
        <p class="font-semibold">{{ __('Aucun live en cours') }}</p>
        <p class="text-muted text-sm mb-4">{{ __('Soyez le premier à passer en direct auprès de votre communauté.') }}</p>
        <a href="{{ route('lives.create') }}" class="btn btn-primary mx-auto">{{ __('Passer en direct') }}</a>
    </div>
    @endif
    </div>
</div>
@endsection
