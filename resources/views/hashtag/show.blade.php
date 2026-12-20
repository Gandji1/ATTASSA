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
