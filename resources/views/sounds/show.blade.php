@extends('layouts.app')
@section('title', $sound->title)
@section('content')
<div class="max-w-xl mx-auto px-4 py-6" x-data="{ playing:false, toggle(){ const a=this.$refs.a; if(a.paused){ document.querySelectorAll('audio,video').forEach(m=>{ if(m!==a) m.pause(); }); a.play(); } else a.pause(); },
        async fav(url) { try { const d = await act(url); toast(d.favorite ? 'Son ajouté aux favoris' : 'Son retiré des favoris'); return d.favorite; } catch (e) { return null; } } }">
    <div class="flex justify-between text-sm"><a href="{{ route('reels.index') }}" class="text-primary">{{ __('← Reels') }}</a><a href="{{ route('sounds.index') }}" class="text-primary">{{ __('Découvrir les sons') }}</a></div>
    <div class="card card-body mt-3 flex items-center gap-4">
        <button type="button" class="shrink-0 relative rounded-full overflow-hidden" style="width:5rem;height:5rem;background:#111" @click="toggle()" aria-label="{{ __('Écouter le son') }}">
            @if($sound->sourceReel?->thumbnail_url)<img src="{{ $sound->sourceReel->thumbnail_url }}" alt="" class="w-full h-full object-cover">@else<img src="{{ $sound->user->avatar_url }}" alt="" class="w-full h-full object-cover">@endif
            <span class="absolute inset-0 flex items-center justify-center text-white" style="background:rgba(0,0,0,.35)">
                <span x-show="!playing"><x-icon name="play" class="w-7 h-7" /></span><span x-show="playing" x-cloak><x-icon name="pause" class="w-7 h-7" /></span>
            </span>
        </button>
        <audio x-ref="a" src="{{ $sound->audio_url }}" preload="none" @play="playing=true" @pause="playing=false" @ended="playing=false"></audio>
        <div class="min-w-0 flex-1">
            <h1 class="font-bold text-lg truncate">{{ $sound->title }}</h1>
            <p class="text-sm text-muted truncate">{{ $sound->artist ?: $sound->user->full_name }}</p>
            <p class="text-xs text-muted mt-1">{{ $sound->category_label ? $sound->category_label.' · ' : '' }}{{ $sound->visibility === 'private' ? 'Privé · ' : '' }}{{ $sound->origin === 'library' ? 'Bibliothèque Attasa · ' : '' }}{{ $sound->uses_count }} vidéo{{ $sound->uses_count > 1 ? 's' : '' }} avec ce son {{ $sound->duration ? '· '.floor($sound->duration / 60).':'.str_pad($sound->duration % 60, 2, '0', STR_PAD_LEFT) : '' }}</p>
        </div>
    </div>
    @if($usable)
    <div class="flex gap-2 mt-3">
        <a href="{{ route('reels.create', ['mode' => 'sound', 'sound' => $sound->id]) }}" class="btn btn-primary flex-1"><x-icon name="camera" class="w-4 h-4" /> {{ __('Utiliser ce son') }}</a>
        <button type="button" class="btn btn-secondary" x-data="{ on: {{ $favorite ? 'true' : 'false' }} }" :aria-pressed="on"
                @click="fav('{{ route('sounds.favorite', $sound) }}').then(v => { if (v !== null) on = v })">
            <span x-show="!on" class="inline-flex items-center gap-1"><x-icon name="star" class="w-4 h-4" /> {{ __('Favori') }}</span><span x-show="on" x-cloak class="inline-flex items-center gap-1" style="color:#f59e0b"><x-icon name="star-fill" class="w-4 h-4" /> {{ __('Favori') }}</span>
        </button>
    </div>
    @elseif($sound->status === 'processing')
    <p class="text-sm text-muted mt-3 text-center">{{ __('Ce son est en cours de traitement…') }}</p>
    @elseif($sound->status === 'failed')
    <p class="text-sm mt-3 text-center" style="color:#dc2626">{{ $sound->error ?: 'Ce son n\'a pas pu être traité.' }}</p>
    @else
    <p class="text-sm text-muted mt-3 text-center">{{ __('L\'auteur n\'autorise pas l\'utilisation de ce son.') }}</p>
    @endif

    <h2 class="font-bold mt-6 mb-3">{{ __('Vidéos') }}</h2>
    @if($reels->isEmpty())
    <p class="text-muted text-sm">{{ __('Aucune vidéo visible avec ce son pour l\'instant.') }}</p>
    @else
    <div class="grid grid-cols-3 gap-3">
        @foreach($reels as $r)
        <a href="{{ route('reels.show', $r) }}" class="block">
            <div class="aspect-9-16 bg-black rounded-lg overflow-hidden relative">
                @if($r->thumbnail_url)<img src="{{ $r->thumbnail_url }}" alt="" class="w-full h-full object-cover">@else<video src="{{ $r->video_url }}#t=0.5" class="w-full h-full object-cover" preload="metadata" muted></video>@endif
                @if($r->id === $sound->source_reel_id)<span class="absolute top-1 left-1 text-[10px] px-1.5 py-0.5 rounded bg-black/60 text-white">{{ __('Original') }}</span>@endif
            </div>
            <p class="text-xs mt-1 truncate">{{ $r->user->full_name }}</p>
        </a>
        @endforeach
    </div>
    <div class="mt-4">{{ $reels->links() }}</div>
    @endif
</div>
@endsection
