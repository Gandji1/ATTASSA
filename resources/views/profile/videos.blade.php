@extends('layouts.app')
@section('title', $profile->full_name.' — Vidéos')
@section('content')
<div class="max-w-5xl mx-auto px-4 py-6">
    @include('profile._mini')
    <div class="flex items-center justify-between mb-4">
        <h2 class="text-xl font-bold"><x-icon name="clapper" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> Vidéos de {{ $profile->first_name }}</h2>
        @if($profile->id === auth()->id())
        <button @click="$dispatch('open-post-modal')" class="btn btn-primary btn-sm">{{ __('+ Publier une vidéo') }}</button>
        @endif
    </div>

    @if($replays->isNotEmpty())
    <section class="mb-6" data-profile-replays>
        <h3 class="font-bold mb-2">{{ __('Lives enregistrés') }}</h3>
        <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-3">
            @foreach($replays as $live)
            <a href="{{ route('lives.replay', $live) }}" class="card p-0 overflow-hidden block hover:shadow-card-hover transition">
                <div class="relative bg-black" style="aspect-ratio:16/9">
                    <img src="{{ $live->replay_thumb_url ?: asset('images/placeholder.svg') }}" alt="" class="w-full h-full object-cover" loading="lazy">
                    <span class="absolute top-1.5 left-1.5 bg-red-600 text-white text-[10px] font-bold px-1.5 py-0.5 rounded">{{ __('LIVE') }}</span>
                    @unless($live->replay_public)<span class="absolute top-1.5 right-1.5 bg-black/70 text-white text-[10px] font-bold px-1.5 py-0.5 rounded">{{ __('Privé') }}</span>@endunless
                    @if($live->started_at && $live->ended_at)
                    <span class="absolute bottom-1.5 right-1.5 bg-black/70 text-white text-xs px-1.5 py-0.5 rounded">{{ gmdate($live->started_at->diffInSeconds($live->ended_at) >= 3600 ? 'G:i:s' : 'i:s', $live->started_at->diffInSeconds($live->ended_at)) }}</span>
                    @endif
                </div>
                <div class="p-2">
                    <p class="text-sm font-semibold truncate-1">{{ $live->title ?: 'Live' }}</p>
                    <p class="text-xs text-muted">{{ $live->ended_at?->diffForHumans() }}</p>
                </div>
            </a>
            @endforeach
        </div>
    </section>
    @endif

    @if($videos->isEmpty() && $replays->isEmpty())
        <x-empty icon="🎬" :title="__('Aucune vidéo publiée')" />
    @elseif($videos->isNotEmpty())
    @if($replays->isNotEmpty())<h3 class="font-bold mb-2">{{ __('Vidéos et reels') }}</h3>@endif
    <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-3" data-profile-videos>
        @foreach($videos as $post)
        @php
            $m = $post->media->firstWhere('type', 'video') ?? $post->media->first();
            $reel = $post->reel;
            $href = $post->type === 'video' ? route('watch.show', $post) : ($reel && ! $reel->from_post ? route('reels.show', $reel) : route('posts.show', $post));
            $thumb = $m?->thumbnail_url ?: ($reel?->thumbnail_url) ?: asset('images/placeholder.svg');
            $dur = $m?->duration ?: $reel?->duration;
        @endphp
        <a href="{{ $href }}" class="card p-0 overflow-hidden block hover:shadow-card-hover transition">
            <div class="relative bg-black" style="aspect-ratio:16/9">
                <img src="{{ $thumb }}" alt="" class="w-full h-full object-cover" loading="lazy">
                <div class="absolute inset-0 flex items-center justify-center"><span class="w-10 h-10 bg-black/50 rounded-full flex items-center justify-center"><svg class="w-4 h-4 ml-0.5 text-white" fill="currentColor" viewBox="0 0 24 24"><polygon points="5 3 19 12 5 21"/></svg></span></div>
                @if($post->type === 'reel')<span class="absolute top-1.5 left-1.5 bg-black/60 text-white text-[10px] font-bold px-1.5 py-0.5 rounded">{{ __('REEL') }}</span>@endif
                @if($dur)<span class="absolute bottom-1.5 right-1.5 bg-black/70 text-white text-xs px-1.5 py-0.5 rounded">{{ gmdate('i:s', $dur) }}</span>@endif
            </div>
            <div class="p-2">
                <p class="text-sm font-semibold truncate-1">{{ $post->content ?: ($post->type === 'reel' ? 'Reel' : 'Vidéo') }}</p>
                <p class="text-xs text-muted">{{ number_format($post->views_count ?? 0) }} vues · {{ ($post->published_at ?? $post->created_at)->diffForHumans() }}</p>
            </div>
        </a>
        @endforeach
    </div>
    <div class="mt-4">{{ $videos->links() }}</div>
    @endif
</div>
@endsection
