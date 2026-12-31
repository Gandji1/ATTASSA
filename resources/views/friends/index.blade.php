@extends('layouts.app')
@section('title','Abonnés et amis')
@section('content')
<div class="max-w-4xl mx-auto px-4 py-6" x-data="{tab:'retour', tabs:['retour','abonnes','abonnements','friends','suggestions','muted','blocked'], fromHash(){ const h=location.hash.slice(1); this.tab=this.tabs.includes(h)?h:this.tab; }}" x-init="fromHash()" @hashchange.window="fromHash()" data-direct="amis" data-direct-quand="notification" data-signature="{{ md5(collect([$retour, $abonnes, $abonnements, $friends])->map(fn ($l) => collect(method_exists($l, 'items') ? $l->items() : $l)->pluck('id')->implode(','))->implode('|')) }}">
    <div class="flex items-center justify-between mb-6">
        <h1 class="text-2xl font-bold">{{ __('Abonnés et amis') }}</h1>
        <a href="{{ route('friends.lists') }}" class="btn-ghost text-sm"><x-icon name="list" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Mes listes d\'amis') }}</a>
    </div>
    <div class="tab-nav mb-6 overflow-x-auto">
        <button @click="tab='retour'" :class="tab==='retour'?'active':''" class="tab-item">À suivre en retour {{ $retour->count() ? '('.$retour->count().')':'' }}</button>
        <button @click="tab='abonnes'" :class="tab==='abonnes'?'active':''" class="tab-item">Mes abonnés ({{ auth()->user()->followers_count }})</button>
        <button @click="tab='abonnements'" :class="tab==='abonnements'?'active':''" class="tab-item">Mes abonnements ({{ auth()->user()->following_count }})</button>
        <button @click="tab='friends'" :class="tab==='friends'?'active':''" class="tab-item">{{ __('Amis') }}</button>
        <button @click="tab='suggestions'" :class="tab==='suggestions'?'active':''" class="tab-item">{{ __('Suggestions') }}</button>
        <button @click="tab='muted'" :class="tab==='muted'?'active':''" class="tab-item">Masqués {{ $muted->count() ? '('.$muted->count().')':'' }}</button>
        <button @click="tab='blocked'" :class="tab==='blocked'?'active':''" class="tab-item">Bloqués {{ $blocked->count() ? '('.$blocked->count().')':'' }}</button>
    </div>

    {{-- Abonnés que je ne suis pas encore : les suivre en retour fait de nous des amis --}}
    <div x-show="tab==='retour'">
        <p class="text-sm text-muted mb-3">{{ __('Ces personnes se sont abonnées à vous. Si vous les suivez en retour, vous devenez amis.') }}</p>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            @forelse($retour as $u)
            <div class="card card-body flex items-center gap-3">
                <img src="{{ $u->avatar_url }}" alt="" class="avatar avatar-md">
                <div class="flex-1 min-w-0">
                    <a href="{{ $u->profile_url }}" class="font-semibold hover:underline">{{ $u->full_name }}</a>
                    <p class="text-xs text-muted">{{ $u->followers_count }} abonné{{ $u->followers_count > 1 ? 's' : '' }}</p>
                </div>
                <x-follow-button :user="$u" :follows-me="true" small />
            </div>
            @empty
            <x-empty span="col-span-2" icon="🤝" :title="__('Personne à suivre en retour')" :text="__('Retrouvez des comptes à suivre dans l\'onglet Suggestions.')" />
            @endforelse
        </div>
    </div>

    {{-- Mes abonnés --}}
    <div x-show="tab==='abonnes'" x-cloak>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            @forelse($abonnes as $u)
            <div class="card card-body flex items-center gap-3">
                <img src="{{ $u->avatar_url }}" alt="" class="avatar avatar-md">
                <div class="flex-1 min-w-0">
                    <a href="{{ $u->profile_url }}" class="font-semibold hover:underline">{{ $u->full_name }}</a>
                    <p class="text-xs text-muted">{{ $u->followers_count }} abonné{{ $u->followers_count > 1 ? 's' : '' }}</p>
                </div>
            </div>
            @empty
            <x-empty span="col-span-2" icon="👥" :title="__('Aucun abonné pour l\'instant')" :text="__('Publiez une vidéo ou un live : c\'est là que les abonnés arrivent.')" />
            @endforelse
        </div>
    </div>

    {{-- Mes abonnements --}}
    <div x-show="tab==='abonnements'" x-cloak>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            @forelse($abonnements as $u)
            <div class="card card-body flex items-center gap-3">
                <img src="{{ $u->avatar_url }}" alt="" class="avatar avatar-md">
                <div class="flex-1 min-w-0">
                    <a href="{{ $u->profile_url }}" class="font-semibold hover:underline">{{ $u->full_name }}</a>
                    <p class="text-xs text-muted">{{ $u->followers_count }} abonné{{ $u->followers_count > 1 ? 's' : '' }}</p>
                </div>
                <x-follow-button :user="$u" :following="true" small />
            </div>
            @empty
            <x-empty span="col-span-2" icon="➕" :title="__('Vous n\'êtes abonné à personne')" :text="__('Allez voir les suggestions.')" />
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
                <x-follow-button :user="$friend" :following="true" :follows-me="true" small />
            </div>
            @empty
            <div class="col-span-3 text-center py-10 text-muted">{{ __('Vous n\'avez pas encore d\'amis.') }}</div>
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
                <p class="text-xs text-muted mb-2">{{ $suggest->followers_count }} abonné{{ $suggest->followers_count > 1 ? 's' : '' }}</p>
                <x-follow-button :user="$suggest" small />
            </div>
            @empty
            <x-empty span="col-span-3" icon="🔎" :title="__('Aucune suggestion pour le moment')" :text="__('Utilisez la recherche pour trouver quelqu\'un par son nom ou son numéro.')" :href="route('search.index')" action="Rechercher"/>
            @endforelse
        </div>
    </div>

    {{-- Comptes masqués du fil --}}
    <div x-show="tab==='muted'" x-cloak>
        <p class="text-sm text-muted mb-3">{{ __('Leurs publications n\'apparaissent plus dans votre fil. Ils ne sont pas prévenus.') }}</p>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            @forelse($muted as $m)
            @if($m->muted)
            <div class="card card-body flex items-center gap-3">
                <img src="{{ $m->muted->avatar_url }}" class="avatar avatar-md">
                <a href="{{ $m->muted->profile_url }}" class="flex-1 font-semibold hover:underline truncate">{{ $m->muted->full_name }}</a>
                <button onclick="act('/users/{{ $m->muted->id }}/unmute').then(()=>this.closest('.card').remove())" class="btn-ghost text-xs py-1.5">{{ __('Réafficher') }}</button>
            </div>
            @endif
            @empty
            <div class="col-span-2 text-center py-10 text-muted">{{ __('Aucun compte masqué.') }}</div>
            @endforelse
        </div>
    </div>

    {{-- Comptes bloqués --}}
    <div x-show="tab==='blocked'" x-cloak>
        <p class="text-sm text-muted mb-3">{{ __('Une personne bloquée ne peut plus voir votre profil, vous écrire ni vous ajouter.') }}</p>
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            @forelse($blocked as $b)
            @if($b->blocked)
            <div class="card card-body flex items-center gap-3">
                <img src="{{ $b->blocked->avatar_url }}" class="avatar avatar-md">
                <span class="flex-1 font-semibold truncate">{{ $b->blocked->full_name }}</span>
                <button onclick="act('/users/{{ $b->blocked->id }}/unblock').then(()=>this.closest('.card').remove())" class="btn-ghost text-xs py-1.5">{{ __('Débloquer') }}</button>
            </div>
            @endif
            @empty
            <div class="col-span-2 text-center py-10 text-muted">{{ __('Aucun compte bloqué.') }}</div>
            @endforelse
        </div>
    </div>
</div>
@endsection
