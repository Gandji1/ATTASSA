@extends('layouts.app')
@section('title','Archive des stories')
@section('content')
<div class="max-w-4xl mx-auto px-4 py-6">
    <h1 class="text-2xl font-bold mb-6">📁 Archive des stories</h1>
    <p class="text-muted text-sm mb-6">Vos stories expirées. Elles ne sont visibles que par vous.</p>
    @if($stories->isEmpty())
        <div class="card text-center py-12"><p class="text-muted">Aucune story archivée.</p></div>
    @else
    <div class="grid grid-cols-3 md:grid-cols-4 lg:grid-cols-6 gap-3">
        @foreach($stories as $story)
        <div class="aspect-story rounded-xl overflow-hidden relative cursor-pointer hover:opacity-90 transition"
             style="background:{{ $story->background_color ?? '#1C1E21' }}">
            @if($story->media_path)
            <img src="{{ $story->media_url }}" class="w-full h-full object-cover">
            @elseif($story->text_content)
            <div class="absolute inset-0 flex items-center justify-center p-2">
                <p class="text-white text-xs text-center font-semibold line-clamp-3">{{ $story->text_content }}</p>
            </div>
            @endif
            <div class="absolute bottom-0 left-0 right-0 bg-black/40 p-1">
                <p class="text-white text-[10px] text-center">{{ $story->created_at->format('d M') }}</p>
            </div>
        </div>
        @endforeach
    </div>
    <div class="mt-4">{{ $stories->links() }}</div>
    @endif
</div>
@endsection
