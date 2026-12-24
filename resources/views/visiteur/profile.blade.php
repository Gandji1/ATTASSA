@extends('layouts.app')
@section('title', $profile->full_name.' – '.config('app.name'))
@section('description', $ouvert && $profile->bio ? $profile->bio : 'Profil de '.$profile->full_name.' sur '.config('app.name'))
@push('head')
    <link rel="canonical" href="{{ url('/'.($profile->username ?: $profile->id)) }}">
    <meta property="og:type" content="profile">
    <meta property="og:title" content="{{ $profile->full_name }} – {{ config('app.name') }}">
    <meta property="og:image" content="{{ $profile->avatar_url }}">
@endpush
@section('content')
<div class="max-w-2xl mx-auto sm:px-4 pb-6">
    <div class="card card-flush overflow-hidden sm:mt-4">
        <img src="{{ $ouvert ? $profile->cover_url : asset('images/default-cover.svg') }}" alt="" class="w-full h-36 sm:h-52 object-cover">
        <div class="p-4 -mt-12 flex flex-wrap items-end gap-3">
            <img src="{{ $profile->avatar_url }}" alt="" class="avatar avatar-xl" style="border:4px solid var(--c-card);width:6rem;height:6rem">
            <div class="flex-1 min-w-0 pb-1">
                <h1 class="text-xl font-extrabold truncate">{{ $profile->full_name }} @if($profile->is_verified)<span class="verified-icon text-xs">✓</span>@endif</h1>
                @if($profile->username)<div class="text-sm text-muted">{{ '@'.$profile->username }}</div>@endif
            </div>
        </div>
        <div class="px-4 pb-4 space-y-3">
            @if($ouvert && $profile->bio)<p class="text-sm">{{ $profile->bio }}</p>@endif
            {{-- Le nombre d'abonnés se voit sans compte : c'est la carte de visite du créateur --}}
            <div class="text-sm flex flex-wrap items-center gap-x-3">
                <span><b>{{ $profile->followers_count }}</b> <span class="text-muted">abonné{{ $profile->followers_count > 1 ? 's' : '' }}</span></span>
                <span><b>{{ $profile->following_count }}</b> <span class="text-muted">abonnement{{ $profile->following_count > 1 ? 's' : '' }}</span></span>
                @if($ouvert)<span><b>{{ $amis }}</b> <span class="text-muted">ami{{ $amis > 1 ? 's' : '' }}</span></span>@endif
            </div>
            <div class="flex flex-wrap gap-2">
                <button type="button" class="btn btn-primary" @click="$store.login.ask('vous abonner à {{ addslashes($profile->first_name) }}')" x-data><x-icon name="plus" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('S\'abonner') }}</button>
                <button type="button" class="btn btn-ghost" @click="$store.login.ask('écrire à {{ addslashes($profile->first_name) }}')" x-data><x-icon name="message" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Message') }}</button>
            </div>
        </div>
    </div>

    <div class="px-3 sm:px-0 mt-4 space-y-4">
        @if(! $ouvert)
            <x-empty icon="🔒" :title="__('Ce profil n\'est pas public')" :text="__('Connectez-vous pour vous abonner à ce compte.')" href="{{ route('auth.login', ['next' => request()->getRequestUri()]) }}" action="Se connecter" />
        @elseif($posts->isEmpty())
            <x-empty icon="📰" :title="__('Aucune publication publique')" :text="__('Cette personne n\'a encore rien partagé avec tout le monde.')" />
        @else
            <h2 class="font-bold">{{ __('Publications') }}</h2>
            <div id="feed-list" class="space-y-4">
                @foreach($posts as $post) @include('components.post-card', ['post' => $post]) @endforeach
            </div>
            @include('visiteur._defilement', ['posts' => $posts, 'extra' => '&user='.$profile->id])
        @endif
    </div>
</div>
@endsection
