{{-- Aperçu public d'une annonce : lisible sans compte, et lu par les réseaux sociaux. --}}
@php
    $titre = $share->title($listing);
    $texte = $share->description($listing);
    $image = $share->imageUrl($listing);
    $lien  = $share->url($listing);
    $photo = $listing->images->first()?->thumbnail_url;
@endphp
@extends('layouts.public')
@section('title', $titre.' – '.config('app.name'))
@section('description', $texte)
@push('head')
    @include('share._meta', ['type' => 'product'])
    <meta property="product:price:amount"   content="{{ (float) $listing->price }}">
    <meta property="product:price:currency" content="{{ $listing->currency ?: 'XOF' }}">
@endpush

@section('content')
<div class="max-w-3xl mx-auto px-4 pb-10">
    <article class="card card-flush overflow-hidden">
        <div class="bg-hover" style="aspect-ratio:4/3">
            <img src="{{ $photo ?: '/images/placeholder.svg' }}" alt="{{ $listing->title }}"
                 class="w-full h-full {{ $photo ? 'object-cover' : 'object-contain' }}">
        </div>

        <div class="p-5 space-y-3">
            <div class="flex flex-wrap items-baseline justify-between gap-2">
                <h1 class="text-2xl font-bold">{{ $listing->title }}</h1>
                <div class="text-2xl font-black text-primary whitespace-nowrap">{{ $share->price($listing) }}</div>
            </div>

            <div class="flex flex-wrap gap-2 text-xs">
                @if($listing->price_negotiable)<span class="badge badge-success">{{ __('Prix négociable') }}</span>@endif
                @if($etat = $share->condition($listing))<span class="badge badge-muted">{{ ucfirst($etat) }}</span>@endif
                @if($listing->location_name)<span class="badge badge-muted"><x-icon name="map-pin" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ $listing->location_name }}</span>@endif
                @if($listing->status === 'sold')<span class="badge badge-danger">{{ __('Vendu') }}</span>@endif
                @if($listing->status === 'reserved')<span class="badge badge-warning">{{ __('Réservé') }}</span>@endif
            </div>

            @if($listing->description)
                <p class="text-sm whitespace-pre-line">{{ \Illuminate\Support\Str::limit($listing->description, 600) }}</p>
            @endif

            <div class="flex items-center gap-2 pt-2" style="border-top:1px solid var(--c-border)">
                <img src="{{ $listing->seller->avatar_url }}" alt="" class="avatar avatar-sm">
                <span class="text-sm text-muted">Proposé par {{ $listing->seller->full_name }}</span>
            </div>

            <a href="{{ route('marketplace.show', $listing) }}" class="btn btn-primary w-full">
                {{ __('Voir l\'annonce sur') }} {{ config('app.name') }}
            </a>
            <p class="text-xs text-muted text-center">{{ __('Connectez-vous pour contacter le vendeur ou faire une offre.') }}</p>
        </div>
    </article>

    <div class="card card-body mt-4">
        <p class="text-sm font-semibold mb-2">{{ __('Partager cette annonce') }}</p>
        <x-share-menu :subject="$listing" variant="row" />
    </div>
</div>

{{-- Une personne qui clique sur le lien arrive directement sur la vraie page ; les robots des réseaux (qui n'exécutent pas ce script) gardent l'aperçu --}}
@if(in_array($listing->status, ['active','reserved'], true))
<script>if (!/bot|crawl|spider|facebookexternalhit|whatsapp|telegram|preview|slurp/i.test(navigator.userAgent)) location.replace(@json(route('marketplace.show', $listing)));</script>
@endif
@endsection
