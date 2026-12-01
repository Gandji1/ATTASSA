{{-- Vue réécrite (l'original était corrompu) --}}
@extends('layouts.app')
@section('title', $playlist->title.' – Watch')
@section('content')
<div class="max-w-6xl mx-auto px-4 py-6">
    <a href="{{ route('watch.index') }}" class="text-sm text-primary">← Watch</a>
    <div class="card card-body mt-3 mb-5">
        <h1 class="text-2xl font-bold">{{ $playlist->title }}</h1>
        <div class="text-sm text-muted">
            {{ $playlist->videos->count() }} vidéo(s) · créée par {{ $playlist->user->full_name }}
            · {{ $playlist->privacy === 'public' ? 'Publique' : 'Privée' }}
        </div>
        @if($playlist->description)<p class="text-sm mt-2">{{ $playlist->description }}</p>@endif
    </div>

    @if($playlist->videos->count())
    <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-5">
        @foreach($playlist->videos as $video)
            @include('watch._card', ['video'=>$video])
        @endforeach
    </div>
    @else
    <div class="card card-body text-center text-muted py-12">Cette playlist est vide.</div>
    @endif
</div>
@endsection
