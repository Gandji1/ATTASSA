@extends('layouts.app')
@section('title','Événements')
@section('content')
<div class="max-w-4xl mx-auto px-4 py-6">
    <div class="flex items-center justify-between mb-6">
        <h1 class="text-2xl font-bold">Événements</h1>
        <button onclick="document.getElementById('create-event-modal').classList.remove('hidden')" class="btn-primary">+ Créer un événement</button>
    </div>
    @if($going->count())
    <h2 class="text-lg font-semibold mb-3">Vos événements (J'y vais)</h2>
    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 mb-8">
        @foreach($going as $event)
        <a href="{{ route('events.show', $event) }}" class="card hover:shadow-card-hover transition block">
            <img src="{{ $event->cover_url }}" class="w-full h-32 object-cover rounded-lg mb-3">
            <p class="text-accent text-xs font-bold uppercase">{{ $event->starts_at->format('D, d M') }}</p>
            <p class="font-bold">{{ $event->title }}</p>
            <p class="text-xs text-muted">{{ $event->location_name ?? 'En ligne' }}</p>
        </a>
        @endforeach
    </div>
    @endif
    <h2 class="text-lg font-semibold mb-3">Événements à venir</h2>
    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
        @forelse($upcoming as $event)
        <a href="{{ route('events.show', $event) }}" class="card hover:shadow-card-hover transition block">
            <img src="{{ $event->cover_url }}" class="w-full h-32 object-cover rounded-lg mb-3">
            <p class="text-primary text-xs font-bold uppercase">{{ $event->starts_at->format('D, d M Y · H:i') }}</p>
            <p class="font-bold">{{ $event->title }}</p>
            <p class="text-xs text-muted">{{ $event->location_name ?? ($event->type === 'online' ? '🌐 En ligne' : '') }}</p>
            <div class="flex items-center gap-2 mt-2 text-xs text-muted">
                <span>✅ {{ $event->going_count }} y vont</span>
                <span>⭐ {{ $event->interested_count }} intéressés</span>
            </div>
        </a>
        @empty
        <div class="col-span-2 text-center py-10 text-muted">Aucun événement à venir.</div>
        @endforelse
    </div>
</div>
@endsection
