@extends('layouts.app')
@section('title', $profile->full_name.' — Vidéos')
@section('content')
<div class="max-w-5xl mx-auto px-4 py-6">
    <h2 class="text-xl font-bold mb-4"><x-icon name="clapper" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> Vidéos de {{ $profile->first_name }}</h2>
    @if($videos->isEmpty())
        <x-empty icon="🎬" title="Aucune vidéo publiée" />
    @else
    <div class="grid grid-cols-2 md:grid-cols-3 gap-4">
        @foreach($videos as $post)
        <a href="{{ route('watch.show', $post) }}" class="card p-0 overflow-hidden block hover:shadow-card-hover transition">
            <div class="aspect-video relative">
                <img src="{{ $post->media->first()?->thumbnail_url ?? $post->media->first()?->url ?? asset('images/placeholder.svg') }}" class="w-full h-full object-cover">
                <div class="absolute inset-0 bg-black/20 flex items-center justify-center opacity-0 hover:opacity-100 transition">
                    <div class="w-12 h-12 bg-white/90 rounded-full flex items-center justify-center">
                        <svg class="w-5 h-5 ml-1" fill="currentColor" viewBox="0 0 24 24"><polygon points="5 3 19 12 5 21"/></svg>
                    </div>
                </div>
                @if($post->media->first()?->duration)
                <div class="absolute bottom-2 right-2 bg-black/70 text-white text-xs px-1.5 py-0.5 rounded">
                    {{ gmdate('i:s', $post->media->first()->duration) }}
                </div>
                @endif
            </div>
            <div class="p-2">
                <p class="text-sm font-semibold truncate-1">{{ $post->content ?: 'Vidéo' }}</p>
                <p class="text-xs text-muted">{{ number_format($post->views_count) }} vues · {{ $post->created_at->diffForHumans() }}</p>
            </div>
        </a>
        @endforeach
    </div>
    <div class="mt-4">{{ $videos->links() }}</div>
    @endif
</div>
@endsection
