@extends('layouts.app')
@section('title','Finances')
@section('content')
<div class="max-w-6xl mx-auto px-4 py-6">
    <h1 class="text-2xl font-bold mb-6">💰 Finances & Transactions</h1>
    <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
        <div class="card text-center"><p class="text-2xl font-bold text-green-600">{{ number_format($stats['revenue_today'],0,',',' ') }}</p><p class="text-xs text-muted">XOF today</p></div>
        <div class="card text-center"><p class="text-2xl font-bold text-primary">{{ number_format($stats['revenue_month'],0,',',' ') }}</p><p class="text-xs text-muted">XOF ce mois</p></div>
        <div class="card text-center"><p class="text-2xl font-bold">{{ number_format($stats['revenue_total'],0,',',' ') }}</p><p class="text-xs text-muted">XOF total</p></div>
        <div class="card text-center"><p class="text-2xl font-bold">{{ number_format($stats['total_balance_held'],0,',',' ') }}</p><p class="text-xs text-muted">XOF en portefeuilles</p></div>
    </div>
    <div class="card overflow-x-auto">
        <h3 class="font-bold mb-4">Transactions récentes</h3>
        <table class="w-full text-sm">
            <thead><tr class="border-b text-muted" style="border-color:var(--c-border)">
                <th class="text-left p-3">Utilisateur</th><th class="text-left p-3">Type</th><th class="text-left p-3">Montant</th><th class="text-left p-3">Description</th><th class="text-left p-3">Date</th>
            </tr></thead>
            <tbody>
                @forelse($recent_transactions as $tx)
                <tr class="border-b hover:bg-surface" style="border-color:var(--c-border)">
                    <td class="p-3">{{ $tx->wallet->user->full_name ?? '—' }}</td>
                    <td class="p-3"><span class="px-2 py-0.5 text-xs rounded-full {{ $tx->type==='credit'?'bg-green-100 text-green-800':'bg-red-100 text-red-800' }}">{{ $tx->type }}</span></td>
                    <td class="p-3 font-bold {{ $tx->type==='credit'?'text-green-600':'text-red-600' }}">{{ $tx->type==='credit'?'+':'-' }}{{ number_format($tx->amount,0,',',' ') }} XOF</td>
                    <td class="p-3 text-muted">{{ $tx->description }}</td>
                    <td class="p-3 text-muted">{{ $tx->created_at->format('d/m/Y H:i') }}</td>
                </tr>
                @empty
                <tr><td colspan="5" class="p-6 text-center text-muted">Aucune transaction.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $recent_transactions->links() }}</div>
</div>
@endsection
