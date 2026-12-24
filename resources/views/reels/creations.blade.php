@extends('layouts.app')
@section('title', 'Vidéos créées à partir de la vidéo de '.$reel->user->full_name)
@section('content')
<div class="max-w-xl mx-auto px-4 py-6" data-creations>
    <a href="{{ $reel->from_post ? route('posts.show', $reel->post_id) : route('reels.show', $reel) }}" class="text-sm text-primary">{{ __('← La publication d\'origine') }}</a>

    {{-- La vidéo principale d'abord --}}
    <div class="mt-3 rounded-2xl overflow-hidden bg-black mx-auto" data-creations-main style="max-width:30rem">
        <video src="{{ $reel->video_url }}" @if($reel->thumbnail_url) poster="{{ $reel->thumbnail_url }}" @endif controls playsinline preload="metadata" class="w-full bg-black" style="max-height:min(65vh,32rem);object-fit:contain"></video>
    </div>
    <div class="flex items-center gap-3 mt-3">
        <img src="{{ $reel->user->avatar_url ?? '/images/default-avatar.svg' }}" alt="" class="w-10 h-10 rounded-full object-cover shrink-0">
        <div class="min-w-0">
            <h1 class="text-lg font-bold leading-tight">{{ $total }} vidéo{{ $total > 1 ? 's' : '' }} créée{{ $total > 1 ? 's' : '' }}</h1>
            <p class="text-sm text-muted truncate">{{ __('à partir de la vidéo de') }} <b>{{ $reel->user->full_name }}</b>@if($isOwner) (la vôtre)@endif</p>
        </div>
    </div>

    <div class="tab-nav my-4 overflow-x-auto">
        <a href="{{ route('reels.creations', $reel) }}" class="tab-item {{ ! $type ? 'active' : '' }}">{{ __('Toutes (') }}{{ $total }})</a>
        @foreach(['duet' => 'Duos', 'stitch' => 'Collages', 'sound' => 'Avec le son', 'reply' => 'Réponses'] as $k => $l)
        <a href="{{ route('reels.creations', [$reel, 'type' => $k]) }}" class="tab-item {{ $type === $k ? 'active' : '' }}">{{ $l }} ({{ (int) ($counts[$k] ?? 0) }})</a>
        @endforeach
    </div>

    @if($list->isEmpty())
    <div class="card card-body text-center text-muted">
        <p>{{ __('Aucune vidéo pour le moment.') }}</p>
        <a href="{{ route('reels.create', ['mode' => 'duet', $reel->from_post ? 'post' : 'of' => $reel->from_post ? $reel->post_id : $reel->id]) }}" class="btn btn-primary mx-auto mt-3">{{ __('Soyez le premier : faire un duo') }}</a>
    </div>
    @else
    <div class="grid grid-cols-4 sm:grid-cols-5 gap-1.5" data-creations-grid>
        @foreach($list as $r)
        <a href="{{ route('reels.show', $r) }}" class="block" data-creation title="{{ $r->user->full_name }} · {{ \App\Models\Reel::TYPES[$r->remix_type] ?? 'Vidéo' }}">
            <div class="bg-black rounded-lg overflow-hidden relative" style="aspect-ratio:1/1">
                @if($r->thumbnail_url)<img src="{{ $r->thumbnail_url }}" alt="" class="w-full h-full object-cover" loading="lazy">@else<video src="{{ $r->video_url }}#t=0.5" class="w-full h-full object-cover" preload="metadata" muted></video>@endif
                <span class="absolute left-1 top-1 text-[9px] font-semibold px-1 py-px rounded-full" style="background:rgba(0,0,0,.6);color:#fff">{{ \App\Models\Reel::TYPES[$r->remix_type] ?? 'Vidéo' }}</span>
                <span class="absolute left-1 bottom-1 text-[9px]" style="color:#fff;text-shadow:0 1px 3px #000"><x-icon name="eye" class="inline-block w-2.5 h-2.5" /> {{ number_format($r->views_count) }}</span>
            </div>
            <p class="text-[10px] mt-0.5 truncate text-muted">{{ $r->user->full_name }}</p>
        </a>
        @endforeach
    </div>
    <div class="mt-4">{{ $list->links() }}</div>
    @endif
</div>
@endsection
