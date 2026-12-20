{{-- Carte vidéo réutilisable. $video = Post de type video --}}
@php $m = $video->media->first(); @endphp
<a href="{{ route('watch.show', $video) }}{{ isset($list) ? '?list='.$list : '' }}" class="block group">
    <div class="aspect-16-9 bg-hover rounded-lg overflow-hidden relative">
        @if($m?->thumbnail_url)
            <img src="{{ $m->thumbnail_url }}" alt="" class="w-full h-full object-cover" loading="lazy">
        @elseif($m)
            <video src="{{ $m->url }}#t=1" class="w-full h-full object-cover" preload="metadata" muted></video>
        @else
            <div class="w-full h-full flex items-center justify-center text-muted"><x-icon name="clapper" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> </div>
        @endif
        <span class="video-play-btn absolute inset-0 flex items-center justify-center opacity-0 group-hover:opacity-100 transition"><x-icon name="play" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> </span>
        @if($m?->duration)
            <span class="absolute bottom-2 right-2 px-1.5 py-0.5 rounded text-xs text-white" style="background:rgba(0,0,0,.75)">{{ $m->duration_formatted }}</span>
        @endif
    </div>
    <div class="flex gap-2 mt-2">
        <img src="{{ $video->user->avatar_url ?? '/images/default-avatar.svg' }}" class="avatar avatar-sm flex-shrink-0" alt="">
        <div class="min-w-0">
            <div class="font-semibold text-sm truncate-2 group-hover:text-primary">{{ $video->content ?: 'Vidéo' }}</div>
            <div class="text-xs text-muted">{{ $video->user->full_name }}</div>
            <div class="text-xs text-muted">{{ number_format($video->views_count) }} vues · {{ $video->created_at->diffForHumans() }}</div>
        </div>
    </div>
</a>
