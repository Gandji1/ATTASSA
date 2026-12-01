{{-- Vue réécrite (l'original était corrompu) --}}
@extends('layouts.app')
@section('title','Reels')
@section('content')
<div class="max-w-5xl mx-auto px-4 py-6">
    <div class="flex items-center justify-between gap-3 mb-5">
        <h1 class="text-2xl font-bold">Reels</h1>
        <a href="{{ route('reels.create') }}" class="btn btn-primary">+ Créer un reel</a>
    </div>

    @if($reels->count())
    <div class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 gap-4">
        @foreach($reels as $reel)
        <div class="card card-flush overflow-hidden" x-data="{playing:false}">
            <div class="aspect-9-16 bg-black relative">
                <video src="{{ $reel->video_url }}" @if($reel->thumbnail_url) poster="{{ $reel->thumbnail_url }}" @endif
                       class="w-full h-full object-cover" playsinline loop preload="metadata"
                       @click="playing ? ($el.pause(), playing=false) : ($el.play(), playing=true, fetch('/reels/{{ $reel->id }}/view',{method:'POST',headers:{'X-CSRF-TOKEN':window.csrfToken,'Accept':'application/json'}}))"></video>
                <span class="absolute inset-0 flex items-center justify-center text-4xl pointer-events-none" x-show="!playing" style="color:rgba(255,255,255,.85)">▶</span>
                <span class="absolute bottom-2 left-2 text-xs text-white" style="text-shadow:0 1px 3px rgba(0,0,0,.8)">
                    👁 {{ number_format($reel->views_count) }}
                </span>
            </div>
            <div class="p-2">
                <div class="flex items-center gap-2">
                    <img src="{{ $reel->user->avatar_url ?? '/images/default-avatar.svg' }}" class="avatar avatar-xs">
                    <span class="text-sm font-semibold truncate-1">{{ $reel->user->full_name }}</span>
                </div>
                @if($reel->post?->content)<p class="text-xs text-muted mt-1 truncate-2">{{ $reel->post->content }}</p>@endif
                @if($reel->audio_name)<p class="text-xs text-muted mt-1">🎵 {{ $reel->audio_name }}@if($reel->audio_artist) — {{ $reel->audio_artist }}@endif</p>@endif
                @if($reel->remixes_count)<p class="text-xs text-muted">{{ $reel->remixes_count }} remix</p>@endif
            </div>
        </div>
        @endforeach
    </div>
    <div class="mt-6">{{ $reels->links() }}</div>
    @else
    <div class="card card-body text-center py-14">
        <div class="text-5xl mb-3">🎞️</div>
        <p class="font-semibold">Aucun reel pour l'instant</p>
        <p class="text-muted text-sm mb-4">Publiez une courte vidéo verticale pour lancer le mouvement.</p>
        <a href="{{ route('reels.create') }}" class="btn btn-primary mx-auto">Créer un reel</a>
    </div>
    @endif
</div>
@endsection
