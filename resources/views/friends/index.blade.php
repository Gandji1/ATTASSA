@extends('layouts.app')
@section('title','Amis')
@section('content')
<div class="max-w-4xl mx-auto px-4 py-6" x-data="{tab:'requests', tabs:['requests','friends','suggestions','sent','muted','blocked'], fromHash(){ const h=location.hash.slice(1); this.tab=this.tabs.includes(h)?h:this.tab; }}" x-init="fromHash()" @hashchange.window="fromHash()">
    <div class="flex items-center justify-between mb-6">
        <h1 class="text-2xl font-bold">Amis</h1>
        <a href="{{ route('friends.lists') }}" class="btn-ghost text-sm"><x-icon name="list" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> Mes listes d'amis</a>
    </div>
    <div class="tab-nav mb-6 overflow-x-auto">
        <button @click="tab='requests'" :class="tab==='requests'?'active':''" class="tab-item">Demandes {{ $requests->count() ? '('.$requests->count().')':'' }}</button>
        <button @click="tab='friends'" :class="tab==='friends'?'active':''" class="tab-item">Tous les amis</button>
        <button @click="tab='suggestions'" :class="tab==='suggestions'?'active':''" class="tab-item">Suggestions</button>
        <button @click="tab='sent'" :class="tab==='sent'?'active':''" class="tab-item">Envoyées</button>
        <button @click="tab='muted'" :class="tab==='muted'?'active':''" class="tab-item">Masqués {{ $muted->count() ? '('.$muted->count().')':'' }}</button>
        <button @click="tab='blocked'" :class="tab==='blocked'?'active':''" class="tab-item">Bloqués {{ $blocked->count() ? '('.$blocked->count().')':'' }}</button>
    </div>

    {{-- Demandes reçues --}}
    <div x-show="tab==='requests'">
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            @forelse($requests as $req)
            <div class="card card-body flex items-center gap-3">
                <img src="{{ $req->sender->avatar_url }}" class="avatar avatar-md">
                <div class="flex-1 min-w-0">
                    <a href="{{ $req->sender->profile_url }}" class="font-semibold hover:underline">{{ $req->sender->full_name }}</a>
                    <p class="text-xs text-muted">{{ $req->created_at->diffForHumans() }}</p>
                </div>
                <div class="flex gap-2">
                    <button onclick="act('/friendships/{{ $req->id }}/accept').then(()=>this.closest('.card').remove())" class="btn-primary text-xs py-1.5">Accepter</button>
                    <button onclick="act('/friendships/{{ $req->id }}/decline').then(()=>this.closest('.card').remove())" class="btn-ghost text-xs py-1.5">Refuser</button>
                </div>
            </div>
            @empty
            <x-empty span="col-span-2" icon="🤝" title="Aucune demande en attente" text="Retrouvez vos amis dans l'onglet Suggestions." />
            @endforelse
        </div>
    </div>

    {{-- Tous les amis --}}
    <div x-show="tab==='friends'" x-cloak>
        <div class="grid grid-cols-2 md:grid-cols-3 gap-4">
            @forelse($friends as $friend)
            <div class="card text-center hover:shadow-card-hover transition p-3">
                <a href="{{ $friend->profile_url }}">
                    <img src="{{ $friend->avatar_url }}" class="avatar avatar-xl mx-auto mb-2">
                    <p class="font-semibold text-sm">{{ $friend->full_name }}</p>
                </a>
                <button onclick="if(confirm('Retirer {{ e($friend->first_name) }} de vos amis ?')) act('/friends/{{ $friend->id }}','DELETE').then(()=>this.closest('.card').remove())" class="btn-ghost text-xs py-1 w-full mt-2">Retirer</button>
            </div>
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
                <button onclick="act('/friends/{{ $suggest->id }}/send').then(()=>{this.textContent='✉️ Envoyée';this.disabled=true})" class="btn-primary text-xs py-1.5 w-full mt-2">+ Ajouter</button>
            </div>
            @empty
            <x-empty span="col-span-3" icon="🔎" title="Aucune suggestion pour le moment" text="Utilisez la recherche pour trouver quelqu'un par son nom ou son numéro." :href="route('search.index')" action="Rechercher"/>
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
                <button onclick="act('/friendships/{{ $s->id }}','DELETE').then(()=>this.closest('.card').remove())" class="btn-ghost text-xs py-1.5 w-full mt-2">Annuler</button>
            </div>
            @empty
            <x-empty span="col-span-3" icon="📨" title="Aucune demande envoyée" />
            @endforelse
        </div>
    </div>

    {{-- Comptes masqués du fil --}}
    <div x-show="tab==='muted'" x-cloak>
        <p class="text-sm text-muted mb-3">Leurs publications n'apparaissent plus dans votre fil. Ils ne sont pas prévenus.</p>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            @forelse($muted as $m)
            @if($m->muted)
            <div class="card card-body flex items-center gap-3">
                <img src="{{ $m->muted->avatar_url }}" class="avatar avatar-md">
                <a href="{{ $m->muted->profile_url }}" class="flex-1 font-semibold hover:underline truncate">{{ $m->muted->full_name }}</a>
                <button onclick="act('/users/{{ $m->muted->id }}/unmute').then(()=>this.closest('.card').remove())" class="btn-ghost text-xs py-1.5">Réafficher</button>
            </div>
            @endif
            @empty
            <div class="col-span-2 text-center py-10 text-muted">Aucun compte masqué.</div>
            @endforelse
        </div>
    </div>

    {{-- Comptes bloqués --}}
    <div x-show="tab==='blocked'" x-cloak>
        <p class="text-sm text-muted mb-3">Une personne bloquée ne peut plus voir votre profil, vous écrire ni vous ajouter.</p>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            @forelse($blocked as $b)
            @if($b->blocked)
            <div class="card card-body flex items-center gap-3">
                <img src="{{ $b->blocked->avatar_url }}" class="avatar avatar-md">
                <span class="flex-1 font-semibold truncate">{{ $b->blocked->full_name }}</span>
                <button onclick="act('/users/{{ $b->blocked->id }}/unblock').then(()=>this.closest('.card').remove())" class="btn-ghost text-xs py-1.5">Débloquer</button>
            </div>
            @endif
            @empty
            <div class="col-span-2 text-center py-10 text-muted">Aucun compte bloqué.</div>
            @endforelse
        </div>
    </div>
</div>
@endsection
