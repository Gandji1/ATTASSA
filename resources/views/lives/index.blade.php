{{-- Vue réécrite (l'original était corrompu) --}}
@extends('layouts.app')
@section('title','Lives')
@section('content')
<div class="max-w-5xl mx-auto px-4 py-6">
    <div class="flex flex-wrap items-center justify-between gap-3 mb-5">
        <h1 class="text-2xl font-bold">Lives en cours</h1>
        <div class="flex gap-2">
            <a href="{{ route('lives.stats') }}" class="btn btn-ghost">Mes statistiques</a>
            <a href="{{ route('lives.create') }}" class="btn btn-primary">🔴 Démarrer un live</a>
        </div>
    </div>

    @if($lives->count())
    <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-5">
        @foreach($lives as $live)
        <a href="{{ route('lives.show', $live) }}" class="card card-flush overflow-hidden hover:shadow-lg transition">
            <div class="aspect-16-9 bg-hover relative">
                @if($live->thumbnail_url)
                    <img src="{{ $live->thumbnail_url }}" alt="" class="w-full h-full object-cover">
                @else
                    <div class="w-full h-full flex items-center justify-center text-4xl">🎥</div>
                @endif
                <span class="live-badge absolute top-2 left-2">● EN DIRECT</span>
                <span class="absolute bottom-2 right-2 px-1.5 py-0.5 rounded text-xs text-white" style="background:rgba(0,0,0,.75)">
                    👁 {{ number_format($live->total_viewers) }}
                </span>
            </div>
            <div class="p-3">
                <div class="font-semibold truncate-2">{{ $live->title ?: 'Live de '.$live->user->full_name }}</div>
                <div class="flex items-center gap-2 mt-2">
                    <img src="{{ $live->user->avatar_url ?? '/images/default-avatar.svg' }}" class="avatar avatar-xs">
                    <span class="text-sm text-muted">{{ $live->user->full_name }}</span>
                </div>
            </div>
        </a>
        @endforeach
    </div>
    @else
    <div class="card card-body text-center py-14">
        <div class="text-5xl mb-3">📡</div>
        <p class="font-semibold">Aucun live en cours</p>
        <p class="text-muted text-sm mb-4">Soyez le premier à passer en direct auprès de votre communauté.</p>
        <a href="{{ route('lives.create') }}" class="btn btn-primary mx-auto">Démarrer un live</a>
    </div>
    @endif
</div>
@endsection
