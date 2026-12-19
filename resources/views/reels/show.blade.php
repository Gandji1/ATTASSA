@extends('layouts.app')
@section('title', 'Reel de '.$reel->user->full_name)
@section('content')
<div class="max-w-xl mx-auto px-4 py-6">
    <a href="{{ route('reels.index') }}" class="text-sm text-primary">← Reels</a>
    <div class="mt-3">
        @include('components.post-card', ['post' => $reel->post])
        @include('reels._meta', ['reel' => $reel])
    </div>
    @if($remixes->isNotEmpty())
    <h2 class="font-bold mt-6 mb-3">Remix ({{ $reel->remixes_count }})</h2>
    <div class="grid grid-cols-3 gap-3">
        @foreach($remixes as $r)
        <a href="{{ route('reels.show', $r) }}" class="block">
            <div class="aspect-9-16 bg-black rounded-lg overflow-hidden relative">
                @if($r->thumbnail_url)<img src="{{ $r->thumbnail_url }}" alt="" class="w-full h-full object-cover">@else<video src="{{ $r->video_url }}#t=0.5" class="w-full h-full object-cover" preload="metadata" muted></video>@endif
            </div>
            <p class="text-xs mt-1 truncate">{{ $r->user->full_name }}</p>
        </a>
        @endforeach
    </div>
    @endif
</div>
@endsection
