@extends('layouts.app')
@section('title','Pages')
@section('content')
<div class="max-w-4xl mx-auto px-4 py-6">
    <div class="flex items-center justify-between mb-6">
        <h1 class="text-2xl font-bold">Pages</h1>
        <a href="{{ route('pages.create') }}" class="btn-primary">+ Créer une page</a>
    </div>
    <h2 class="text-lg font-semibold mb-3">Pages que vous suivez</h2>
    <div class="grid grid-cols-2 md:grid-cols-3 gap-4">
        @forelse($pages as $page)
        <a href="{{ route('pages.show', $page) }}" class="card text-center hover:shadow-card-hover transition block p-4">
            <img src="{{ $page->avatar_url }}" class="w-16 h-16 rounded-full mx-auto mb-2 border-2 border-primary object-cover">
            <p class="font-semibold text-sm">{{ $page->name }}</p>
            <p class="text-xs text-muted">{{ $page->category }}</p>
            <p class="text-xs text-muted">{{ number_format($page->followers_count) }} abonnés</p>
        </a>
        @empty
        <div class="col-span-3 text-center py-10 text-muted">Vous ne suivez aucune page. <a href="/search?type=pages" class="text-accent">Découvrir des pages</a></div>
        @endforelse
    </div>
</div>
@endsection
