{{-- Vue réécrite (l'original était corrompu) --}}
@extends('layouts.app')
@section('title','Mes annonces')
@section('content')
<div class="max-w-5xl mx-auto px-4 py-6">
    <div class="flex items-center justify-between mb-5">
        <h1 class="text-2xl font-bold">Mes annonces</h1>
        <a href="{{ route('marketplace.create') }}" class="btn btn-primary">+ Nouvelle annonce</a>
    </div>
    <div class="card card-flush divide-y" style="--tw-divide-opacity:1">
        @forelse($listings as $l)
        <a href="{{ route('marketplace.show', $l) }}" class="flex items-center gap-3 p-3 hover:bg-hover">
            <img src="{{ $l->first_image_url ?? '/images/placeholder.svg' }}" class="w-16 h-16 rounded object-cover">
            <div class="flex-1 min-w-0"><div class="font-semibold truncate-1">{{ $l->title }}</div>
                <div class="text-sm text-muted">{{ number_format($l->price,0,',',' ') }} XOF · {{ $l->views_count }} vues · {{ $l->offers_count }} offre(s)</div></div>
            <span class="badge {{ $l->status==='active' ? 'badge-success' : 'badge-muted' }}">{{ ['active'=>'En ligne','sold'=>'Vendu','pending'=>'En attente'][$l->status] ?? $l->status }}</span>
        </a>
        @empty
        <div class="p-10 text-center text-muted">Vous n'avez encore rien mis en vente.</div>
        @endforelse
    </div>
    <div class="mt-4">{{ $listings->links() }}</div>

    <h2 class="text-lg font-bold mt-8 mb-3">Offres reçues</h2>
    <div class="card card-flush divide-y">
        @forelse($offers as $o)
        <div class="flex items-center gap-3 p-3">
            <img src="{{ $o->buyer->avatar_url ?? '/images/default-avatar.svg' }}" class="avatar avatar-sm">
            <div class="flex-1 min-w-0 text-sm"><b>{{ $o->buyer->full_name }}</b> propose <b>{{ number_format($o->amount,0,',',' ') }} XOF</b> pour « {{ $o->listing->title }} »
                @if($o->message)<div class="text-muted truncate-1">{{ $o->message }}</div>@endif</div>
            <span class="text-xs text-muted whitespace-nowrap">{{ $o->created_at->diffForHumans() }}</span>
        </div>
        @empty
        <div class="p-6 text-center text-muted text-sm">Aucune offre pour l'instant.</div>
        @endforelse
    </div>
</div>
@endsection
