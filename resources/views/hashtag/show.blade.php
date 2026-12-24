@extends('layouts.app')
@section('title', '#'.$hashtag->name)
@section('description', 'Les publications avec #'.$hashtag->name.' sur '.config('app.name').'.')
@push('head')
    <link rel="canonical" href="{{ route('hashtags.show', $hashtag->name) }}">
@endpush
@section('content')
<div class="max-w-2xl mx-auto px-4 py-6">
    <div class="card mb-6 text-center py-8">
        <h1 class="text-4xl font-bold text-primary mb-2">#{{ $hashtag->name }}</h1>
        <p class="text-muted">{{ number_format($hashtag->posts_count) }} publications</p>
        @auth
        <div class="mt-4" x-data="{ on: {{ $following ? 'true' : 'false' }}, busy: false }">
            <button type="button" class="btn" :class="on ? 'btn-ghost' : 'btn-primary'" :disabled="busy" data-hashtag-follow
                    @click="busy = true; fetch('{{ route('hashtags.follow', $hashtag->name) }}', {method:'POST', headers:{'X-CSRF-TOKEN':window.csrfToken,'Accept':'application/json'}}).then(async r => { const d = await r.json(); if (r.ok) { on = d.following; window.toast(on ? 'Vous serez prévenu des nouvelles publications #{{ $hashtag->name }}' : 'Hashtag retiré de vos suivis', 'success'); } else window.toast(d.message || trad('Action impossible'), 'error') }).finally(() => busy = false)"
                    x-text="on ? 'Suivi — ne plus suivre' : trad('Suivre ce hashtag')"></button>
        </div>
        @else
        <a href="{{ route('auth.login', ['next' => request()->getRequestUri()]) }}" class="btn btn-primary mt-4"><x-icon name="bell" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Suivre ce hashtag') }}</a>
        @endauth
    </div>
    <div class="space-y-4">
        @forelse($posts as $post)
            @include('components.post-card', ['post' => $post])
        @empty
        <x-empty icon="#️⃣" :title="'Aucune publication avec #'.$hashtag->name" text="Soyez le premier à utiliser ce hashtag."/>
        @endforelse
    </div>
    <div class="mt-4">{{ $posts->links() }}</div>
</div>
@endsection
