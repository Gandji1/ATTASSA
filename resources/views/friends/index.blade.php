@extends('layouts.app')
@section('title','Amis')
@section('content')
<div class="max-w-4xl mx-auto px-4 py-6" x-data="{tab:'requests'}">
    <h1 class="text-2xl font-bold mb-6">Amis</h1>
    <div class="tab-nav mb-6">
        <button @click="tab='requests'" :class="tab==='requests'?'active':''" class="tab-item">Demandes {{ $requests->count() ? '('.$requests->count().')':'' }}</button>
        <button @click="tab='friends'" :class="tab==='friends'?'active':''" class="tab-item">Tous les amis</button>
        <button @click="tab='suggestions'" :class="tab==='suggestions'?'active':''" class="tab-item">Suggestions</button>
        <button @click="tab='sent'" :class="tab==='sent'?'active':''" class="tab-item">Demandes envoyées</button>
    </div>

    {{-- Demandes reçues --}}
    <div x-show="tab==='requests'">
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            @forelse($requests as $req)
            <div class="card flex items-center gap-3">
                <img src="{{ $req->sender->avatar_url }}" class="avatar avatar-md">
                <div class="flex-1 min-w-0">
                    <a href="{{ $req->sender->profile_url }}" class="font-semibold hover:underline">{{ $req->sender->full_name }}</a>
                    <p class="text-xs text-muted">{{ $req->created_at->diffForHumans() }}</p>
                </div>
                <div class="flex gap-2">
                    <button onclick="fetch('/friendships/{{ $req->id }}/accept',{method:'POST',headers:{'X-CSRF-TOKEN':'{{ csrf_token() }}'}}).then(()=>this.closest('.card').remove())" class="btn-primary text-xs py-1.5">Accepter</button>
                    <button onclick="fetch('/friendships/{{ $req->id }}',{method:'DELETE',headers:{'X-CSRF-TOKEN':'{{ csrf_token() }}'}}).then(()=>this.closest('.card').remove())" class="btn-ghost text-xs py-1.5">Refuser</button>
                </div>
            </div>
            @empty
            <div class="col-span-2 text-center py-10 text-muted">Aucune demande en attente.</div>
            @endforelse
        </div>
    </div>

    {{-- Tous les amis --}}
    <div x-show="tab==='friends'" x-cloak>
        <div class="grid grid-cols-2 md:grid-cols-3 gap-4">
            @forelse($friends as $friend)
            <a href="{{ $friend->profile_url }}" class="card text-center hover:shadow-card-hover transition p-3">
                <img src="{{ $friend->avatar_url }}" class="avatar avatar-xl mx-auto mb-2">
                <p class="font-semibold text-sm">{{ $friend->full_name }}</p>
            </a>
            @empty
            <div class="col-span-3 text-center py-10 text-muted">Vous n'avez pas encore d'amis.</div>
            @endforelse
        </div>
    </div>

    {{-- Suggestions --}}
    <div x-show="tab==='suggestions'" x-cloak>
        <div class="grid grid-cols-2 md:grid-cols-3 gap-4">
            @forelse($suggestions as $suggest)
            <div class="card text-center p-4">
                <img src="{{ $suggest->avatar_url }}" class="avatar avatar-xl mx-auto mb-2">
                <a href="{{ $suggest->profile_url }}" class="font-semibold text-sm hover:underline block">{{ $suggest->full_name }}</a>
                <button onclick="fetch('/friends/{{ $suggest->id }}/send',{method:'POST',headers:{'X-CSRF-TOKEN':'{{ csrf_token() }}'}}).then(()=>this.textContent='✉️ Envoyée')" class="btn-primary text-xs py-1.5 w-full mt-2">+ Ajouter</button>
            </div>
            @empty
            <div class="col-span-3 text-center py-10 text-muted">Aucune suggestion.</div>
            @endforelse
        </div>
    </div>

    {{-- Demandes envoyées --}}
    <div x-show="tab==='sent'" x-cloak>
        <div class="grid grid-cols-2 md:grid-cols-3 gap-4">
            @forelse($sent as $s)
            <div class="card text-center p-4">
                <img src="{{ $s->receiver->avatar_url }}" class="avatar avatar-xl mx-auto mb-2">
                <a href="{{ $s->receiver->profile_url }}" class="font-semibold text-sm hover:underline block">{{ $s->receiver->full_name }}</a>
                <button onclick="fetch('/friendships/{{ $s->id }}',{method:'DELETE',headers:{'X-CSRF-TOKEN':'{{ csrf_token() }}'}}).then(()=>this.closest('.card').remove())" class="btn-ghost text-xs py-1.5 w-full mt-2">Annuler</button>
            </div>
            @empty
            <div class="col-span-3 text-center py-10 text-muted">Aucune demande envoyée.</div>
            @endforelse
        </div>
    </div>
</div>
@endsection
