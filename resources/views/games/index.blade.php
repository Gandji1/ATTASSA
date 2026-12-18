@extends('layouts.app')
@section('title','Jeux')
@section('content')
<div class="max-w-3xl mx-auto px-4 py-6">
    <h1 class="text-2xl font-bold mb-1">🎮 Jeux</h1>
    <p class="text-muted text-sm mb-6">Jouez aux échecs contre vos amis</p>
    @foreach($games as $game)
    <div class="card card-body flex items-center gap-4 mb-6">
        <img src="{{ $game['icon'] }}" class="w-16 h-16 rounded-2xl" alt="">
        <div class="flex-1"><h4 class="font-semibold">{{ $game['name'] }}</h4><p class="text-sm text-muted">{{ $game['description'] }}</p></div>
    </div>
    @endforeach
    @include('games._lobby')
</div>
@endsection
