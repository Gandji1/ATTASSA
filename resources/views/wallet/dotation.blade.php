@extends('layouts.app')
@section('title', __('Ma dotation'))
@section('content')
@php($nb = fn ($v) => number_format((float) $v, 0, ',', ' '))
<div class="max-w-2xl mx-auto px-4 py-6" data-page-dotation>
    <h1 class="text-2xl font-bold mb-4">🎁 {{ __('Ma dotation') }}</h1>
    <div class="rounded-3xl p-6 mb-4 shadow-lg bg-amber-100 text-amber-900">
        <p class="text-4xl font-bold" data-montant-dotation>{{ $nb($suiviDotation['montant']) }} <span class="text-xl">XOF</span></p>
        <div class="text-sm mt-2">@include('wallet._etat-dotation')</div>
    </div>
    <div class="card card-body text-sm mb-4">
        <p>{{ __('Quand vous offrez un cadeau avec votre dotation, la personne le reçoit comme dotation. Elle reste à part de votre argent.') }}</p>
        <a href="{{ route('wallet.index') }}" class="text-primary underline mt-2 inline-block">{{ __('Voir mon argent (Attasa Pay)') }}</a>
    </div>
    <div class="card card-body">
        <h2 class="font-bold mb-3">{{ __('Mouvements de ma dotation') }}</h2>
        @forelse($mouvements as $tx)
        <div class="flex items-center justify-between gap-3 py-2.5 border-b last:border-0" style="border-color:var(--c-border)">
            <div class="min-w-0"><p class="text-sm font-medium">{{ $tx->description }}</p><p class="text-xs text-muted">{{ $tx->created_at->format('d M Y · H:i') }}</p>@include('wallet._mouvement-dotation')</div>
            <p class="font-bold whitespace-nowrap {{ $tx->type === 'credit' ? 'text-green-600' : 'text-red-600' }}">{{ $tx->type === 'credit' ? '+' : '-' }}{{ $nb($tx->dotation_amount) }} XOF</p>
        </div>
        @empty
        <p class="text-muted text-center py-6">{{ __('Aucun mouvement de dotation.') }}</p>
        @endforelse
        <div class="mt-3">{{ $mouvements->links() }}</div>
    </div>
</div>
@endsection
