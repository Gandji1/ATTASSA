@extends('layouts.app')
@section('title', ($live->title ?: 'Live de '.$live->user->full_name).' – rediffusion')
@section('description', 'Rediffusion du live de '.$live->user->full_name.' sur '.config('app.name').'.')
@if($live->privacy === 'public')
@push('head')
    <link rel="canonical" href="{{ route('lives.replay', $live) }}">
    <meta property="og:type" content="video.other">
    <meta property="og:title" content="{{ $live->title ?: 'Live de '.$live->user->full_name }} – rediffusion">
    <meta property="og:image" content="{{ $live->replay_thumb_url ?: $live->user->avatar_url }}">
@endpush
@endif
@section('content')
@include('partials.live-icons')
@php $dur = (int) $live->replay_duration; @endphp
<div class="max-w-3xl mx-auto px-4 py-6" x-data="{ allow: @js((bool) $live->allow_download), busy: false,
    async toggle() { this.busy = true; try { const d = await window.act('{{ route('lives.replay.update', $live) }}', 'PATCH', { allow_download: !this.allow }); this.allow = d.allow_download; window.toast?.(this.allow ? 'Le téléchargement est autorisé' : 'Le téléchargement est interdit', 'success'); } catch {} this.busy = false; },
    async remove() { if (!window.confirm('Supprimer cette rediffusion ? Le live et ses statistiques sont conservés.')) return; try { await window.act('{{ route('lives.replay.destroy', $live) }}', 'DELETE'); window.location.href = '{{ route('lives.index') }}'; } catch {} } }">
    <a href="{{ route('lives.index') }}" class="text-sm text-primary">{{ __('← Lives') }}</a>

    <video class="lv-replay-video mt-3" controls playsinline preload="metadata" src="{{ $live->replay_url }}" @if($live->replay_thumb_url) poster="{{ $live->replay_thumb_url }}" @endif
        @unless($canDownload) controlsList="nodownload noremoteplayback" disablepictureinpicture oncontextmenu="return false" @endunless data-replay-video data-watch-live="{{ $live->id }}"></video>

    <div class="flex items-start gap-3 mt-4">
        <a href="{{ route('profile.show', $live->user->username) }}"><img src="{{ $live->user->avatar_url }}" class="w-11 h-11 rounded-full object-cover" alt=""></a>
        <div class="flex-1 min-w-0">
            <h1 class="text-xl font-bold leading-tight">{{ $live->title ?: 'Live de '.$live->user->first_name }}</h1>
            <p class="text-sm text-muted">
                <a href="{{ route('profile.show', $live->user->username) }}" class="font-semibold">{{ $live->user->full_name }}</a>
                · {{ $live->ended_at?->translatedFormat('j F Y à H:i') }}
                · {{ gmdate($dur >= 3600 ? 'G:i:s' : 'i:s', $dur) }}
            </p>
            <p class="text-sm text-muted mt-1 inline-flex items-center gap-3">
                <span class="inline-flex items-center gap-1"><svg class="lv-i lv-i-sm"><use href="#i-eye"/></svg> {{ number_format($live->replay_views) }} vue{{ $live->replay_views > 1 ? 's' : '' }} de la rediffusion</span>
                <span class="inline-flex items-center gap-1"><svg class="lv-i lv-i-sm lv-i-fill lv-c-heart"><use href="#i-heart"/></svg> {{ number_format($live->reactions_count) }}</span>
                <span>{{ number_format($live->total_viewers) }} spectateur{{ $live->total_viewers > 1 ? 's' : '' }} en direct</span>
            </p>
        </div>
    </div>
    @if($isHost)
    @php $vu = app(\App\Services\WatchTimeService::class)->forLive($live->id); @endphp
    <p class="text-sm mt-2 font-semibold" data-replay-watch>{{ __(':min de visionnage · :n lectures', ['min' => \App\Services\WatchTimeService::humain($vu['seconds']), 'n' => number_format($vu['plays'], 0, ',', ' ')]) }}</p>
    @endif
    @if($live->description)<p class="mt-3 text-sm whitespace-pre-line">{{ $live->description }}</p>@endif

    <div class="flex flex-wrap gap-2 mt-4">
        @auth
            @if($canDownload)
            <a href="{{ route('lives.replay.download', $live) }}" class="btn btn-primary" data-no-progress download data-replay-download><x-icon name="download" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Télécharger') }}</a>
            @endif
        @else
            <a href="{{ route('auth.login', ['next' => route('lives.replay', $live, false)]) }}" class="btn btn-ghost">Se connecter pour suivre {{ $live->user->first_name }}</a>
        @endauth
        <a class="btn btn-ghost" target="_blank" rel="noopener" href="https://wa.me/?text={{ urlencode(($live->title ?: 'Live de '.$live->user->full_name).' – '.route('lives.replay', $live)) }}">{{ __('Partager sur WhatsApp') }}</a>
    </div>

    @if($isHost)
    <div class="card card-body mt-5" data-replay-owner>
        <div class="font-semibold mb-2">{{ __('Votre rediffusion') }}</div>
        <label class="flex items-start gap-3 text-sm cursor-pointer">
            <input type="checkbox" class="mt-1" :checked="allow" :disabled="busy" @change="toggle()">
            <span><b>{{ __('Autoriser le téléchargement') }}</b><br><span class="text-muted">{{ __('Quand c\'est décoché, les autres ne peuvent plus enregistrer cette rediffusion depuis la plateforme. Vous gardez toujours le droit de la télécharger.') }}</span></span>
        </label>
        <p class="text-xs text-muted mt-3">{{ __('Conservée') }} {{ (int) config('live.replay.retention_days') ?: 'sans limite de' }} {{ config('live.replay.retention_days') ? 'jours après le live' : 'durée' }}{{ __('. Vous pouvez la supprimer quand vous voulez.') }}</p>
        <button type="button" class="btn btn-ghost btn-sm mt-3 self-start" style="color:#dc2626" @click="remove()">{{ __('Supprimer la rediffusion') }}</button>
    </div>
    @endif

    @if($others->count())
    <h2 class="text-lg font-bold mt-8 mb-3">Autres rediffusions de {{ $live->user->first_name }}</h2>
    @include('partials.live-replays-grid', ['replays' => $others])
    @endif
</div>
@endsection
