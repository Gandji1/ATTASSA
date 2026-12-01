@extends('layouts.app')
@section('title','Centre de facturation')
@section('content')
<div class="max-w-4xl mx-auto px-4 py-6">
    <h1 class="text-2xl font-bold mb-6">🧾 Centre de facturation</h1>
    <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-6">
        <div class="card text-center"><p class="text-3xl font-bold text-primary">{{ number_format($account->total_spent,0,',',' ') }}</p><p class="text-xs text-muted">XOF dépensés au total</p></div>
        <div class="card text-center"><p class="text-3xl font-bold">{{ $campaigns_count }}</p><p class="text-xs text-muted">Campagnes</p></div>
        <div class="card text-center"><p class="text-3xl font-bold text-green-600">{{ $account->spending_limit ? number_format($account->spending_limit,0,',',' ').' XOF' : 'Illimité' }}</p><p class="text-xs text-muted">Limite de dépenses</p></div>
    </div>

    <div class="card mb-4">
        <h3 class="font-bold mb-4">Méthodes de paiement</h3>
        @foreach($paymentMethods as $pm)
        <div class="flex items-center gap-3 p-3 bg-surface rounded-lg mb-2">
            <span class="text-2xl">{{ $pm->type === 'card' ? '💳' : ($pm->type === 'mobile_money' ? '📱' : '🔗') }}</span>
            <div class="flex-1">
                <p class="font-semibold text-sm">{{ $pm->brand ?? $pm->provider }} {{ $pm->last_four ? '••••'.$pm->last_four : $pm->phone }}</p>
                @if($pm->is_default)<span class="badge text-xs">Par défaut</span>@endif
            </div>
            @if(!$pm->is_default)
            <button onclick="fetch('/payment-methods/{{ $pm->id }}/default',{method:'POST',headers:{'X-CSRF-TOKEN':'{{ csrf_token() }}'}}).then(()=>location.reload())" class="btn-ghost text-xs py-1">Définir par défaut</button>
            @endif
        </div>
        @endforeach
        <button onclick="alert('Ajout de méthode de paiement - en développement')" class="btn-ghost text-sm mt-2">+ Ajouter une méthode</button>
    </div>

    <div class="card">
        <h3 class="font-bold mb-4">Historique de facturation</h3>
        <div class="space-y-2">
            @forelse($invoices as $invoice)
            <div class="flex items-center justify-between py-2 border-b last:border-0" style="border-color:var(--c-border)">
                <div><p class="font-semibold text-sm">{{ $invoice->campaign->name }}</p><p class="text-xs text-muted">{{ $invoice->created_at->format('d M Y') }}</p></div>
                <span class="font-bold">{{ number_format($invoice->amount,0,',',' ') }} XOF</span>
            </div>
            @empty
            <p class="text-muted text-sm text-center py-6">Aucune facture.</p>
            @endforelse
        </div>
    </div>
</div>
@endsection
