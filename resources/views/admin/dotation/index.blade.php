@extends('layouts.app')
@section('title','Dotation de bienvenue')
@section('content')
<div class="max-w-xl mx-auto px-4 py-6">
    <a href="{{ route('admin.dashboard') }}" class="text-sm text-primary">{{ __('← Administration') }}</a>
    <h1 class="text-2xl font-bold mt-2 mb-2">🎁 {{ __('Dotation de bienvenue') }}</h1>
    <p class="text-sm text-muted mb-4">{{ __('Somme offerte automatiquement à chaque nouvel inscrit. Mettez 0 pour ne plus rien donner ; les sommes déjà offertes restent aux membres.') }}</p>
    @if($errors->any())<div class="mb-4 p-3 rounded-xl bg-red-50 text-red-800 text-sm">{{ $errors->first() }}</div>@endif

    <form method="POST" action="{{ route('admin.dotation.update') }}" class="card card-body mb-4 flex flex-wrap items-end gap-3">
        @csrf @method('PUT')
        <div class="flex-1 min-w-[10rem]">
            <label class="input-label" for="amount">{{ __('Montant par nouvel inscrit (XOF)') }}</label>
            <input type="number" id="amount" name="amount" value="{{ old('amount', $montant) }}" min="0" max="100000" step="1" required class="input w-full">
        </div>
        <button class="btn btn-primary">{{ __('Enregistrer') }}</button>
    </form>

    <div class="grid grid-cols-3 gap-2 mb-4">
        <div class="card card-body text-center px-2"><p class="text-xl font-bold">{{ number_format($membres,0,',',' ') }}</p><p class="text-xs text-muted">{{ __('membres dotés') }}</p></div>
        <div class="card card-body text-center px-2"><p class="text-xl font-bold">{{ number_format($distribue,0,',',' ') }}</p><p class="text-xs text-muted">{{ __('XOF offerts') }}</p></div>
        <div class="card card-body text-center px-2"><p class="text-xl font-bold">{{ number_format($detenu,0,',',' ') }}</p><p class="text-xs text-muted">{{ __('XOF pas encore dépensés') }}</p></div>
    </div>

    <div class="card card-body text-sm">
        <p class="font-bold mb-2">{{ __('Ce que la dotation permet') }}</p>
        <ul class="list-disc pl-5 space-y-1 text-muted">
            <li>{{ __('Oui : cadeaux (lives, pourboires, étoiles), stickers, boost et publicité.') }}</li>
            <li>{{ __('Non : retrait, envoi d\'argent, Marketplace, billets d\'événements, abonnements de pages.') }}</li>
            <li>{{ __('Offerte en cadeau, elle reste de la dotation chez celui qui la reçoit.') }}</li>
            <li>{{ __('Elle devient de l\'argent ordinaire pour un membre qui atteint les seuils créateur (abonnés et visionnage), réglés dans Finances.') }}</li>
        </ul>
    </div>
</div>
@endsection
