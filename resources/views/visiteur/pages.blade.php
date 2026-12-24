@extends('layouts.app')
@section('title', 'Pages – '.config('app.name'))
@section('description', 'Découvrez les pages de marques, commerces et communautés sur '.config('app.name').'.')
@push('head')
    <link rel="canonical" href="{{ route('pages.index') }}">
@endpush
@section('content')
<div class="max-w-4xl mx-auto px-4 py-6">
    <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
        <h1 class="text-2xl font-bold">{{ __('Pages') }}</h1>
        <a href="{{ route('auth.register', ['next' => '/pages/create']) }}" class="btn btn-primary">{{ __('+ Créer une page') }}</a>
    </div>
    <form method="GET" action="{{ route('pages.index') }}" class="mb-4 flex gap-2" role="search">
        <input type="search" name="q" value="{{ $q }}" maxlength="80" placeholder="{{ __('Rechercher une page…') }}" class="input flex-1" aria-label="{{ __('Rechercher une page') }}">
        <button class="btn btn-primary">{{ __('Chercher') }}</button>
    </form>
    <div class="grid grid-cols-2 md:grid-cols-3 gap-4">
        @forelse($pages as $page)
        <a href="{{ route('pages.show', $page) }}" class="card text-center hover:shadow-card-hover transition block p-4">
            <img src="{{ $page->avatar_url }}" alt="" loading="lazy" class="w-16 h-16 rounded-full mx-auto mb-2 border-2 border-primary object-cover">
            <p class="font-semibold text-sm">{{ $page->name }}@if($page->is_verified) <span class="text-accent">✓</span>@endif</p>
            <p class="text-xs text-muted">{{ $page->category }}</p>
            <p class="text-xs text-muted">{{ number_format($page->followers_count) }} abonnés</p>
        </a>
        @empty
        <x-empty span="col-span-full" icon="📄" :title="__('Aucune page trouvée')" :text="__('Essayez un autre mot, ou créez la première page sur ce sujet.')" />
        @endforelse
    </div>
    <div class="mt-4">{{ $pages->links() }}</div>
</div>
@endsection
