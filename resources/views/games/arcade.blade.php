@extends('layouts.app')
@section('title', $gameName)
@section('content')
@php $icon = $game === 'race' ? 'gamepad' : 'ball'; @endphp
<div class="max-w-2xl mx-auto px-4 py-6" x-data="arcadeStage({ game: '{{ $game }}', me: @js(auth()->user()->first_name), backUrl: '{{ route('games.index') }}', userId: {{ auth()->id() }} })">
    <div class="flex items-center gap-3 mb-4">
        <a href="{{ route('games.index') }}" class="btn-ghost text-sm">{{ __('← Jeux') }}</a>
        <h1 class="text-xl font-bold flex items-center gap-2"><x-icon :name="$icon" class="w-6 h-6 text-primary" /> {{ $gameName }}</h1>
    </div>

    <div class="rounded-2xl p-5 mb-6 text-white" style="background:linear-gradient(135deg,{{ $game === 'race' ? '#ef4444,#7c2d12' : '#16a34a,#14532d' }})">
        <p class="text-lg font-bold mb-1">{{ $game === 'race' ? 'Pilote, dérape, double tes amis !' : 'Marque plus de buts que ton adversaire !' }}</p>
        <p class="text-sm opacity-90">{{ $game === 'race'
            ? 'Circuit en vue du dessus, 3 pilotes ordinateur ou un ami en direct. Boutons tactiles sur téléphone, flèches sur ordinateur.'
            : 'Match 3 contre 3 : tu diriges le joueur le plus proche du ballon, tes coéquipiers sont menés par l\'ordinateur. Seul ou avec un ami en direct.' }}</p>
    </div>

    {{-- Invitations reçues --}}
    @if($received->isNotEmpty())
    <div class="card card-body mb-6">
        <h3 class="font-bold mb-3"><x-icon name="mail" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Invitations reçues') }}</h3>
        @foreach($received as $r)
        <div class="flex items-center gap-3 py-2 border-b last:border-0" style="border-color:var(--c-border)">
            <img src="{{ $r->host->avatar_url }}" class="avatar avatar-sm" alt="">
            <div class="flex-1"><p class="text-sm font-semibold">{{ $r->host->full_name }}</p><p class="text-xs text-muted">{{ $r->icon() }} {{ $r->name() }} · expire {{ $r->expires_at->diffForHumans() }}</p></div>
            <a href="{{ route('games.rooms.show', $r) }}" class="btn-primary text-xs px-3 py-1.5">{{ __('Voir') }}</a>
        </div>
        @endforeach
    </div>
    @endif

    {{-- Seul contre l'ordinateur --}}
    <div class="card card-body mb-6" x-data="{ diff: 'normal', laps: 3, minutes: 3 }">
        <h3 class="font-bold mb-3"><x-icon name="gamepad" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Jouer seul') }}</h3>
        <div class="grid grid-cols-3 gap-2 mb-3">
            @foreach(['easy' => 'Facile', 'normal' => 'Normal', 'hard' => 'Difficile'] as $k => $l)
            <button type="button" class="py-2 rounded-xl border font-semibold text-sm" :class="diff === '{{ $k }}' ? 'bg-primary text-white border-primary' : 'border-border'" @click="diff = '{{ $k }}'">{{ $l }}</button>
            @endforeach
        </div>
        @if($game === 'race')
        <div class="grid grid-cols-3 gap-2 mb-4">
            @foreach([1 => '1 tour', 3 => '3 tours', 5 => '5 tours'] as $k => $l)
            <button type="button" class="py-2 rounded-xl border text-sm" :class="laps === {{ $k }} ? 'bg-primary/10 border-primary font-semibold' : 'border-border'" @click="laps = {{ $k }}">{{ $l }}</button>
            @endforeach
        </div>
        <button type="button" class="btn-primary w-full py-3 text-base" data-play-solo @click="start({ mode: 'solo', difficulty: diff, laps })"><x-icon name="play" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Lancer la course') }}</button>
        @else
        <div class="grid grid-cols-3 gap-2 mb-4">
            @foreach([2 => '2 min', 3 => '3 min', 5 => '5 min'] as $k => $l)
            <button type="button" class="py-2 rounded-xl border text-sm" :class="minutes === {{ $k }} ? 'bg-primary/10 border-primary font-semibold' : 'border-border'" @click="minutes = {{ $k }}">{{ $l }}</button>
            @endforeach
        </div>
        <button type="button" class="btn-primary w-full py-3 text-base" data-play-solo @click="start({ mode: 'solo', difficulty: diff, minutes })"><x-icon name="play" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Coup d\'envoi') }}</button>
        @endif
    </div>

    {{-- Avec un ami --}}
    <div class="card card-body mb-6" x-data="{ user: '', laps: 3, minutes: 3, busy: false, err: '' }">
        <h3 class="font-bold mb-1"><x-icon name="users" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Jouer avec un ami') }}</h3>
        <p class="text-xs text-muted mb-3">{{ __('Ton ami reçoit une notification, accepte, et vous jouez en direct chacun sur son téléphone ou ordinateur.') }}</p>
        @if($friends->isEmpty())
            <p class="text-sm text-muted">{{ __('Ajoute d\'abord des amis pour pouvoir les inviter.') }} <a href="{{ route('friends.index') }}" class="underline">{{ __('Trouver des amis') }}</a></p>
        @else
        <form class="grid grid-cols-2 gap-3" @submit.prevent="busy = true; err = ''; window.act('{{ route('games.rooms.invite') }}', 'POST', { game: '{{ $game }}', user_id: parseInt(user), {{ $game === 'race' ? 'laps: parseInt(laps)' : 'minutes: parseInt(minutes)' }} }).then(d => window.location = d.url).catch(e => { err = e.message || trad('Invitation impossible'); busy = false })">
            <select x-model="user" class="input-field col-span-2" required>
                <option value="">{{ __('Choisir un ami…') }}</option>
                @foreach($friends as $f)<option value="{{ $f->id }}">{{ $f->first_name }} {{ $f->last_name }} (&#64;{{ $f->username }})</option>@endforeach
            </select>
            @if($game === 'race')
            <select x-model="laps" class="input-field col-span-2"><option value="1">{{ __('1 tour') }}</option><option value="3">{{ __('3 tours') }}</option><option value="5">{{ __('5 tours') }}</option></select>
            @else
            <select x-model="minutes" class="input-field col-span-2"><option value="2">{{ __('Match de 2 minutes') }}</option><option value="3">{{ __('Match de 3 minutes') }}</option><option value="5">{{ __('Match de 5 minutes') }}</option></select>
            @endif
            <p class="col-span-2 text-sm text-red-600" x-show="err" x-text="err"></p>
            <button class="btn-primary col-span-2 py-2.5" :disabled="busy || !user" x-text="busy ? 'Envoi de l\'invitation…' : 'Inviter à jouer'" data-invite></button>
        </form>
        @endif
    </div>

    {{-- Historique --}}
    <div class="card card-body">
        <h3 class="font-bold mb-3">{{ __('Vos parties à deux') }}</h3>
        @forelse($history->where('game', $game) as $r)
        @php $moi = $r->host_id === auth()->id(); $autre = $moi ? $r->guest : $r->host; $st = $r->effectiveStatus(); @endphp
        <a href="{{ route('games.rooms.show', $r) }}" class="flex items-center gap-3 py-2 border-b last:border-0 hover:bg-hover rounded" style="border-color:var(--c-border)">
            <img src="{{ $autre->avatar_url }}" class="avatar avatar-sm" alt="">
            <div class="flex-1"><p class="text-sm font-semibold">{{ $moi ? 'Vous → ' : '' }}{{ $autre->full_name }}</p><p class="text-xs text-muted">{{ $r->created_at->diffForHumans() }}</p></div>
            <span class="text-xs px-2 py-0.5 rounded-full {{ ['waiting'=>'bg-yellow-100 text-yellow-800','playing'=>'bg-blue-100 text-blue-800','finished'=>'bg-green-100 text-green-800','declined'=>'bg-red-100 text-red-800','expired'=>'bg-surface text-muted'][$st] ?? 'bg-surface' }}">
                @if($st === 'finished') {{ $r->winner_id === null ? 'Égalité' : ($r->winner_id === auth()->id() ? 'Victoire' : 'Défaite') }}
                @else {{ ['waiting'=>'En attente','playing'=>'En cours','declined'=>'Déclinée','expired'=>'Expirée'][$st] ?? $st }} @endif
            </span>
        </a>
        @empty
        <p class="text-sm text-muted text-center py-6">{{ __('Aucune partie à deux pour l\'instant.') }}</p>
        @endforelse
    </div>

    @include('games._stage')
</div>
@endsection
@push('scripts')@include('games._stage_script')@endpush
