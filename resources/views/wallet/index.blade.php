@extends('layouts.app')
@section('title','Attasa Pay')
@section('content')
<div class="max-w-2xl mx-auto px-4 py-6" x-data="{tab:'overview'}">
    <h1 class="text-2xl font-bold mb-6"><x-icon name="wallet" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Attasa Pay') }}</h1>
    <div class="rounded-3xl p-6 text-white mb-6 shadow-lg relative overflow-hidden" style="background:linear-gradient(135deg,var(--c-primary) 0%,var(--c-primary-d) 55%,var(--c-grad-b) 100%)"><span class="absolute -right-8 -top-8 w-36 h-36 rounded-full bg-white/10"></span><span class="absolute right-10 -bottom-10 w-28 h-28 rounded-full bg-white/10"></span>
        <div class="grid grid-cols-2 gap-3 relative">
            <div class="rounded-2xl bg-white/15 p-3 min-w-0" data-mon-argent>
                <p class="text-xs font-bold opacity-90">💵 {{ __('Mon argent') }}</p>
                <p class="text-2xl sm:text-3xl font-bold">{{ number_format($wallet->partArgent(),0,',',' ') }} <span class="text-sm">{{ __('XOF') }}</span></p>
            </div>
            <a href="{{ route('wallet.dotation') }}" class="rounded-2xl bg-amber-100 text-amber-900 p-3 min-w-0 block" data-dotation>
                <p class="text-xs font-bold">🎁 {{ __('Ma dotation') }} ›</p>
                <p class="text-2xl sm:text-3xl font-bold">{{ number_format($suiviDotation['montant'],0,',',' ') }} <span class="text-sm">{{ __('XOF') }}</span></p>
            </a>
        </div>
        <div class="text-xs mt-3 relative">@include('wallet._etat-dotation')</div>
        <p class="text-sm opacity-70 mt-1">{{ __('En attente') }} : {{ number_format($wallet->pending_balance,0,',',' ') }} XOF</p>
    </div>
    @if(session('success'))<div class="mb-4 p-3 rounded-xl bg-green-50 text-green-800 text-sm">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="mb-4 p-3 rounded-xl bg-red-50 text-red-800 text-sm">{{ session('error') }}</div>@endif
    <div class="grid grid-cols-4 gap-2 sm:gap-3 mb-6">
        <button @click="tab='topup'" :class="tab==='topup'?'ring-2 ring-primary':''" class="card text-center px-1 py-3 sm:p-4 hover:shadow-card-hover cursor-pointer min-w-0">
            <div class="text-2xl mb-1"><x-icon name="plus" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> </div><p class="text-xs sm:text-sm font-semibold">{{ __('Recharger') }}</p>
        </button>
        <button @click="tab='send'" :class="tab==='send'?'ring-2 ring-primary':''" class="card text-center px-1 py-3 sm:p-4 hover:shadow-card-hover cursor-pointer min-w-0">
            <div class="text-2xl mb-1">↗️</div><p class="text-xs sm:text-sm font-semibold">{{ __('Envoyer') }}</p>
        </button>
        <button @click="tab='withdraw'" :class="tab==='withdraw'?'ring-2 ring-primary':''" class="card text-center px-1 py-3 sm:p-4 hover:shadow-card-hover cursor-pointer min-w-0">
            <div class="text-2xl mb-1"><x-icon name="landmark" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> </div><p class="text-xs sm:text-sm font-semibold">{{ __('Retirer') }}</p>
        </button>
        <button @click="tab='history'" :class="tab==='history'||tab==='overview'?'ring-2 ring-primary':''" class="card text-center px-1 py-3 sm:p-4 hover:shadow-card-hover cursor-pointer min-w-0">
            <div class="text-2xl mb-1"><x-icon name="list" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> </div><p class="text-xs sm:text-sm font-semibold">{{ __('Historique') }}</p>
        </button>
    </div>
    <div x-show="tab==='topup'" x-cloak class="card card-body mb-6" x-data="{amount:'', provider:'{{ $topupProviders[0]['key'] ?? '' }}', busy:false, err:''}">
        <h3 class="font-bold mb-4">{{ __('Recharger mon portefeuille') }}</h3>
        @if($topupDisponible)
        <p class="text-sm text-muted mb-3">{{ __('Paiement sécurisé par Mobile Money ou carte bancaire. Montant de') }} {{ number_format(config('monetization.topup.min'),0,',',' ') }} à {{ number_format(config('monetization.topup.max'),0,',',' ') }} {{ __('XOF, par multiples de') }} {{ config('monetization.topup.step') }}.</p>
        <form class="space-y-3" @submit.prevent="busy=true;err='';fetch('{{ route('wallet.topup') }}',{method:'POST',headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':'{{ csrf_token() }}'},body:JSON.stringify({amount:parseInt(amount),provider:provider})}).then(async r=>{const d=await r.json();if(r.ok&&d.payment_url){window.location=d.payment_url}else{err=d.message||(d.errors?Object.values(d.errors)[0][0]:'Erreur');busy=false}}).catch(()=>{err=trad('Réseau indisponible');busy=false})">
            @if(count($topupProviders) > 1)
            <select x-model="provider" class="input-field" aria-label="{{ __('Moyen de recharge') }}">
                @foreach($topupProviders as $p)<option value="{{ $p['key'] }}">{{ __('Payer avec') }} {{ $p['label'] }}</option>@endforeach
            </select>
            @endif
            <input type="number" x-model="amount" class="input-field" placeholder="{{ __('Montant (XOF)') }}" min="{{ config('monetization.topup.min') }}" max="{{ config('monetization.topup.max') }}" step="{{ config('monetization.topup.step') }}" required>
            <p class="text-sm text-red-600" x-text="err" x-show="err"></p>
            <button type="submit" class="btn-primary w-full py-3" :disabled="busy" x-text="busy?'Redirection…':'Payer'"></button>
        </form>
        @else
        <p class="text-sm text-muted">{{ __('La recharge n\'est pas encore disponible. Revenez bientôt.') }}</p>
        @endif
    </div>
    <div x-show="tab==='withdraw'" x-cloak class="card card-body mb-6" x-data="{busy:false, err:'', ok:''}">
        <h3 class="font-bold mb-2">Demander un retrait @if($wallet->pin_hash)<button type="button" @click="tab='pin'" class="text-xs text-primary underline font-normal ml-2">{{ __('Changer mon PIN') }}</button>@endif</h3>
        @php($wd = app(\App\Services\WithdrawalService::class)) @php($wl = config('monetization.withdrawal')) @php($wday = $wd->last24h(auth()->user())) @php($wheld = $wd->heldBalance(auth()->user()))
        @if($suiviDotation['montant'] > 0 && ! $suiviDotation['retirable'])<p class="text-sm p-3 rounded-xl bg-amber-50 text-amber-800 mb-3">{{ __('Retirable maintenant :') }} <b>{{ number_format($wd->withdrawable(auth()->user()),0,',',' ') }} XOF</b>. {{ __('Votre dotation ne se retire pas encore.') }}</p>@endif
        <p class="text-sm text-muted mb-2">{{ __('Minimum') }} {{ number_format($wl['min'],0,',',' ') }} {{ __('XOF, maximum') }} {{ number_format($wl['max'],0,',',' ') }} {{ __('XOF par demande,') }} {{ number_format($wl['daily_max'],0,',',' ') }} {{ __('XOF par 24 h (déjà demandé :') }} {{ number_format($wday['total'],0,',',' ') }} {{ __('XOF). Le montant est réservé immédiatement et versé sur votre Mobile Money ; en cas de refus de l\'opérateur, vous êtes remboursé.') }}</p>
        @if($wheld > 0 && ($suiviDotation['montant'] <= 0 || $suiviDotation['retirable']))<p class="text-sm p-3 rounded-xl bg-amber-50 text-amber-800 mb-3">{{ __('Retirable maintenant :') }} <b>{{ number_format($wd->withdrawable(auth()->user()),0,',',' ') }} XOF</b>{{ __('. Vos recharges des') }} {{ $wl['topup_hold_hours'] }} {{ __('dernières heures (') }}{{ number_format($wheld,0,',',' ') }} {{ __('XOF) restent dépensables dans Attasa, mais ne sont pas encore retirables (protection contre la fraude).') }}</p>@endif
        @if($wl['auto_max'] > 0)<p class="text-xs text-muted mb-3">{{ __('Au-dessus de') }} {{ number_format($wl['auto_max'],0,',',' ') }} {{ __('XOF, la demande est contrôlée par l\'équipe avant l\'envoi (quelques heures).') }}</p>@endif
        @if(!$wallet->pin_hash)
        <p class="text-sm p-3 rounded-xl bg-surface mb-4">{{ __('Vous devez d\'abord') }} <button type="button" @click="tab='pin'" class="text-primary underline">{{ __('choisir un code PIN à 4 chiffres') }}</button>.</p>
        @endif
        @if($methods->isEmpty())
            <p class="text-sm text-muted">{{ __('Ajoutez d\'abord un moyen de réception (Mobile Money, banque) dans') }} <a href="{{ route('payment-methods.index') }}" class="text-primary underline">{{ __('Mes moyens de paiement') }}</a>.</p>
        @else
        <form class="space-y-3" @submit.prevent="busy=true;err='';ok='';const f=$event.target;fetch('{{ route('wallet.withdraw') }}',{method:'POST',headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':'{{ csrf_token() }}'},body:JSON.stringify({amount:f.amount.value,payment_method_id:f.payment_method_id.value,pin:f.pin.value})}).then(async r=>{const d=await r.json();if(r.ok){ok='Demande enregistrée ('+d.reference+').';setTimeout(()=>location.reload(),1200)}else{err=d.message||(d.errors?Object.values(d.errors)[0][0]:'Erreur')}busy=false}).catch(()=>{err=trad('Réseau indisponible');busy=false})">
            <select name="payment_method_id" class="input-field" required>
                @foreach($methods as $m)<option value="{{ $m->id }}">{{ $m->label }} {{ $m->masked }}</option>@endforeach
            </select>
            <input type="number" name="amount" class="input-field" placeholder="{{ __('Montant (XOF)') }}" min="{{ config('monetization.withdrawal.min') }}" max="{{ config('monetization.withdrawal.max') }}" required>
            <input type="password" name="pin" inputmode="numeric" maxlength="4" class="input-field tracking-widest text-center text-xl" placeholder="{{ __('PIN') }}" required>
            <p class="text-sm text-red-600" x-text="err" x-show="err"></p><p class="text-sm text-green-600" x-text="ok" x-show="ok"></p>
            <button type="submit" class="btn-primary w-full py-3" :disabled="busy">{{ __('Demander le retrait') }}</button>
        </form>
        @endif
        @if($withdrawals->isNotEmpty())
        <h4 class="font-semibold mt-5 mb-2 text-sm">{{ __('Mes derniers retraits') }}</h4>
        @foreach($withdrawals as $w)
        <div class="flex justify-between text-sm py-1.5 border-b last:border-0" style="border-color:var(--c-border)">
            <span>{{ $w->created_at->format('d/m/Y') }} · {{ $w->reference }}</span>
            <span>{{ number_format($w->amount,0,',',' ') }} XOF · {{ __(['pending'=>'En attente','processing'=>'Envoi en cours','paid'=>'Payé','rejected'=>'Refusé'][$w->status] ?? $w->status) }}</span>
        </div>
        @endforeach
        @endif
    </div>
    <div x-show="tab==='send'" x-cloak class="card card-body mb-6" x-data="{busy:false, err:'', ok:''}">
        <h3 class="font-bold mb-2">{{ __('Envoyer de l\'argent') }}</h3>
        @if($suiviDotation['montant'] > 0 && ! $suiviDotation['retirable'])<p class="text-sm p-3 rounded-xl bg-amber-50 text-amber-800 mb-3">{{ __('Seul « Mon argent » peut être envoyé : la dotation ne s\'envoie pas.') }}</p>@endif
        <p class="text-sm text-muted mb-3">De {{ number_format(config('monetization.transfer.min'),0,',',' ') }} à {{ number_format(config('monetization.transfer.max'),0,',',' ') }} XOF par envoi, à un membre identifié par son e-mail, son téléphone ou son @pseudo. L'envoi est immédiat et ne peut pas être annulé.</p>
        @if(!$wallet->pin_hash)
        <p class="text-sm p-3 rounded-xl bg-surface">{{ __('Vous devez d\'abord') }} <button type="button" @click="tab='pin'" class="text-primary underline">{{ __('choisir un code PIN à 4 chiffres') }}</button>.</p>
        @else
        <form class="space-y-3" @submit.prevent="busy=true;err='';ok='';const f=$event.target;fetch('{{ route('wallet.send') }}',{method:'POST',headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':'{{ csrf_token() }}'},body:JSON.stringify({receiver_identifier:f.receiver.value,amount:f.amount.value,pin:f.pin.value})}).then(async r=>{const d=await r.json().catch(()=>({}));if(r.ok){ok='Envoyé à '+d.receiver+' ('+d.reference+').';setTimeout(()=>location.reload(),1200)}else{err=d.message||(d.errors?Object.values(d.errors)[0][0]:'Envoi impossible.');f.pin.value=''}busy=false}).catch(()=>{err='Réseau indisponible, réessayez.';busy=false})">
            <input type="text" name="receiver" class="input-field" placeholder="E-mail, téléphone ou @pseudo du destinataire" required maxlength="190">
            <input type="number" name="amount" class="input-field" placeholder="{{ __('Montant (XOF)') }}" min="{{ config('monetization.transfer.min') }}" max="{{ config('monetization.transfer.max') }}" step="1" required>
            <input type="password" name="pin" inputmode="numeric" pattern="[0-9]{4}" maxlength="4" class="input-field tracking-widest text-center text-xl" placeholder="{{ __('PIN') }}" required autocomplete="off">
            <p class="text-sm text-red-600" x-text="err" x-show="err"></p><p class="text-sm text-green-600" x-text="ok" x-show="ok"></p>
            <button type="submit" class="btn-primary w-full py-3" :disabled="busy">{{ __('Envoyer l\'argent') }}</button>
        </form>
        @endif
    </div>
    <div x-show="tab==='pin'" x-cloak class="card card-body mb-6" x-data="{busy:false, err:'', ok:''}">
        <h3 class="font-bold mb-2">{{ $wallet->pin_hash ? 'Changer mon code PIN' : 'Choisir mon code PIN' }}</h3>
        <p class="text-sm text-muted mb-3">{{ __('Le PIN à 4 chiffres protège vos envois et vos retraits. Après') }} {{ config('monetization.pin.max_attempts') }} {{ __('erreurs, il est verrouillé') }} {{ config('monetization.pin.lock_minutes') }} {{ __('minutes.') }}</p>
        <form class="space-y-3" @submit.prevent="busy=true;err='';ok='';const f=$event.target;fetch('{{ route('wallet.pin') }}',{method:'POST',headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':'{{ csrf_token() }}'},body:JSON.stringify({pin:f.pin.value,pin_confirmation:f.pin2.value,password:f.password?f.password.value:null})}).then(async r=>{const d=await r.json().catch(()=>({}));if(r.ok){ok='Code PIN enregistré.';setTimeout(()=>location.reload(),900)}else{err=d.message||(d.errors?Object.values(d.errors)[0][0]:'Enregistrement impossible.')}busy=false}).catch(()=>{err='Réseau indisponible, réessayez.';busy=false})">
            @if($wallet->pin_hash)<input type="password" name="password" class="input-field" placeholder="{{ __('Mot de passe de votre compte') }}" required autocomplete="current-password">@endif
            <input type="password" name="pin" inputmode="numeric" pattern="[0-9]{4}" maxlength="4" class="input-field tracking-widest text-center text-xl" placeholder="{{ __('Nouveau PIN') }}" required autocomplete="off">
            <input type="password" name="pin2" inputmode="numeric" pattern="[0-9]{4}" maxlength="4" class="input-field tracking-widest text-center text-xl" placeholder="{{ __('Confirmer le PIN') }}" required autocomplete="off">
            <p class="text-sm text-red-600" x-text="err" x-show="err"></p><p class="text-sm text-green-600" x-text="ok" x-show="ok"></p>
            <button type="submit" class="btn-primary w-full py-3" :disabled="busy">{{ __('Enregistrer') }}</button>
        </form>
    </div>
    <div class="card card-body">
        <h3 class="font-bold mb-4">{{ __('Historique des transactions') }}</h3>
        <div class="space-y-2">
            @forelse($transactions as $tx)
            <div class="flex items-center justify-between py-2.5 border-b last:border-0" style="border-color:var(--c-border)">
                <div class="flex items-center gap-3">
                    <div class="w-9 h-9 rounded-full flex items-center justify-center text-white {{ $tx->type==='credit'?'bg-green-500':'bg-red-500' }}">{{ $tx->type==='credit'?'↓':'↑' }}</div>
                    <div><p class="text-sm font-medium">{{ $tx->description }}</p><p class="text-xs text-muted">{{ $tx->created_at->format('d M Y · H:i') }}</p>@include('wallet._mouvement-dotation')</div>
                </div>
                <div class="text-right">
                    <p class="font-bold {{ $tx->type==='credit'?'text-green-600':'text-red-600' }}">{{ $tx->type==='credit'?'+':'-' }}{{ number_format($tx->amount,0,',',' ') }} XOF</p>
                </div>
            </div>
            @empty
            <p class="text-muted text-center py-6">{{ __('Aucune transaction pour l\'instant.') }}</p>
            @endforelse
        </div>
        <div class="mt-3">{{ $transactions->links() }}</div>
    </div>
</div>
@endsection
