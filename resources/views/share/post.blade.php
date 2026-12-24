{{-- Aperçu public d'une publication : lisible sans compte, et lu par les réseaux sociaux. --}}
@php
    $titre  = $share->title($post);
    $texte  = $share->description($post);
    $image  = $share->imageUrl($post);
    $lien   = $share->url($post);
    $visuel = $post->media->firstWhere('type', 'image');
@endphp
@extends('layouts.public')
@section('title', $titre.' – '.config('app.name'))
@section('description', $texte)
@push('head')
    @include('share._meta', ['type' => 'article'])
    <meta property="article:published_time" content="{{ optional($post->published_at ?? $post->created_at)->toIso8601String() }}">
@endpush

@section('content')
<div class="max-w-2xl mx-auto px-4 pb-10">
    <article class="card card-flush overflow-hidden">
        <div class="flex items-center gap-3 p-4">
            <img src="{{ $post->user->avatar_url }}" alt="" class="avatar avatar-md">
            <div>
                <div class="font-semibold">{{ $post->user->full_name }}</div>
                <div class="text-xs text-muted">{{ optional($post->published_at ?? $post->created_at)->diffForHumans() }}</div>
            </div>
        </div>

        @if($post->content)
            <p class="px-4 pb-3 whitespace-pre-line">{{ \Illuminate\Support\Str::limit($post->content, 1200) }}</p>
        @endif

        @if($visuel)
            <img src="{{ $visuel->url }}" alt="" class="w-full">
        @endif

        <div class="p-4">
            <a href="{{ route('posts.show', $post) }}" class="btn btn-primary w-full">
                {{ __('Voir sur') }} {{ config('app.name') }}
            </a>
            <p class="text-xs text-muted text-center mt-2">{{ __('Connectez-vous pour réagir et commenter.') }}</p>
        </div>
    </article>

    <div class="card card-body mt-4">
        <p class="text-sm font-semibold mb-2">{{ __('Partager cette publication') }}</p>
        <x-share-menu :subject="$post" variant="row" />
    </div>
</div>

{{-- Une personne qui clique sur le lien arrive directement sur la vraie page ; les robots des réseaux (qui n'exécutent pas ce script) gardent l'aperçu --}}
<script>if (!/bot|crawl|spider|facebookexternalhit|whatsapp|telegram|preview|slurp/i.test(navigator.userAgent)) location.replace(@json(route('posts.show', $post)));</script>
@endsection
