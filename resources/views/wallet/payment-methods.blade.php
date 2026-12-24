@extends('layouts.app')
@section('title','Méthodes de paiement')
@section('content')
<div class="max-w-2xl mx-auto px-4 py-6" x-data="paymentMethods()">
    <h1 class="text-2xl font-bold mb-2"><x-icon name="wallet" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Moyens de réception') }}</h1>
    <p class="text-sm text-muted mb-6">{{ __('Ces comptes servent à') }} <strong>{{ __('recevoir') }}</strong> {{ __('vos retraits (gains et solde). Pour') }} <strong>{{ __('recharger') }}</strong> {{ __('par carte bancaire ou Mobile Money, utilisez « Recharger » dans Attasa Pay : le paiement se fait sur la page sécurisée du prestataire et aucune donnée de carte n\'est jamais enregistrée chez nous.') }}</p>

    <div class="space-y-3 mb-6">
        @forelse($methods as $method)
        <div class="card card-body flex items-center gap-4">
            <span class="text-3xl"><x-icon :name="$method->type === 'mobile_money' ? 'smartphone' : 'landmark'" class="w-7 h-7" /></span>
            <div class="flex-1 min-w-0">
                <p class="font-semibold truncate">{{ $method->label }} {{ $method->masked }}</p>
                <p class="text-sm text-muted">{{ $method->type === 'bank' ? 'Compte bancaire' : 'Mobile Money' }}@if($method->name) · {{ $method->name }}@endif @if($method->is_default) · <span class="text-primary font-medium">{{ __('Par défaut') }}</span>@endif</p>
            </div>
            <div class="flex gap-2">
                @if(!$method->is_default)
                <button @click="act('/payment-methods/{{ $method->id }}/default','POST')" class="btn-ghost text-xs">{{ __('Par défaut') }}</button>
                @endif
                <button @click="if(confirm('Supprimer ce moyen de paiement ?')) act('/payment-methods/{{ $method->id }}','DELETE')" class="btn-ghost text-xs text-red-500">{{ __('Supprimer') }}</button>
            </div>
        </div>
        @empty
        <div class="card text-center py-8 text-muted">{{ __('Aucun moyen de paiement enregistré.') }}</div>
        @endforelse
    </div>

    <p class="text-sm text-red-600 mb-3" x-text="err" x-show="err" x-cloak></p>

    <div class="card card-body">
        <h3 class="font-bold mb-4">{{ __('Ajouter un moyen de paiement') }}</h3>
        <div class="flex gap-2 mb-4">
            <button type="button" @click="type='mobile_money';err=''" :class="type==='mobile_money'?'btn-primary':'btn-ghost'" class="flex-1"><x-icon name="smartphone" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Mobile Money') }}</button>
            <button type="button" @click="type='bank';err=''" :class="type==='bank'?'btn-primary':'btn-ghost'" class="flex-1"><x-icon name="landmark" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Compte bancaire') }}</button>
        </div>
        <form class="space-y-3" x-show="type==='mobile_money'" @submit.prevent="save({type:'mobile_money',provider:f.provider,phone:f.phone,name:f.holder})">
            <select x-model="f.provider" class="input-field" required>
                @foreach($providers as $key => $label)<option value="{{ $key }}">{{ __($label) }}</option>@endforeach
            </select>
            <input type="tel" x-model="f.phone" class="input-field" placeholder="{{ __('Numéro Mobile Money (ex. +2250700000000)') }}" required>
            <input type="text" x-model="f.holder" class="input-field" placeholder="{{ __('Nom du compte (facultatif)') }}" maxlength="100">
            <button type="submit" class="btn-primary w-full" :disabled="busy">{{ __('Ajouter') }}</button>
        </form>
        <form class="space-y-3" x-show="type==='bank'" x-cloak @submit.prevent="save({type:'bank',provider:f.bank,name:f.holder,account_number:f.account})">
            <input type="text" x-model="f.bank" class="input-field" placeholder="{{ __('Nom de la banque') }}" maxlength="30" required>
            <input type="text" x-model="f.holder" class="input-field" placeholder="{{ __('Titulaire du compte') }}" maxlength="100" required>
            <input type="text" x-model="f.account" class="input-field" placeholder="{{ __('IBAN ou numéro de compte (RIB)') }}" maxlength="40" required autocomplete="off">
            <button type="submit" class="btn-primary w-full" :disabled="busy">{{ __('Ajouter') }}</button>
        </form>
    </div>
</div>
<script>
function paymentMethods(){
    return {
        type:'mobile_money', busy:false, err:'',
        f:{provider:@json(array_key_first($providers)),phone:'',holder:'',bank:'',account:''},
        async call(url, method, body){
            this.busy=true; this.err='';
            try{
                const r=await fetch(url,{method,headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':document.querySelector('meta[name=csrf-token]').content},body:body?JSON.stringify(body):undefined});
                const d=await r.json().catch(()=>({}));
                if(!r.ok){ this.err=d.message||(d.errors?Object.values(d.errors)[0][0]:'Opération impossible.'); this.busy=false; return false; }
                location.reload(); return true;
            }catch(e){ this.err='Réseau indisponible, réessayez.'; this.busy=false; return false; }
        },
        act(url, method){ return this.call(url, method); },
        save(payload){ return this.call('/payment-methods','POST',payload); }
    };
}
</script>
@endsection
