@extends('layouts.app')
@section('title', $game['name'])
@section('content')
<div class="max-w-3xl mx-auto px-4 py-6">
    <div class="flex items-center gap-3 mb-4">
        <a href="{{ route('games.index') }}" class="btn-ghost text-sm">{{ __('← Jeux') }}</a>
        <h1 class="text-xl font-bold"><x-icon name="gamepad" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ $game['name'] }}</h1>
    </div>
    @include('games._lobby')
</div>
@endsection
