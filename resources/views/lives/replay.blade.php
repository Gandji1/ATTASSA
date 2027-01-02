@extends('layouts.app')
@section('title', ($live->title ?: 'Live de '.$live->user->full_name).' – rediffusion')
@section('description', 'Rediffusion du live de '.$live->user->full_name.' sur '.config('app.name').'.')
@if($live->privacy === 'public' && $live->replay_public)
@push('head')
    <link rel="canonical" href="{{ route('lives.replay', $live) }}">
    <meta property="og:type" content="video.other">
    <meta property="og:title" content="{{ $live->title ?: 'Live de '.$live->user->full_name }} – rediffusion">
    <meta property="og:image" content="{{ $live->replay_thumb_url ?: $live->user->avatar_url }}">
@endpush
@endif
@section('content')
@include('partials.live-icons')
@php $dur = (int) $live->replay_duration; $pret = $live->hasReplay(); @endphp
<div class="max-w-3xl mx-auto px-4 py-6" x-data="{ allow: @js((bool) $live->allow_download), publie: @js((bool) $live->replay_public), busy: false,
    async publier() { this.busy = true; try { const d = await window.act('{{ route('lives.replay.update', $live) }}', 'PATCH', { publish: !this.publie }); this.publie = d.publish; window.toast?.(this.publie ? trad('Votre live est rediffusé') : trad('Rediffusion retirée : vous seul voyez cet enregistrement'), 'success'); } catch {} this.busy = false; },
    async toggle() { this.busy = true; try { const d = await window.act('{{ route('lives.replay.update', $live) }}', 'PATCH', { allow_download: !this.allow }); this.allow = d.allow_download; window.toast?.(this.allow ? 'Le téléchargement est autorisé' : 'Le téléchargement est interdit', 'success'); } catch {} this.busy = false; },
    async remove() { if (!window.confirm('Supprimer définitivement cet enregistrement ? Le live et ses statistiques sont conservés.')) return; try { await window.act('{{ route('lives.replay.destroy', $live) }}', 'DELETE'); window.location.href = '{{ route('lives.index') }}'; } catch {} } }">
    <a href="{{ route('lives.index') }}" class="text-sm text-primary">{{ __('← Lives') }}</a>

    @unless($pret)
    <div class="card card-body mt-3 text-center py-10" x-init="setTimeout(() => location.reload(), 15000)" data-replay-preparing>
        <p class="font-semibold">{{ __('Enregistrement en préparation…') }}</p>
        <p class="text-muted text-sm">{{ __('Cette page se met à jour toute seule. Cela prend quelques minutes.') }}</p>
    </div>
    @else
    <video class="lv-replay-video mt-3" controls playsinline preload="metadata" src="{{ $live->replay_url }}" @if($live->replay_thumb_url) poster="{{ $live->replay_thumb_url }}" @endif
        @unless($canDownload) controlsList="nodownload noremoteplayback" disablepictureinpicture oncontextmenu="return false" @endunless data-replay-video data-watch-live="{{ $live->id }}"></video>
    @endunless

    <div class="flex items-start gap-3 mt-4">
        <a href="{{ route('profile.show', $live->user->username) }}"><img src="{{ $live->user->avatar_url }}" class="w-11 h-11 rounded-full object-cover" alt=""></a>
        <div class="flex-1 min-w-0">
            <h1 class="text-xl font-bold leading-tight">{{ $live->title ?: 'Live de '.$live->user->first_name }}</h1>
            <p class="text-sm text-muted">
                <a href="{{ route('profile.show', $live->user->username) }}" class="font-semibold">{{ $live->user->full_name }}</a>
                · {{ $live->ended_at?->translatedFormat('j F Y à H:i') }}
                @if($pret)· {{ gmdate($dur >= 3600 ? 'G:i:s' : 'i:s', $dur) }}@endif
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
            @if($canDownload && $pret)
            <a href="{{ route('lives.replay.download', $live) }}" class="btn btn-primary" data-no-progress download data-replay-download><x-icon name="download" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ $isHost ? __('Enregistrer sur mon téléphone') : __('Télécharger') }}</a>
            @endif
        @else
            <a href="{{ route('auth.login', ['next' => route('lives.replay', $live, false)]) }}" class="btn btn-ghost">Se connecter pour suivre {{ $live->user->first_name }}</a>
        @endauth
        <a class="btn btn-ghost" x-show="publie" target="_blank" rel="noopener" href="https://wa.me/?text={{ urlencode(($live->title ?: 'Live de '.$live->user->full_name).' – '.route('lives.replay', $live)) }}">{{ __('Partager sur WhatsApp') }}</a>
    </div>

    @php $liens = collect($live->liens)->filter(fn ($l) => preg_match('#^https?://#i', $l['url'] ?? ''))->unique('url')->values(); @endphp
    @if($liens->count())
    <div class="card card-body mt-5" data-replay-liens>
        <div class="font-semibold mb-2">{{ __('Liens montrés pendant le live') }}</div>
        <ul class="space-y-2 text-sm">
            @foreach($liens as $l)
            <li><a href="{{ $l['url'] }}" target="_blank" rel="noopener noreferrer nofollow ugc" class="text-primary font-semibold break-all">{{ $l['title'] ?: $l['url'] }}</a> <span class="text-muted">· {{ $l['provider'] ?? '' }}</span></li>
            @endforeach
        </ul>
    </div>
    @endif

    @if($isHost)
    <div class="card card-body mt-5" data-replay-owner>
        <div class="font-semibold mb-2">{{ __('Votre enregistrement') }}</div>
        <p class="text-sm mb-2" x-text="publie ? trad('Rediffusé : les autres peuvent le regarder.') : trad('Privé : vous seul pouvez le voir.')" data-replay-state></p>
        <button type="button" class="btn btn-sm self-start mb-3" :class="publie ? 'btn-ghost' : 'btn-primary'" :disabled="busy" @click="publier()" x-text="publie ? trad('Ne plus rediffuser') : trad('Rediffuser ce live')" data-replay-publish></button>
        <label class="flex items-start gap-3 text-sm cursor-pointer">
            <input type="checkbox" class="mt-1" :checked="allow" :disabled="busy" @change="toggle()">
            <span><b>{{ __('Autoriser le téléchargement') }}</b><br><span class="text-muted">{{ __('Quand c\'est décoché, les autres ne peuvent plus enregistrer cette rediffusion depuis la plateforme. Vous gardez toujours le droit de la télécharger.') }}</span></span>
        </label>
        <p class="text-xs text-muted mt-3">@if($fin = $live->replayExpiresAt()){{ __('Il sera effacé le :date. Téléchargez-le pour le garder.', ['date' => $fin->translatedFormat('j F Y')]) }} @endif{{ __('Vous pouvez le supprimer quand vous voulez.') }}</p>
        <button type="button" class="btn btn-ghost btn-sm mt-3 self-start" style="color:#dc2626" @click="remove()">{{ __('Supprimer définitivement') }}</button>
    </div>
    @endif

    @if($others->count())
    <h2 class="text-lg font-bold mt-8 mb-3">Autres rediffusions de {{ $live->user->first_name }}</h2>
    @include('partials.live-replays-grid', ['replays' => $others])
    @endif
</div>
@endsection
