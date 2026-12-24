@extends('layouts.app')
@php
    $titre = $sens === 'abonnes' ? __('Abonnés') : __('Abonnements');
    $ident = $profile->username ?? $profile->id;
@endphp
@section('title', $profile->full_name.' - '.$titre)
@section('content')
<div class="max-w-4xl mx-auto px-4 py-6">
    @include('profile._mini')

    <div class="tab-nav mt-4 mb-4">
        <a href="{{ route('profile.followers', $ident) }}" class="tab-item {{ $sens === 'abonnes' ? 'active' : '' }}">Abonnés ({{ $profile->followers_count }})</a>
        <a href="{{ route('profile.following', $ident) }}" class="tab-item {{ $sens === 'abonnements' ? 'active' : '' }}">Abonnements ({{ $profile->following_count }})</a>
        <a href="{{ route('profile.friends', $ident) }}" class="tab-item">{{ __('Amis') }}</a>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3">
        @forelse($gens as $u)
        <div class="card p-3 flex items-center gap-3">
            <a href="{{ $u->profile_url }}" class="shrink-0"><img src="{{ $u->avatar_url }}" alt="" class="avatar w-12 h-12"></a>
            <div class="min-w-0 flex-1">
                <a href="{{ $u->profile_url }}" class="font-semibold text-sm truncate block hover:underline">{{ $u->full_name }}</a>
                <p class="text-xs text-muted">{{ $u->followers_count }} abonné{{ $u->followers_count > 1 ? 's' : '' }}</p>
            </div>
            @if(auth()->id() !== $u->id)
                <x-follow-button :user="$u" :following="$suivis->contains($u->id)" small />
            @endif
        </div>
        @empty
        <p class="text-muted col-span-full">{{ $sens === 'abonnes' ? 'Personne ne suit encore ce compte.' : "Ce compte n'est abonné à personne pour l'instant." }}</p>
        @endforelse
    </div>

    <div class="mt-5">{{ $gens->links() }}</div>
</div>
@endsection
