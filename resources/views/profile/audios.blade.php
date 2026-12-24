@extends('layouts.app')
@section('title', $profile->full_name.' — Audios')
@section('content')
<div class="max-w-5xl mx-auto px-4 py-6">
    @include('profile._mini')
    <div class="flex items-center justify-between mb-4">
        <h2 class="text-xl font-bold"><x-icon name="music" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> Audios de {{ $profile->first_name }}</h2>
        @if($profile->id === auth()->id())
        <button @click="$dispatch('open-post-modal')" class="btn btn-primary btn-sm">{{ __('+ Publier un audio') }}</button>
        @endif
    </div>
    @if($audios->isEmpty())
        <x-empty icon="🎵" :title="__('Aucun audio publié')" />
    @else
    <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-3" data-profile-audios>
        @foreach($audios as $post)
        @php $m = $post->media->firstWhere('type', 'audio'); @endphp
        <a href="{{ route('posts.show', $post) }}" class="card p-0 overflow-hidden block hover:shadow-card-hover transition">
            <div class="relative" style="aspect-ratio:1/1;background:linear-gradient(135deg,var(--c-primary,#F97316),#8B5CF6)">
                @if($m?->thumbnail_url)<img src="{{ $m->thumbnail_url }}" alt="" class="absolute inset-0 w-full h-full object-cover" loading="lazy">
                @else<div class="absolute inset-0 flex items-center justify-center text-white/40"><x-icon name="music" class="w-16 h-16" /></div>@endif
                <div class="absolute inset-0 flex items-center justify-center"><span class="w-10 h-10 bg-black/50 rounded-full flex items-center justify-center"><svg class="w-4 h-4 ml-0.5 text-white" fill="currentColor" viewBox="0 0 24 24"><polygon points="5 3 19 12 5 21"/></svg></span></div>
                @if($m?->duration)<span class="absolute bottom-1.5 right-1.5 bg-black/70 text-white text-xs px-1.5 py-0.5 rounded">{{ gmdate('i:s', $m->duration) }}</span>@endif
            </div>
            <div class="p-2">
                <p class="text-sm font-semibold truncate-1">{{ $post->content ?: 'Audio' }}</p>
                <p class="text-xs text-muted">{{ ($post->published_at ?? $post->created_at)->diffForHumans() }}</p>
            </div>
        </a>
        @endforeach
    </div>
    <div class="mt-4">{{ $audios->links() }}</div>
    @endif
</div>
@endsection
