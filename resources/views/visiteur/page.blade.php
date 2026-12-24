@extends('layouts.app')
@section('title', $page->name.' – '.config('app.name'))
@section('description', \Illuminate\Support\Str::limit($page->description ?: $page->name.' — '.$page->category.' sur '.config('app.name'), 160))
@push('head')
    <link rel="canonical" href="{{ route('pages.show', $page) }}">
    <meta property="og:type" content="website">
    <meta property="og:title" content="{{ $page->name }} – {{ config('app.name') }}">
    <meta property="og:image" content="{{ $page->cover_photo ? $page->cover_url : $page->avatar_url }}">
@endpush
@section('content')
@php $ask = fn ($action) => '$store.login.ask(\''.addslashes($action).'\')'; @endphp
<div class="max-w-4xl mx-auto" x-data="{ tab: 'posts' }">
    <div class="relative">
        <img src="{{ $page->cover_url }}" alt="" class="w-full h-52 object-cover rounded-b-xl bg-gray-100">
        <div class="absolute -bottom-10 left-6">
            <img src="{{ $page->avatar_url }}" alt="{{ $page->name }}" class="w-20 h-20 rounded-xl border-4 border-white shadow-lg object-cover bg-white">
        </div>
    </div>
    <div class="card rounded-t-none border-t-0 pt-14 pb-4 px-6">
        <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold flex items-center gap-2">{{ $page->name }}@if($page->is_verified)<span class="text-accent" title="{{ __('Page vérifiée') }}">✓</span>@endif</h1>
                <p class="text-sm text-muted">
                    {{ $page->category }} · {{ number_format($page->followers_count) }} abonnés
                    @if($page->reviews_count > 0) · ★ {{ number_format($page->rating, 1) }} ({{ $page->reviews_count }})@endif
                </p>
            </div>
            <div class="flex flex-wrap gap-2 items-center">
                <button type="button" class="btn btn-primary" @click="{{ $ask('suivre '.$page->name) }}">{{ __('+ Suivre') }}</button>
                @if($page->hasPaidSubscription())
                <button type="button" class="btn btn-accent" @click="{{ $ask('vous abonner à '.$page->name) }}"><x-icon name="star" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> S'abonner · {{ number_format((float) $page->subscription_price, 0, ',', ' ') }} XOF/mois</button>
                @endif
                @if($page->action_button && $page->action_button_url)<a href="{{ $page->action_button_url }}" target="_blank" rel="noopener noreferrer nofollow" class="btn btn-ghost">{{ ['call'=>'Appeler','message'=>'Message','book'=>'Réserver','shop'=>'Boutique','learn'=>'En savoir plus','contact'=>'Contact'][$page->action_button] ?? 'Ouvrir' }}</a>@endif
            </div>
        </div>
        @if($page->description)<p class="text-sm text-muted mt-2">{{ $page->description }}</p>@endif
        <div class="tab-nav mt-4">
            <button type="button" class="tab-item" :class="tab==='posts' && 'active'" @click="tab='posts'">{{ __('Publications') }}</button>
            <button type="button" class="tab-item" :class="tab==='about' && 'active'" @click="tab='about'">{{ __('À propos') }}</button>
            <button type="button" class="tab-item" :class="tab==='reviews' && 'active'" @click="tab='reviews'">Avis @if($page->reviews_count)({{ $page->reviews_count }})@endif</button>
        </div>
    </div>

    <div x-show="tab==='posts'" class="mt-4 max-w-xl mx-auto space-y-4 px-2">
        @forelse($posts as $post)
            @include('components.post-card', ['post' => $post])
        @empty
            <div class="card text-center py-10 text-muted">{{ __('Aucune publication publique.') }}</div>
        @endforelse
        @if($posts->hasMorePages())
            <div class="text-center"><a class="btn btn-ghost" href="{{ $posts->nextPageUrl() }}">{{ __('Voir plus') }}</a></div>
        @endif
        <div class="text-center py-4"><a href="{{ route('auth.register', ['next' => request()->getRequestUri()]) }}" class="btn btn-primary">{{ __('Rejoignez-nous pour suivre cette page') }}</a></div>
    </div>

    <div x-show="tab==='about'" x-cloak class="card mt-4 mx-2 p-5 space-y-2 text-sm">
        @if($page->description)<p>{{ $page->description }}</p>@endif
        @if($page->address)<p><x-icon name="map-pin" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ $page->address }}</p>@endif
        @if($page->website)<p><x-icon name="globe" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> <a class="text-primary hover:underline" rel="nofollow noopener noreferrer" target="_blank" href="{{ $page->website }}">{{ $page->website }}</a></p>@endif
        @if($page->phone)<p><x-icon name="phone" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ $page->phone }}</p>@endif
        @if(! $page->description && ! $page->address && ! $page->website && ! $page->phone)<p class="text-muted">{{ __('Pas encore d\'informations.') }}</p>@endif
    </div>

    <div x-show="tab==='reviews'" x-cloak class="mt-4 mx-2 space-y-3">
        @forelse($reviews as $review)
        <div class="card p-4">
            <div class="flex items-center gap-2 mb-1">
                <img src="{{ $review->user->avatar_url }}" alt="" class="w-8 h-8 rounded-full object-cover">
                <b class="text-sm">{{ $review->user->full_name }}</b>
                <span class="text-amber-500 text-sm">{{ str_repeat('★', (int) $review->rating) }}</span>
            </div>
            @if($review->comment ?? $review->content ?? null)<p class="text-sm">{{ $review->comment ?? $review->content }}</p>@endif
        </div>
        @empty
        <div class="card text-center py-8 text-muted">{{ __('Pas encore d\'avis.') }}</div>
        @endforelse
    </div>
</div>
@endsection
