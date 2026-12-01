@extends('layouts.app')
@section('title','Jeux')
@section('content')
<div class="max-w-5xl mx-auto px-4 py-6">
    <h1 class="text-2xl font-bold mb-2">🎮 Jeux</h1>
    <p class="text-muted text-sm mb-6">Jouez et défiez vos amis</p>

    {{-- Jeux récents --}}
    @if(isset($recentActivity) && $recentActivity->count())
    <div class="card mb-6">
        <h3 class="font-bold mb-3">Activité récente</h3>
        <div class="space-y-2">
            @foreach($recentActivity as $activity)
            <div class="flex items-center gap-3 text-sm">
                <img src="{{ $activity->user->avatar_url }}" class="avatar avatar-sm">
                <p><span class="font-semibold">{{ $activity->user->full_name }}</span> {{ $activity->description }}</p>
                <span class="text-muted text-xs ml-auto">{{ $activity->created_at->diffForHumans() }}</span>
            </div>
            @endforeach
        </div>
    </div>
    @endif

    {{-- Grille de jeux --}}
    <div class="grid grid-cols-2 md:grid-cols-3 lg:grid-cols-4 gap-4">
        @foreach($games as $game)
        <div class="card text-center hover:shadow-card-hover transition cursor-pointer p-4">
            <img src="{{ $game['icon'] }}" class="w-16 h-16 rounded-2xl mx-auto mb-3 object-cover">
            <h4 class="font-semibold text-sm">{{ $game['name'] }}</h4>
            <p class="text-xs text-muted mb-3">{{ $game['description'] }}</p>
            <div class="flex gap-2">
                <a href="/games/{{ $game['id'] }}/play" class="btn-primary flex-1 text-xs py-1.5">Jouer</a>
                <button onclick="alert('Défi envoyé !')" class="btn-ghost flex-1 text-xs py-1.5">Défier</button>
            </div>
            @if($game['players'] > 0)
            <p class="text-[10px] text-muted mt-2">{{ number_format($game['players']) }} joueurs actifs</p>
            @endif
        </div>
        @endforeach
    </div>

    @if(count($games) === 0)
    <div class="card text-center py-16">
        <p class="text-5xl mb-4">🎮</p>
        <h3 class="text-lg font-semibold mb-2">Les jeux arrivent bientôt !</h3>
        <p class="text-muted text-sm">Restez connecté pour découvrir les premiers jeux disponibles sur Attasa Book.</p>
    </div>
    @endif
</div>
@endsection
