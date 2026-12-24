@extends('layouts.app')
@section('title','Jeux')
@section('content')
<div class="max-w-3xl mx-auto px-4 py-6">
    <h1 class="text-2xl font-bold mb-1"><x-icon name="gamepad" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Jeux') }}</h1>
    <p class="text-muted text-sm mb-6">{{ __('Seul contre l\'ordinateur, ou en direct avec un ami') }}</p>
    <div class="grid sm:grid-cols-2 gap-4 mb-6">
        @foreach($games as $game)
        <a href="{{ $game['url'] }}" class="card overflow-hidden hover:shadow-lg transition-shadow block" style="text-decoration:none;color:inherit" data-game-card="{{ $game['id'] }}">
            <div class="h-28 flex items-center justify-center text-6xl" style="background:{{ $game['bg'] }}" aria-hidden="true">{{ $game['icon'] }}</div>
            <div class="p-4">
                <h4 class="font-bold">{{ $game['name'] }}</h4>
                <p class="text-sm text-muted">{{ $game['description'] }}</p>
                <span class="inline-block mt-2 text-xs font-semibold px-2 py-0.5 rounded-full bg-primary/10 text-primary">{{ $game['tag'] }}</span>
            </div>
        </a>
        @endforeach
    </div>
    @include('games._lobby')
</div>
@endsection
