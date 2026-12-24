@extends('layouts.app')
@section('title', $q !== '' ? 'Recherche : '.$q : 'Rechercher')
@section('content')
<div class="max-w-2xl mx-auto px-3 sm:px-4 py-4 space-y-4">
    @include('visiteur._recherche')

    @if($q === '')
        <x-empty icon="🔎" :title="__('Que cherchez-vous ?')" :text="__('Tapez un mot-clé pour trouver des publications, des produits, des personnes ou des pages.')" />
    @else
        @if($people->isNotEmpty() || $pages->isNotEmpty())
        <section class="card card-body space-y-2">
            <h2 class="font-bold">{{ __('Personnes et pages') }}</h2>
            @foreach($people as $u)
                <a href="{{ url('/'.($u->username ?: $u->id)) }}" class="flex items-center gap-3 hover:bg-hover rounded-lg p-1.5">
                    <img src="{{ $u->avatar_url }}" alt="" class="avatar avatar-sm"><span class="font-medium text-sm">{{ $u->full_name }}</span>
                    @if($u->is_verified)<span class="verified-icon text-[10px]">✓</span>@endif
                </a>
            @endforeach
            @foreach($pages as $pg)
                <a href="{{ route('auth.login', ['next' => '/pages/'.$pg->slug]) }}" class="flex items-center gap-3 hover:bg-hover rounded-lg p-1.5">
                    <img src="{{ $pg->avatar_url }}" alt="" class="avatar avatar-sm" style="border-radius:.5rem"><span class="font-medium text-sm">{{ $pg->name }}</span><span class="badge badge-muted ml-auto">{{ __('Page') }}</span>
                </a>
            @endforeach
        </section>
        @endif

        @if($listings->isNotEmpty())
        <section>
            <h2 class="font-bold mb-2"><x-icon name="cart" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Annonces') }}</h2>
            <div class="grid grid-cols-2 sm:grid-cols-3 gap-3">
                @foreach($listings as $listing) @include('visiteur._annonce') @endforeach
            </div>
        </section>
        @endif

        <section class="space-y-4">
            <h2 class="font-bold">{{ __('Publications') }}</h2>
            @forelse($posts as $post)
                @include('components.post-card', ['post' => $post])
            @empty
                <x-empty icon="🔍" :title="__('Aucune publication trouvée')" :text="__('Essayez un autre mot-clé, ou créez un compte pour publier le premier sujet.')" href="{{ route('auth.register') }}" action="Créer un compte" />
            @endforelse
            @if($posts && $posts->hasMorePages())
                <div class="text-center"><a href="{{ route('auth.register', ['next' => '/search?type=posts&q='.urlencode($q)]) }}" class="btn btn-ghost">{{ __('Voir plus de résultats — créer un compte gratuit') }}</a></div>
            @endif
        </section>
    @endif
</div>
@endsection
