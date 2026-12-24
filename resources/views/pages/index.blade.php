@extends('layouts.app')
@section('title','Pages')
@section('content')
@php $defaultTab = $pages->isNotEmpty() ? 'followed' : ($mine->isNotEmpty() ? 'mine' : 'discover'); @endphp
<div class="max-w-4xl mx-auto px-4 py-6" x-data="{tab: ['followed','mine','discover'].includes(location.hash.slice(1)) ? location.hash.slice(1) : '{{ $defaultTab }}'}" x-on:hashchange.window="if(['followed','mine','discover'].includes(location.hash.slice(1))) tab = location.hash.slice(1)">
    <div class="flex items-center justify-between mb-4">
        <h1 class="text-2xl font-bold">{{ __('Pages') }}</h1>
        <a href="{{ route('pages.create') }}" class="btn-primary">{{ __('+ Créer une page') }}</a>
    </div>
    <div class="tab-nav mb-4">
        <a href="#followed" class="tab-item" :class="tab==='followed' && 'active'">Suivies ({{ $pages->count() }})</a>
        <a href="#mine" class="tab-item" :class="tab==='mine' && 'active'">Mes pages ({{ $mine->count() }})</a>
        <a href="#discover" class="tab-item" :class="tab==='discover' && 'active'">{{ __('Découvrir') }}</a>
    </div>
    @foreach(['followed' => [$pages, 'Vous ne suivez aucune page.'], 'mine' => [$mine, 'Vous ne gérez aucune page.'], 'discover' => [$discover, 'Aucune page à découvrir pour le moment.']] as $key => [$list, $empty])
    <div x-show="tab==='{{ $key }}'" x-cloak class="grid grid-cols-2 md:grid-cols-3 gap-4">
        @forelse($list as $page)
        <a href="{{ route('pages.show', $page) }}" class="card text-center hover:shadow-card-hover transition block p-4">
            <img src="{{ $page->avatar_url }}" alt="" class="w-16 h-16 rounded-full mx-auto mb-2 border-2 border-primary object-cover">
            <p class="font-semibold text-sm">{{ $page->name }}@if($page->is_verified) <span class="text-accent">✓</span>@endif</p>
            <p class="text-xs text-muted">{{ $page->category }}</p>
            <p class="text-xs text-muted">{{ number_format($page->followers_count) }} abonnés</p>
            @if($key === 'mine' && ! $page->is_published)<p class="text-xs text-amber-600">{{ __('Non publiée') }}</p>@endif
        </a>
        @empty
        <x-empty span="col-span-full" icon="📄" :title="$empty" :text="__('Une page permet de présenter une marque, un commerce ou une communauté.')" :href="route('pages.create')" action="Créer une page"/>
        @endforelse
    </div>
    @endforeach
</div>
@endsection
