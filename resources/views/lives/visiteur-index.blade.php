@extends('layouts.app')
@section('title', 'Lives en direct – '.config('app.name'))
@section('description', 'Regardez les lives en direct de la communauté '.config('app.name').' — sans compte. Connectez-vous pour discuter, envoyer des cœurs et offrir des cadeaux.')
@push('head')
    <link rel="canonical" href="{{ route('lives.index') }}">
@endpush
@section('content')
@include('partials.live-icons')
<div class="max-w-5xl mx-auto px-4 py-6">
    <div class="flex flex-wrap items-center justify-between gap-3 mb-5">
        <div>
            <h1 class="text-2xl font-bold">{{ __('Lives en direct') }}</h1>
            <p class="text-sm text-muted">{{ __('Regardez librement. Créez un compte gratuit pour discuter, envoyer des cœurs et offrir des cadeaux.') }}</p>
        </div>
        <a href="{{ route('auth.register', ['next' => '/live/create']) }}" class="btn btn-primary"><svg class="lv-i lv-i-sm"><use href="#i-video"/></svg> {{ __('Passer en direct') }}</a>
    </div>

    @if($lives->count())
    <div class="lv-grid">
        @foreach($lives as $live)
        <a href="{{ route('lives.show', $live) }}" class="lv-card-grid" data-live-preview="{{ $live->id }}" @if($live->thumbnail_url) style="background-image:url('{{ $live->thumbnail_url }}')" @else style="background-image:linear-gradient(160deg,#3b0764,#be123c)" @endif>
            <span class="live-badge">{{ __('● EN DIRECT') }}</span>
            <span class="lv-card-count"><svg class="lv-i lv-i-sm"><use href="#i-eye"/></svg> {{ number_format(max($live->watching_count, 0)) }}</span>
            @unless($live->thumbnail_url)<img src="{{ $live->user->avatar_url }}" class="lv-card-avatar" alt="">@endunless
            <div class="lv-card-info">
                <b>{{ $live->title ?: 'Live de '.$live->user->first_name }}</b>
                <small>{{ $live->user->full_name }}@if($live->gifts_total > 0) · {{ number_format($live->gifts_total, 0, ',', ' ') }} XOF @endif</small>
            </div>
        </a>
        @endforeach
    </div>
    @else
    <div class="card card-body text-center py-14">
        <svg class="lv-i lv-i-xl mx-auto mb-3"><use href="#i-video"/></svg>
        <p class="font-semibold">{{ __('Aucun live en cours') }}</p>
        <p class="text-muted text-sm mb-4">{{ __('Revenez bientôt, ou lancez le vôtre avec un compte gratuit.') }}</p>
        <a href="{{ route('auth.register', ['next' => '/live/create']) }}" class="btn btn-primary mx-auto">{{ __('Créer un compte') }}</a>
    </div>
    @endif

    @if($replays->count())
    <h2 class="text-xl font-bold mt-8 mb-3">{{ __('Rediffusions') }}</h2>
    @include('partials.live-replays-grid')
    @endif
</div>
@endsection
