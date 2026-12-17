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
    @if(session('success'))<div class="mb-4 p-3 rounded-xl bg-green-50 text-green-800 text-sm">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="mb-4 p-3 rounded-xl bg-red-50 text-red-800 text-sm">{{ session('error') }}</div>@endif
    <div class="grid grid-cols-4 gap-3 mb-6">
        <button @click="tab='topup'" :class="tab==='topup'?'ring-2 ring-primary':''" class="card text-center p-4 hover:shadow-card-hover cursor-pointer">
            <div class="text-2xl mb-1">➕</div><p class="text-sm font-semibold">Recharger</p>
        </button>
        <button @click="tab='send'" :class="tab==='send'?'ring-2 ring-primary':''" class="card text-center p-4 hover:shadow-card-hover cursor-pointer">
            <div class="text-2xl mb-1">↗️</div><p class="text-sm font-semibold">Envoyer</p>
        </button>
        <button @click="tab='withdraw'" :class="tab==='withdraw'?'ring-2 ring-primary':''" class="card text-center p-4 hover:shadow-card-hover cursor-pointer">
            <div class="text-2xl mb-1">🏦</div><p class="text-sm font-semibold">Retirer</p>
        </button>
        <button @click="tab='history'" :class="tab==='history'||tab==='overview'?'ring-2 ring-primary':''" class="card text-center p-4 hover:shadow-card-hover cursor-pointer">
            <div class="text-2xl mb-1">📋</div><p class="text-sm font-semibold">Historique</p>
        </button>
    </div>
    <div x-show="tab==='topup'" x-cloak class="card mb-6" x-data="{amount:'', busy:false, err:''}">
        <h3 class="font-bold mb-4">Recharger mon portefeuille</h3>
        @if($topupDisponible)
        <p class="text-sm text-muted mb-3">Paiement sécurisé par Mobile Money ou carte bancaire. Montant de {{ number_format(config('monetization.topup.min'),0,',',' ') }} à {{ number_format(config('monetization.topup.max'),0,',',' ') }} XOF, par multiples de {{ config('monetization.topup.step') }}.</p>
        <form class="space-y-3" @submit.prevent="busy=true;err='';fetch('{{ route('wallet.topup') }}',{method:'POST',headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':'{{ csrf_token() }}'},body:JSON.stringify({amount:parseInt(amount)})}).then(async r=>{const d=await r.json();if(r.ok&&d.payment_url){window.location=d.payment_url}else{err=d.message||(d.errors?Object.values(d.errors)[0][0]:'Erreur');busy=false}}).catch(()=>{err='Réseau indisponible';busy=false})">
            <input type="number" x-model="amount" class="input-field" placeholder="Montant (XOF)" min="{{ config('monetization.topup.min') }}" max="{{ config('monetization.topup.max') }}" step="{{ config('monetization.topup.step') }}" required>
            <p class="text-sm text-red-600" x-text="err" x-show="err"></p>
            <button type="submit" class="btn-primary w-full py-3" :disabled="busy" x-text="busy?'Redirection…':'Payer'"></button>
        </form>
        @else
        <p class="text-sm text-muted">La recharge n'est pas encore disponible. Revenez bientôt.</p>
        @endif
    </div>
    <div x-show="tab==='withdraw'" x-cloak class="card mb-6" x-data="{busy:false, err:'', ok:''}">
        <h3 class="font-bold mb-2">Demander un retrait</h3>
        <p class="text-sm text-muted mb-3">Minimum {{ number_format(config('monetization.withdrawal.min'),0,',',' ') }} XOF. Le montant est réservé immédiatement ; un administrateur effectue le versement, ou vous rembourse en cas de refus.</p>
        @if(!$wallet->pin_hash)
        <form class="space-y-3 mb-4 p-3 rounded-xl bg-surface" onsubmit="event.preventDefault();fetch('{{ route('wallet.pin') }}',{method:'POST',headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':'{{ csrf_token() }}'},body:JSON.stringify({pin:this.querySelector('[name=pin]').value,pin_confirmation:this.querySelector('[name=pin]').value})}).then(r=>r.ok?location.reload():alert('PIN invalide (4 chiffres)'))">
            <p class="text-sm font-medium">Choisissez d'abord un code PIN à 4 chiffres</p>
            <input type="password" name="pin" inputmode="numeric" pattern="[0-9]{4}" maxlength="4" class="input-field tracking-widest text-center text-xl" placeholder="PIN" required>
            <button type="submit" class="btn-primary w-full py-2">Enregistrer le PIN</button>
        </form>
        @endif
        @if($methods->isEmpty())
            <p class="text-sm text-muted">Ajoutez d'abord un moyen de paiement (Mobile Money, banque) dans vos réglages.</p>
        @else
        <form class="space-y-3" @submit.prevent="busy=true;err='';ok='';const f=$event.target;fetch('{{ route('wallet.withdraw') }}',{method:'POST',headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':'{{ csrf_token() }}'},body:JSON.stringify({amount:f.amount.value,payment_method_id:f.payment_method_id.value,pin:f.pin.value})}).then(async r=>{const d=await r.json();if(r.ok){ok='Demande enregistrée ('+d.reference+').';setTimeout(()=>location.reload(),1200)}else{err=d.message||(d.errors?Object.values(d.errors)[0][0]:'Erreur')}busy=false}).catch(()=>{err='Réseau indisponible';busy=false})">
            <select name="payment_method_id" class="input-field" required>
                @foreach($methods as $m)<option value="{{ $m->id }}">{{ ($m->name ?: ucfirst(str_replace('_',' ',$m->type))).($m->phone ? ' · '.$m->phone : '') }}</option>@endforeach
            </select>
            <input type="number" name="amount" class="input-field" placeholder="Montant (XOF)" min="{{ config('monetization.withdrawal.min') }}" required>
            <input type="password" name="pin" inputmode="numeric" maxlength="4" class="input-field tracking-widest text-center text-xl" placeholder="PIN" required>
            <p class="text-sm text-red-600" x-text="err" x-show="err"></p><p class="text-sm text-green-600" x-text="ok" x-show="ok"></p>
            <button type="submit" class="btn-primary w-full py-3" :disabled="busy">Demander le retrait</button>
        </form>
        @endif
        @if($withdrawals->isNotEmpty())
        <h4 class="font-semibold mt-5 mb-2 text-sm">Mes derniers retraits</h4>
        @foreach($withdrawals as $w)
        <div class="flex justify-between text-sm py-1.5 border-b last:border-0" style="border-color:var(--c-border)">
            <span>{{ $w->created_at->format('d/m/Y') }} · {{ $w->reference }}</span>
            <span>{{ number_format($w->amount,0,',',' ') }} XOF · {{ ['pending'=>'En attente','paid'=>'Payé','rejected'=>'Refusé'][$w->status] ?? $w->status }}</span>
        </div>
        @endforeach
        @endif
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
