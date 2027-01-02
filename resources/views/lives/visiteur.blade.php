@extends('layouts.app')
@section('no_back', true)
@section('title', ($live->title ?: 'Live').' – '.$live->user->full_name)
@section('description', ($live->title ?: 'Live de '.$live->user->full_name).' : regardez le direct sur '.config('app.name').' sans compte.')
@section('no_bottom_nav', '1')
@push('head')
    <link rel="canonical" href="{{ route('lives.show', $live) }}">
    <meta property="og:type" content="video.other">
    <meta property="og:title" content="{{ $live->title ?: 'Live de '.$live->user->full_name }} – en direct">
    @if($live->thumbnail_url)<meta property="og:image" content="{{ $live->thumbnail_url }}">@else<meta property="og:image" content="{{ $live->user->avatar_url }}">@endif
@endpush
@section('content')
@include('partials.live-icons')
<div class="lv-root" x-data="liveGuest({ id: {{ $live->id }}, hostId: {{ $live->user_id }}, status: @js($live->status), ready: @js($ready), snapshot: @js($snapshot), recent: @js($recent) })">
  <div class="lv-stage" :class="{ 'lv-multi': slotN > 1, 'lv-partage': (lien && !lienMasque) || ecranVisible(), 'lv-partage-haut': lienHaut() || (ecranVisible() && ecranHaut) }">
    <div x-ref="stage" :data-no-swipe="showAll ? '' : null" class="lk-stage lk-stage-live lv-video" :data-n="slotN || tiles" :data-cols="gridCols" :data-layout="effLayout"></div>
    <button type="button" class="lv-more" x-show="hiddenN > 0 || showAll" x-cloak data-no-tap data-no-swipe @click.stop="toggleAll()" data-more-btn>
      <svg class="lv-i lv-i-sm"><use :href="showAll ? '#i-chevron-up' : '#i-chevron-down'"/></svg>
      <span x-text="showAll ? 'Voir moins' : 'Voir plus (' + hiddenN + ')'"></span>
    </button>
    <div class="lv-lost" x-show="status==='live' && (recovering || connection==='reconnecting')" x-cloak role="status" data-lost>
        <span class="lv-lost-dot"></span><span>{{ __('Connexion perdue. Reconnexion…') }}</span>
    </div>
    <div x-ref="audio" style="display:none"></div>

    <div class="lv-poster" x-show="tiles===0" @if($live->thumbnail_url) style="background-image:url('{{ $live->thumbnail_url }}')" @endif>
        <div class="lv-poster-inner">
            <img src="{{ $live->user->avatar_url }}" class="lv-poster-avatar" alt="">
            <p class="font-bold text-lg">{{ $live->user->full_name }}</p>
            <p class="text-sm opacity-80" x-show="!ready">{{ __('Les lives ne sont pas encore disponibles.') }}</p>
            <p class="text-sm opacity-80" x-show="ready && status==='live' && connection!=='connected'">{{ __('Connexion au live…') }}</p>
            <p class="text-sm opacity-80" x-show="ready && status==='live' && connection==='connected'">{{ __('En attente du flux vidéo…') }}</p>
            <p class="text-sm opacity-80" x-show="status==='ended'" x-cloak>{{ __('Ce live est terminé.') }}</p>
            <a x-show="status==='ended'" x-cloak href="{{ route('lives.index') }}" class="btn btn-primary mt-2">{{ __('Voir les autres lives') }}</a>
            <p class="text-sm" x-show="error" x-cloak x-text="error" style="color:#fca5a5"></p>
        </div>
    </div>
    <div class="lv-shade-top"></div><div class="lv-shade-bottom"></div>
    @include('partials.live-lien', ['isHost' => false])
    @include('partials.live-ecran', ['isHost' => false])

    <div class="lv-top" data-no-tap>
        <div class="lv-host">
            <a href="{{ route('profile.show', $live->user->username ?: $live->user->id) }}"><img src="{{ $live->user->avatar_url }}" class="lv-host-avatar" alt=""></a>
            <div class="lv-host-meta">
                <a href="{{ route('profile.show', $live->user->username ?: $live->user->id) }}" class="lv-host-name">{{ $live->user->full_name }}</a>
                <span class="lv-host-sub"><svg class="lv-i lv-i-fill lv-i-sm lv-c-heart"><use href="#i-heart"/></svg> <span x-text="fmt(likes)"></span></span>
            </div>
            <button class="lv-follow" @click.stop="$store.login.ask('suivre {{ addslashes($live->user->first_name) }}')">{{ __('Suivre') }}</button>
        </div>
        <div class="lv-top-right">
            <button type="button" class="lv-viewers" title="{{ __('Voir qui regarde') }}" data-no-tap @click.stop="$store.login.ask(@js(__('voir qui regarde')))"><svg class="lv-i lv-i-sm"><use href="#i-eye"/></svg> <span x-text="fmt(viewers)"></span></button>
            <a href="{{ route('lives.index') }}" class="lv-icon-btn" aria-label="{{ __('Fermer') }}"><svg class="lv-i"><use href="#i-x"/></svg></a>
        </div>
    </div>

    <button type="button" x-show="audioBlocked" x-cloak class="btn btn-primary" style="position:absolute;top:44%;left:50%;transform:translateX(-50%);z-index:12;white-space:nowrap;border-radius:999px;font-weight:800" @click.stop="enableAudio()"><x-icon name="volume" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Touchez pour entendre le son') }}</button>

    <div class="lv-bottom-left">
        <div x-ref="chat" class="lv-chat" data-no-swipe>
            <template x-for="m in messages" :key="m.key">
                <div class="lv-msg"><span><b class="lv-name" x-text="m.user.name"></b> <span x-text="m.content"></span></span></div>
            </template>
        </div>
        {{-- Boutique en direct : l'article mis en avant par l'hôte, visible aussi sans compte --}}
        <div class="lv-shop" x-show="product && !productHidden" x-cloak data-no-swipe @click.stop>
            <img :src="product?.image || '/images/default-page.svg'" alt="" class="lv-shop-img">
            <div class="lv-shop-txt">
                <span class="lv-shop-title" x-text="product?.title"></span>
                <span class="lv-shop-price" x-text="money(product?.price, product?.currency)"></span>
            </div>
            <a :href="product?.url" class="lv-shop-buy">{{ __('Voir') }}</a>
            <button class="lv-shop-x" @click.stop="productHidden = true" aria-label="{{ __('Masquer l\'article') }}"><svg class="lv-i lv-i-sm"><use href="#i-x"/></svg></button>
        </div>
    </div>

    {{-- Actions : tout demande de se connecter --}}
    <div class="lv-actions" data-no-tap>
        <div class="lv-actions-row">
            <div class="lv-input-wrap"><button type="button" class="lv-input" style="text-align:left" @click.stop="$store.login.ask('écrire dans le chat')">{{ __('Dites quelque chose…') }}</button></div>
            <button type="button" class="lv-icon-btn" aria-label="{{ __('Envoyer un cœur') }}" @click.stop="$store.login.ask('envoyer des cœurs')"><svg class="lv-i lv-i-fill lv-c-heart"><use href="#i-heart"/></svg></button>
            <button type="button" class="lv-icon-btn" aria-label="{{ __('Offrir un cadeau') }}" @click.stop="$store.login.ask('offrir un cadeau')"><svg class="lv-i"><use href="#i-gift"/></svg></button>
        </div>
    </div>
  </div>
</div>
@endsection
