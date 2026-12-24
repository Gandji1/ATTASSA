@extends('layouts.app')
@section('title', 'Reel de '.$reel->user->full_name)
@section('content')
<div class="max-w-xl mx-auto px-4 py-6">
    <a href="{{ route('reels.index') }}" class="text-sm text-primary">{{ __('← Reels') }}</a>
    <div class="mt-3">
        @include('components.post-card', ['post' => $reel->post])
        @include('reels._meta', ['reel' => $reel])
    </div>
    @if($remixes->isNotEmpty())
    <h2 class="font-bold mt-6 mb-3">Remix ({{ $reel->remixes_count }})@if($reel->duets_count || $reel->stitches_count) <span class="text-sm font-normal text-muted">· {{ $reel->duets_count }} duo(s) · {{ $reel->stitches_count }} collage(s)</span>@endif</h2>
    <div class="grid grid-cols-3 gap-3">
        @foreach($remixes as $r)
        <a href="{{ route('reels.show', $r) }}" class="block">
            <div class="aspect-9-16 bg-black rounded-lg overflow-hidden relative">
                @if($r->thumbnail_url)<img src="{{ $r->thumbnail_url }}" alt="" class="w-full h-full object-cover">@else<video src="{{ $r->video_url }}#t=0.5" class="w-full h-full object-cover" preload="metadata" muted></video>@endif
            </div>
            <p class="text-xs mt-1 truncate">{{ $r->user->full_name }}@if($r->remix_type) · <span class="text-primary">{{ \App\Models\Reel::TYPES[$r->remix_type] ?? '' }}</span>@endif</p>
        </a>
        @endforeach
    </div>
    @endif
</div>
@endsection
