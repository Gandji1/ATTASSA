@extends('layouts.app')
@section('title','Centre de facturation')
@section('content')
<div class="max-w-4xl mx-auto px-4 py-6">
    <div class="flex items-center justify-between mb-6">
        <h1 class="text-2xl font-bold"><x-icon name="receipt" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Centre de facturation') }}</h1>
        <a href="{{ route('ads.dashboard') }}" class="btn-ghost text-sm">{{ __('← Campagnes') }}</a>
    </div>
    <div class="grid grid-cols-1 md:grid-cols-4 gap-4 mb-6">
        <div class="card card-body text-center"><p class="text-2xl font-bold text-primary">{{ number_format($wallet->partArgent(),0,',',' ') }}</p><p class="text-xs font-bold text-amber-700">🎁 {{ __('Dotation') }} : {{ number_format($wallet->partDotation(),0,',',' ') }}</p><p class="text-xs text-muted">{{ __('XOF disponibles (portefeuille)') }}</p></div>
        <div class="card card-body text-center"><p class="text-2xl font-bold">{{ number_format($enCours,0,',',' ') }}</p><p class="text-xs text-muted">{{ __('XOF réservés en cours') }}</p></div>
        <div class="card card-body text-center"><p class="text-2xl font-bold text-green-600">{{ number_format($account->total_spent,0,',',' ') }}</p><p class="text-xs text-muted">{{ __('XOF dépensés au total') }}</p></div>
        <div class="card card-body text-center"><p class="text-2xl font-bold">{{ $account->spending_limit ? number_format($account->spending_limit,0,',',' ').' XOF' : 'Illimitée' }}</p><p class="text-xs text-muted">{{ __('Limite de dépenses') }}</p></div>
    </div>
    <p class="text-sm text-muted mb-4">{{ __('Le budget d\'une campagne est retenu sur votre portefeuille à sa création, consommé aux affichages (CPM) ou aux clics (CPC), et le reliquat vous est remboursé à la fin ou en cas de refus.') }} <a class="underline" href="{{ route('wallet.index') }}">{{ __('Recharger mon portefeuille') }}</a></p>

    <div class="card card-body mb-4 overflow-x-auto">
        <h3 class="font-bold mb-4">{{ __('Campagnes') }}</h3>
        <table class="w-full text-sm"><thead><tr class="text-muted border-b" style="border-color:var(--c-border)"><th class="text-left p-2">{{ __('Campagne') }}</th><th class="text-right p-2">{{ __('Budget') }}</th><th class="text-right p-2">{{ __('Dépensé') }}</th><th class="text-right p-2">{{ __('Statut') }}</th></tr></thead><tbody>
        @forelse($campaigns as $c)
            <tr class="border-b" style="border-color:var(--c-border)"><td class="p-2">{{ $c->name }}</td><td class="p-2 text-right">{{ number_format($c->budget_held,0,',',' ') }}</td><td class="p-2 text-right">{{ number_format($c->total_spent,2,',',' ') }}</td><td class="p-2 text-right">{{ $c->status }}</td></tr>
        @empty
            <tr><td colspan="4" class="p-4 text-center text-muted">{{ __('Aucune campagne.') }}</td></tr>
        @endforelse
        @foreach($boosts as $b)
            <tr class="border-b" style="border-color:var(--c-border)"><td class="p-2">Boost publication #{{ $b->post_id }}</td><td class="p-2 text-right">{{ number_format($b->budget_held,0,',',' ') }}</td><td class="p-2 text-right">{{ number_format($b->spent,2,',',' ') }}</td><td class="p-2 text-right">{{ $b->status }}</td></tr>
        @endforeach
        </tbody></table>
    </div>

    <div class="card card-body">
        <h3 class="font-bold mb-4">{{ __('Mouvements publicitaires') }}</h3>
        @forelse($ledger as $t)
        <div class="flex items-center justify-between py-2 border-b last:border-0" style="border-color:var(--c-border)">
            <div><p class="font-semibold text-sm">{{ $t->description }}</p><p class="text-xs text-muted">{{ $t->created_at->format('d/m/Y H:i') }} · {{ $t->reference }}</p></div>
            <span class="font-bold {{ $t->type==='credit'?'text-green-600':'text-red-600' }}">{{ $t->type==='credit'?'+':'-' }}{{ number_format($t->amount,0,',',' ') }} XOF</span>
        </div>
        @empty
        <p class="text-muted text-sm text-center py-6">{{ __('Aucun mouvement.') }}</p>
        @endforelse
    </div>
</div>
@endsection
