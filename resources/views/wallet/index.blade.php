@extends('layouts.app')
@section('title','Attasa Pay')
@section('content')
<div class="max-w-2xl mx-auto px-4 py-6" x-data="{tab:'overview'}">
    <h1 class="text-2xl font-bold mb-6">💳 Attasa Pay</h1>
    <div class="rounded-2xl p-6 text-white mb-6" style="background:linear-gradient(135deg,var(--c-primary),var(--c-accent))">
        <p class="text-sm opacity-80 mb-1">Solde disponible</p>
        <p class="text-4xl font-bold">{{ number_format($wallet->balance,0,',',' ') }} <span class="text-xl">XOF</span></p>
        <p class="text-sm opacity-70 mt-1">En attente : {{ number_format($wallet->pending_balance,0,',',' ') }} XOF</p>
    </div>
    <div class="grid grid-cols-3 gap-3 mb-6">
        <button @click="tab='topup'" :class="tab==='topup'?'ring-2 ring-primary':''" class="card text-center p-4 hover:shadow-card-hover cursor-pointer">
            <div class="text-2xl mb-1">➕</div><p class="text-sm font-semibold">Recharger</p>
        </button>
        <button @click="tab='send'" :class="tab==='send'?'ring-2 ring-primary':''" class="card text-center p-4 hover:shadow-card-hover cursor-pointer">
            <div class="text-2xl mb-1">↗️</div><p class="text-sm font-semibold">Envoyer</p>
        </button>
        <button @click="tab='history'" :class="tab==='history'||tab==='overview'?'ring-2 ring-primary':''" class="card text-center p-4 hover:shadow-card-hover cursor-pointer">
            <div class="text-2xl mb-1">📋</div><p class="text-sm font-semibold">Historique</p>
        </button>
    </div>
    <div x-show="tab==='send'" x-cloak class="card mb-6">
        <h3 class="font-bold mb-4">Envoyer de l'argent</h3>
        <form class="space-y-3" onsubmit="event.preventDefault();fetch('/wallet/send',{method:'POST',headers:{'Content-Type':'application/json','X-CSRF-TOKEN':'{{ csrf_token() }}'},body:JSON.stringify({receiver_identifier:this.querySelector('[name=receiver]').value,amount:parseFloat(this.querySelector('[name=amount]').value),pin:this.querySelector('[name=pin]').value})}).then(r=>r.json()).then(d=>d.success?alert('Envoi réussi ! Nouveau solde : '+d.balance+' XOF'):alert('Erreur'))">
            <input type="text" name="receiver" class="input-field" placeholder="Email ou téléphone du destinataire" required>
            <input type="number" name="amount" class="input-field" placeholder="Montant (XOF)" min="100" required>
            <input type="password" name="pin" maxlength="4" class="input-field tracking-widest text-center text-xl" placeholder="PIN" required>
            <button type="submit" class="btn-primary w-full py-3">Envoyer l'argent</button>
        </form>
    </div>
    <div class="card">
        <h3 class="font-bold mb-4">Historique des transactions</h3>
        <div class="space-y-2">
            @forelse($transactions as $tx)
            <div class="flex items-center justify-between py-2.5 border-b last:border-0" style="border-color:var(--c-border)">
                <div class="flex items-center gap-3">
                    <div class="w-9 h-9 rounded-full flex items-center justify-center text-white {{ $tx->type==='credit'?'bg-green-500':'bg-red-500' }}">{{ $tx->type==='credit'?'↓':'↑' }}</div>
                    <div><p class="text-sm font-medium">{{ $tx->description }}</p><p class="text-xs text-muted">{{ $tx->created_at->format('d M Y · H:i') }}</p></div>
                </div>
                <div class="text-right">
                    <p class="font-bold {{ $tx->type==='credit'?'text-green-600':'text-red-600' }}">{{ $tx->type==='credit'?'+':'-' }}{{ number_format($tx->amount,0,',',' ') }} XOF</p>
                    <p class="text-xs text-muted">Solde : {{ number_format($tx->balance_after,0,',',' ') }}</p>
                </div>
            </div>
            @empty
            <p class="text-muted text-center py-6">Aucune transaction pour l'instant.</p>
            @endforelse
        </div>
        <div class="mt-3">{{ $transactions->links() }}</div>
    </div>
</div>
@endsection
