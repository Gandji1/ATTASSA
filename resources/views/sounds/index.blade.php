@extends('layouts.app')
@section('title', 'Découvrir les sons')
@section('content')
<div class="max-w-xl mx-auto px-4 py-6"
     x-data="{ cur: null, toggle(id) { const a = this.$refs['a' + id]; if (!a) return; if (!a.paused) { a.pause(); return; }
        document.querySelectorAll('audio,video').forEach(m => { if (m !== a) m.pause(); }); a.play().catch(() => {}); },
        async fav(url) { try { const d = await act(url); toast(d.favorite ? 'Son ajouté aux favoris' : 'Son retiré des favoris'); return d.favorite; } catch (e) { return null; } } }">
    <a href="{{ route('reels.index') }}" class="text-sm text-primary">← Reels</a>
    <div class="flex items-center justify-between gap-3 mt-2 mb-4">
        <h1 class="text-2xl font-bold">Découvrir les sons</h1>
        <a href="{{ route('reels.create') }}" class="btn btn-primary text-sm">+ Créer un reel</a>
    </div>

    <form method="GET" action="{{ route('sounds.index') }}" class="mb-3 flex gap-2">
        <input type="hidden" name="tab" value="{{ $tab }}">
        <input type="search" name="q" value="{{ $q }}" maxlength="60" class="input w-full" placeholder="Rechercher un son ou un artiste…">
        <button class="btn btn-secondary" aria-label="Rechercher"><x-icon name="search" class="w-4 h-4" /></button>
    </form>

    <div class="tab-nav mb-4">
        @foreach(['trend' => 'Tendance', 'new' => 'Nouveautés', 'fav' => 'Favoris'] as $k => $l)
        <a href="{{ route('sounds.index', array_filter(['tab' => $k === 'trend' ? null : $k, 'q' => $q ?: null])) }}" class="tab-item {{ $tab === $k ? 'active' : '' }}">{{ $l }}</a>
        @endforeach
    </div>

    @forelse($sounds as $s)
    <div class="card card-body mb-3 flex items-center gap-3" data-sound="{{ $s->id }}">
        <button type="button" class="shrink-0 relative rounded-full overflow-hidden" style="width:3.6rem;height:3.6rem;background:#111" @click="toggle({{ $s->id }})" aria-label="Écouter {{ $s->title }}">
            <img src="{{ $s->sourceReel?->thumbnail_url ?: $s->user->avatar_url }}" alt="" class="w-full h-full object-cover" loading="lazy">
            <span class="absolute inset-0 flex items-center justify-center text-white" style="background:rgba(0,0,0,.35)">
                <span x-show="cur !== {{ $s->id }}"><x-icon name="play" class="w-5 h-5" /></span>
                <span x-show="cur === {{ $s->id }}" x-cloak><x-icon name="pause" class="w-5 h-5" /></span>
            </span>
        </button>
        <audio x-ref="a{{ $s->id }}" src="{{ $s->audio_url }}" preload="none" @play="cur = {{ $s->id }}" @pause="if (cur === {{ $s->id }}) cur = null" @ended="if (cur === {{ $s->id }}) cur = null"></audio>
        <a href="{{ route('sounds.show', $s) }}" class="min-w-0 flex-1" style="color:inherit">
            <span class="block font-semibold truncate">{{ $s->title }}</span>
            <span class="block text-sm text-muted truncate">{{ $s->artist ?: $s->user->full_name }}</span>
            <span class="block text-xs text-muted">{{ $s->uses_count }} vidéo{{ $s->uses_count > 1 ? 's' : '' }}@if($s->week_count) · {{ $s->week_count }} cette semaine @endif{{ $s->duration ? ' · '.floor($s->duration / 60).':'.str_pad($s->duration % 60, 2, '0', STR_PAD_LEFT) : '' }}</span>
        </a>
        <button type="button" class="shrink-0 p-2 rounded-full" style="color:#f59e0b" x-data="{ on: {{ $s->is_fav ? 'true' : 'false' }} }" :aria-pressed="on" aria-label="Favori"
                @click="fav('/sounds/{{ $s->id }}/favorite').then(v => { if (v !== null) on = v })">
            <span x-show="!on"><x-icon name="star" class="w-5 h-5" /></span><span x-show="on" x-cloak><x-icon name="star-fill" class="w-5 h-5" /></span>
        </button>
        <a href="{{ route('reels.create', ['mode' => 'sound', 'sound' => $s->id]) }}" class="btn btn-primary text-sm shrink-0">Utiliser</a>
    </div>
    @empty
    <div class="card card-body text-center py-12">
        <div class="mb-3"><x-icon name="music" class="inline-block w-10 h-10 text-muted" /></div>
        <p class="font-semibold">
            @if($q !== '') Aucun son ne correspond à « {{ $q }} ».
            @elseif($tab === 'fav') Vous n'avez pas encore de son favori.
            @else Aucun son disponible pour l'instant. @endif
        </p>
        <p class="text-sm text-muted mt-1">
            @if($tab === 'fav') Touchez l'étoile d'un son pour le retrouver ici.
            @else Chaque reel publié donne un son que les autres peuvent utiliser. @endif
        </p>
    </div>
    @endforelse

    <div class="mt-4">{{ $sounds->links() }}</div>
</div>
@endsection
