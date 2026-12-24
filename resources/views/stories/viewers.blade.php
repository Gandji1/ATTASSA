{{-- Vue réécrite (l'original était corrompu) --}}
@extends('layouts.app')
@section('title','Vues de la story')
@section('content')
<div class="max-w-2xl mx-auto px-4 py-6">
    <a href="{{ route('stories.archive') }}" class="text-sm text-primary">{{ __('← Mes stories') }}</a>
    <h1 class="text-2xl font-bold mt-2 mb-1">{{ __('Vues de la story') }}</h1>
    <p class="text-muted text-sm mb-5">
        Publiée {{ $story->created_at->diffForHumans() }} ·
        {{ number_format($story->views_count) }} vue(s)
        @if($story->expires_at) · expire {{ $story->expires_at->diffForHumans() }}@endif
    </p>

    <div class="card card-flush">
        @forelse($viewers as $vue)
        <a href="{{ route('profile.show', $vue->user->username) }}"
           class="flex items-center gap-3 p-3 hover:bg-hover" style="border-bottom:1px solid var(--c-border)">
            <img src="{{ $vue->user->avatar_url ?? '/images/default-avatar.svg' }}" class="avatar avatar-sm">
            <div class="flex-1 min-w-0">
                <div class="font-semibold text-sm">{{ $vue->user->full_name }}</div>
                <div class="text-xs text-muted">{{ '@'.$vue->user->username }}</div>
            </div>
            <span class="text-xs text-muted whitespace-nowrap">
                {{ $vue->viewed_at ? $vue->viewed_at->diffForHumans() : '' }}
            </span>
        </a>
        @empty
        <div class="p-12 text-center text-muted">{{ __('Personne n\'a encore vu cette story.') }}</div>
        @endforelse
    </div>
    <div class="mt-4">{{ $viewers->links() }}</div>
    @if(isset($replies) && $replies->isNotEmpty())
    <h2 class="text-lg font-bold mt-8 mb-3">{{ __('Réponses') }}</h2>
    <div class="card card-flush">
        @foreach($replies as $rep)
        <div class="flex items-start gap-3 p-3" style="border-bottom:1px solid var(--c-border)">
            <img src="{{ $rep->user->avatar_url }}" class="avatar avatar-sm">
            <div class="flex-1"><div class="font-semibold text-sm">{{ $rep->user->full_name }}</div>
            <div class="text-sm">{{ $rep->emoji ?: $rep->message?->content }}</div></div>
            <a href="{{ route('messages.show', $rep->message?->conversation_id) }}" class="text-xs text-primary">{{ __('Répondre') }}</a>
        </div>
        @endforeach
    </div>
    @endif
</div>
@endsection
