@extends('layouts.app')
@php
    $titre = $share->title($post); $texte = $share->description($post); $image = $share->imageUrl($post); $lien = route('posts.show', $post);
@endphp
@section('title', $titre.' – '.config('app.name'))
@section('description', $texte)
@push('head')
    @include('share._meta', ['type' => 'article'])
@endpush
@section('content')
<div class="max-w-2xl mx-auto px-3 sm:px-4 py-4 space-y-4" data-visiteur-post>
    @include('components.post-card', ['post' => $post])
    <div class="card p-4 text-center">
        <p class="font-semibold">Rejoignez {{ config('app.name') }}</p>
        <p class="text-sm text-muted mb-3">Créez un compte gratuit pour aimer, commenter, partager et publier.</p>
        <a href="{{ route('auth.register') }}" class="btn btn-primary">Créer un compte gratuit</a>
        <a href="{{ route('auth.login') }}" class="btn btn-ghost">Se connecter</a>
    </div>
</div>
@endsection
