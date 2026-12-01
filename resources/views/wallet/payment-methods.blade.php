@extends('layouts.app')
@section('title','Méthodes de paiement')
@section('content')
<div class="max-w-2xl mx-auto px-4 py-6">
    <h1 class="text-2xl font-bold mb-6">💳 Méthodes de paiement</h1>
    <div class="space-y-3 mb-6">
        @forelse($methods as $method)
        <div class="card flex items-center gap-4">
            <span class="text-3xl">{{ $method->type === 'card' ? '💳' : ($method->type === 'mobile_money' ? '📱' : '🏦') }}</span>
            <div class="flex-1">
                <p class="font-semibold">{{ $method->brand ?? $method->provider }} {{ $method->last_four ? '••••'.$method->last_four : $method->phone }}</p>
                <p class="text-sm text-muted">{{ ucfirst($method->type) }}@if($method->is_default) · <span class="text-primary font-medium">Par défaut</span>@endif</p>
            </div>
            <div class="flex gap-2">
                @if(!$method->is_default)
                <button onclick="fetch('/payment-methods/{{ $method->id }}/default',{method:'POST',headers:{'X-CSRF-TOKEN':'{{ csrf_token() }}'}}).then(()=>location.reload())" class="btn-ghost text-xs">Par défaut</button>
                @endif
                <button onclick="if(confirm('Supprimer cette méthode ?'))fetch('/payment-methods/{{ $method->id }}',{method:'DELETE',headers:{'X-CSRF-TOKEN':'{{ csrf_token() }}'}}).then(()=>location.reload())" class="btn-ghost text-xs text-red-500">Supprimer</button>
            </div>
        </div>
        @empty
        <div class="card text-center py-8 text-muted">Aucune méthode de paiement ajoutée.</div>
        @endforelse
    </div>
    <div class="card" x-data="{type:'mobile_money'}">
        <h3 class="font-bold mb-4">Ajouter une méthode</h3>
        <div class="flex gap-2 mb-4">
            <button @click="type='mobile_money'" :class="type==='mobile_money'?'btn-primary':'btn-ghost'" class="flex-1">📱 Mobile Money</button>
            <button @click="type='card'" :class="type==='card'?'btn-primary':'btn-ghost'" class="flex-1">💳 Carte bancaire</button>
        </div>
        <form class="space-y-3" x-show="type==='mobile_money'" onsubmit="event.preventDefault();fetch('/payment-methods',{method:'POST',headers:{'Content-Type':'application/json','X-CSRF-TOKEN':'{{ csrf_token() }}'},body:JSON.stringify({type:'mobile_money',provider:this.querySelector('[name=provider]').value,phone:this.querySelector('[name=phone]').value,name:this.querySelector('[name=name]').value})}).then(()=>location.reload())">
            <select name="provider" class="input-field"><option value="orange_money">Orange Money</option><option value="mtn_momo">MTN MoMo</option><option value="wave">Wave</option><option value="free_money">Free Money</option><option value="moov_money">Moov Money</option></select>
            <input type="tel" name="phone" class="input-field" placeholder="Numéro Mobile Money" required>
            <input type="text" name="name" class="input-field" placeholder="Nom du compte">
            <button type="submit" class="btn-primary w-full">Ajouter</button>
        </form>
        <form class="space-y-3" x-show="type==='card'" x-cloak onsubmit="event.preventDefault();alert('Intégration Stripe disponible prochainement')">
            <input type="text" class="input-field" placeholder="Numéro de carte" maxlength="19">
            <div class="grid grid-cols-2 gap-3"><input type="text" class="input-field" placeholder="MM/AA" maxlength="5"><input type="text" class="input-field" placeholder="CVV" maxlength="4"></div>
            <button type="submit" class="btn-primary w-full">Ajouter la carte</button>
        </form>
    </div>
</div>
@endsection
