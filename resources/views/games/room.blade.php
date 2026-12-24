@extends('layouts.app')
@section('title', $room->name())
@section('content')
@php $moi = auth()->id(); @endphp
<div class="max-w-md mx-auto px-4 py-6" data-room-page
     x-data="Object.assign(arcadeStage({ game: '{{ $room->game }}', me: @js(auth()->user()->first_name), backUrl: '{{ route('games.'.$room->game) }}', roomId: {{ $room->id }}, userId: {{ $moi }} }), roomPage({ status: '{{ $status }}', host: {{ $isHost ? 'true' : 'false' }}, laps: {{ (int) ($room->settings['laps'] ?? 3) }}, minutes: {{ (int) ($room->settings['minutes'] ?? 3) }}, opName: @js($opponent->first_name), statusUrl: '{{ route('games.rooms.status', $room) }}', acceptUrl: '{{ route('games.rooms.accept', $room) }}', declineUrl: '{{ route('games.rooms.decline', $room) }}' }))">
    <div class="flex items-center gap-3 mb-4">
        <a href="{{ route('games.'.$room->game) }}" class="btn-ghost text-sm">← {{ $room->name() }}</a>
    </div>

    <div class="card card-body text-center">
        <div class="text-5xl mb-2">{{ $room->icon() }}</div>
        <h1 class="text-xl font-bold mb-1">{{ $room->name() }}</h1>
        <div class="flex items-center justify-center gap-3 my-4">
            <div><img src="{{ $room->host->avatar_url }}" class="avatar avatar-lg mx-auto" alt=""><p class="text-xs mt-1">{{ $room->host->first_name }}</p></div>
            <span class="font-bold text-muted">{{ __('VS') }}</span>
            <div><img src="{{ $room->guest->avatar_url }}" class="avatar avatar-lg mx-auto" alt=""><p class="text-xs mt-1">{{ $room->guest->first_name }}</p></div>
        </div>
        <p class="text-sm text-muted mb-4">{{ $room->game === 'race' ? (int) ($room->settings['laps'] ?? 3).' tour(s)' : (int) ($room->settings['minutes'] ?? 3).' minutes' }}</p>

        {{-- Invité : accepter ou refuser --}}
        <template x-if="status === 'waiting' && !host">
            <div>
                <p class="mb-3"><strong>{{ $room->host->full_name }}</strong> {{ __('t\'invite à jouer !') }}</p>
                <div class="flex gap-2 justify-center">
                    <button class="btn-primary px-6" :disabled="busy" @click="accept()" data-room-accept><x-icon name="play" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Accepter et jouer') }}</button>
                    <button class="btn-ghost" :disabled="busy" @click="decline()">{{ __('Refuser') }}</button>
                </div>
            </div>
        </template>
        {{-- Hôte : attente --}}
        <template x-if="status === 'waiting' && host">
            <p class="text-sm"><span class="inline-block animate-pulse">⏳</span> En attente de {{ $room->guest->first_name }}… Garde cette page ouverte : la partie démarre dès qu'il/elle accepte.</p>
        </template>
        <template x-if="status === 'playing'">
            <div>
                <p class="text-sm mb-3">{{ __('Partie prête.') }}</p>
                <button class="btn-primary px-6" @click="join()" data-room-join><x-icon name="play" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Jouer maintenant') }}</button>
            </div>
        </template>
        <template x-if="status === 'declined'"><p class="text-sm text-muted">{{ __('Invitation déclinée.') }}</p></template>
        <template x-if="status === 'expired'"><p class="text-sm text-muted">{{ __('Cette invitation a expiré.') }} <a class="underline" href="{{ route('games.'.$room->game) }}">{{ __('Inviter à nouveau') }}</a></p></template>
        <template x-if="status === 'finished'"><p class="text-sm text-muted">Partie terminée. {{ $room->winner_id ? ($room->winner_id === $moi ? '🏆 Victoire !' : 'Défaite.') : 'Égalité.' }} <a class="underline" href="{{ route('games.'.$room->game) }}">{{ __('Rejouer') }}</a></p></template>
    </div>

    @include('games._stage', ['game' => $room->game])
</div>
@endsection
@push('scripts')
@include('games._stage_script')
<script>
function roomPage(c) {
    return {
        status: c.status, host: c.host, busy: false, _poll: null,
        init() {
            if (this.status === 'waiting') this.poll();
            if (this.status === 'playing') this.join();
        },
        poll() {
            clearInterval(this._poll);
            this._poll = setInterval(async () => {
                try { const d = await window.act(c.statusUrl, 'GET'); if (d.status !== this.status) { this.status = d.status; if (d.status === 'playing') { clearInterval(this._poll); this.join(); } else clearInterval(this._poll); } } catch {}
            }, 3000);
        },
        join() { this.start({ mode: 'multi', roomId: {{ $room->id }}, isHost: c.host, opName: c.opName, laps: c.laps, minutes: c.minutes, difficulty: 'normal' }); },
        async accept() { this.busy = true; try { await window.act(c.acceptUrl, 'POST'); this.status = 'playing'; this.join(); } catch (e) { window.toast(e.message || 'Impossible', 'error'); } finally { this.busy = false; } },
        async decline() { this.busy = true; try { await window.act(c.declineUrl, 'POST'); this.status = 'declined'; } catch (e) { window.toast(e.message || 'Impossible', 'error'); } finally { this.busy = false; } },
    };
}
</script>
@endpush
