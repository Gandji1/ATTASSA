@extends('layouts.app')
@section('title','Mes favoris')
@section('content')
<div class="max-w-2xl mx-auto px-4 py-6">
    <div class="flex items-center justify-between mb-6">
        <h1 class="text-2xl font-bold"><x-icon name="star" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Mes favoris') }}</h1>
        <a href="{{ route('feed.index') }}" class="btn-ghost text-sm">{{ __('← Retour au fil') }}</a>
    </div>
    @if($posts->isEmpty())
        <div class="card text-center py-16">
            <svg class="w-16 h-16 mx-auto mb-4 opacity-30" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1" d="M5 5a2 2 0 012-2h10a2 2 0 012 2v16l-7-3.5L5 21V5z"/></svg>
            <h3 class="text-lg font-semibold mb-2">{{ __('Aucun favori pour l\'instant') }}</h3>
            <p class="text-muted text-sm">{{ __('Touchez ☆ Favori sous une publication ou une vidéo pour la retrouver ici.') }}</p>
        </div>
    @else
        <div class="space-y-4">
            @foreach($posts as $savedPost)
                @if($savedPost->post)
                    @include('components.post-card', ['post' => $savedPost->post])
                @endif
            @endforeach
        </div>
        <div class="mt-6">{{ $posts->links() }}</div>
    @endif
</div>
@endsection
