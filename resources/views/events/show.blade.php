@extends('layouts.app')
@section('title', $event->title)
@section('content')
<div class="max-w-3xl mx-auto px-4 py-6">
    <img src="{{ $event->cover_url }}" class="w-full h-64 object-cover rounded-xl mb-6">
    <div class="card mb-4">
        <h1 class="text-2xl font-bold mb-2">{{ $event->title }}</h1>
        <div class="space-y-2 text-sm">
            <div class="flex items-center gap-2"><span class="text-xl">📅</span><span>{{ $event->starts_at->format('l d F Y') }} à {{ $event->starts_at->format('H:i') }}</span></div>
            @if($event->location_name)<div class="flex items-center gap-2"><span class="text-xl">📍</span><span>{{ $event->location_name }}</span></div>@endif
            @if($event->type==='online' && $event->online_link)<div class="flex items-center gap-2"><span class="text-xl">🌐</span><a href="{{ $event->online_link }}" class="text-accent hover:underline" target="_blank">Lien de connexion</a></div>@endif
            <div class="flex items-center gap-2"><span class="text-xl">👤</span><span>Organisé par <a href="{{ $event->organizer->profile_url }}" class="text-accent hover:underline">{{ $event->organizer->full_name }}</a></span></div>
        </div>
        {{-- RSVP --}}
        <div class="flex gap-3 mt-4">
            <button onclick="fetch('/events/{{ $event->id }}/rsvp',{method:'POST',headers:{'Content-Type':'application/json','X-CSRF-TOKEN':'{{ csrf_token() }}'},body:JSON.stringify({status:'going'})}).then(()=>location.reload())" class="btn-primary {{ $userStatus==='going'?'opacity-100':'opacity-70' }}">✅ J'y vais</button>
            <button onclick="fetch('/events/{{ $event->id }}/rsvp',{method:'POST',headers:{'Content-Type':'application/json','X-CSRF-TOKEN':'{{ csrf_token() }}'},body:JSON.stringify({status:'interested'})}).then(()=>location.reload())" class="btn-ghost {{ $userStatus==='interested'?'ring-2 ring-primary':'' }}">⭐ Intéressé(e)</button>
            <button onclick="fetch('/events/{{ $event->id }}/rsvp',{method:'POST',headers:{'Content-Type':'application/json','X-CSRF-TOKEN':'{{ csrf_token() }}'},body:JSON.stringify({status:'not_going'})}).then(()=>location.reload())" class="btn-ghost">✗ Pas disponible</button>
        </div>
        <div class="flex gap-4 text-sm text-muted mt-2">
            <span>✅ {{ $event->going_count }} y vont</span>
            <span>⭐ {{ $interested }} intéressés</span>
        </div>
    </div>
    @if($event->description)
    <div class="card mb-4"><h3 class="font-bold mb-2">Description</h3><p class="text-sm whitespace-pre-line">{{ $event->description }}</p></div>
    @endif
    @if($going->count())
    <div class="card"><h3 class="font-bold mb-3">Personnes qui y vont</h3>
        <div class="flex flex-wrap gap-3">
            @foreach($going as $g)
            <a href="{{ $g->user->profile_url }}" title="{{ $g->user->full_name }}" class="flex flex-col items-center gap-1 w-16 text-center">
                <img src="{{ $g->user->avatar_url }}" class="avatar avatar-md">
                <span class="text-xs truncate w-full">{{ $g->user->first_name }}</span>
            </a>
            @endforeach
        </div>
    </div>
    @endif
</div>
@endsection
