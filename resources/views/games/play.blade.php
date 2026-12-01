@extends('layouts.app')
@section('title', $game['name'])
@section('content')
<div class="max-w-5xl mx-auto px-4 py-4">
    <div class="flex items-center gap-3 mb-4">
        <a href="{{ route('games.index') }}" class="btn-ghost text-sm">← Jeux</a>
        <h1 class="text-xl font-bold">{{ $game['name'] }}</h1>
    </div>
    @if($game['url'])
    <div class="card p-0 overflow-hidden" style="height:600px">
        <iframe src="{{ $game['url'] }}" class="w-full h-full border-0" allowfullscreen sandbox="allow-scripts allow-same-origin allow-popups allow-forms"></iframe>
    </div>
    @else
    <div class="card text-center py-20">
        <p class="text-5xl mb-4">🎮</p>
        <h3 class="text-xl font-bold mb-2">{{ $game['name'] }}</h3>
        <p class="text-muted mb-6">{{ $game['description'] }}</p>
        <p class="text-sm text-muted">Ce jeu sera disponible prochainement. Restez connecté !</p>
    </div>
    @endif
</div>
@endsection
