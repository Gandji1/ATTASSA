@extends('layouts.app')
@section('title', 'Vidéos créées à partir de la vidéo de '.$reel->user->full_name)
@section('content')
<div class="max-w-xl mx-auto px-4 py-6" data-creations>
    <a href="{{ $reel->from_post ? route('posts.show', $reel->post_id) : route('reels.show', $reel) }}" class="text-sm text-primary">← La vidéo d'origine</a>
    <div class="flex items-center gap-3 mt-3">
        <div class="w-16 shrink-0 bg-black rounded-lg overflow-hidden" style="aspect-ratio:9/16">
            @if($reel->thumbnail_url)<img src="{{ $reel->thumbnail_url }}" alt="" class="w-full h-full object-cover">@else<video src="{{ $reel->video_url }}#t=0.5" class="w-full h-full object-cover" preload="metadata" muted></video>@endif
        </div>
        <div class="min-w-0">
            <h1 class="text-xl font-bold">{{ $total }} vidéo{{ $total > 1 ? 's' : '' }} créée{{ $total > 1 ? 's' : '' }}</h1>
            <p class="text-sm text-muted">à partir de la vidéo de <b>{{ $reel->user->full_name }}</b>@if($isOwner) (la vôtre)@endif</p>
        </div>
    </div>

    <div class="tab-nav my-4 overflow-x-auto">
        <a href="{{ route('reels.creations', $reel) }}" class="tab-item {{ ! $type ? 'active' : '' }}">Toutes ({{ $total }})</a>
        @foreach(['duet' => 'Duos', 'stitch' => 'Collages', 'sound' => 'Avec le son', 'reply' => 'Réponses'] as $k => $l)
        <a href="{{ route('reels.creations', [$reel, 'type' => $k]) }}" class="tab-item {{ $type === $k ? 'active' : '' }}">{{ $l }} ({{ (int) ($counts[$k] ?? 0) }})</a>
        @endforeach
    </div>

    @if($list->isEmpty())
    <div class="card card-body text-center text-muted">
        <p>Aucune vidéo pour le moment.</p>
        <a href="{{ route('reels.create', ['mode' => 'duet', $reel->from_post ? 'post' : 'of' => $reel->from_post ? $reel->post_id : $reel->id]) }}" class="btn btn-primary mx-auto mt-3">Soyez le premier : faire un duo</a>
    </div>
    @else
    <div class="grid grid-cols-3 gap-3">
        @foreach($list as $r)
        <a href="{{ route('reels.show', $r) }}" class="block" data-creation>
            <div class="bg-black rounded-lg overflow-hidden relative" style="aspect-ratio:9/16">
                @if($r->thumbnail_url)<img src="{{ $r->thumbnail_url }}" alt="" class="w-full h-full object-cover" loading="lazy">@else<video src="{{ $r->video_url }}#t=0.5" class="w-full h-full object-cover" preload="metadata" muted></video>@endif
                <span class="absolute left-1 top-1 text-[10px] font-semibold px-1.5 py-0.5 rounded-full" style="background:rgba(0,0,0,.6);color:#fff">{{ \App\Models\Reel::TYPES[$r->remix_type] ?? 'Vidéo' }}</span>
                <span class="absolute left-1 bottom-1 text-[10px]" style="color:#fff;text-shadow:0 1px 3px #000"><x-icon name="eye" class="inline-block w-3 h-3" /> {{ number_format($r->views_count) }}</span>
            </div>
            <p class="text-xs mt-1 truncate">{{ $r->user->full_name }}</p>
        </a>
        @endforeach
    </div>
    <div class="mt-4">{{ $list->links() }}</div>
    @endif
</div>
@endsection
