@extends('layouts.app')
@section('title','Tableau de bord créateur')
@section('content')
<div class="max-w-5xl mx-auto px-4 py-6">
    <div class="flex items-center justify-between mb-6">
        <div>
            <h1 class="text-2xl font-bold"><x-icon name="star" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Programme Créateur') }}</h1>
            <p class="text-muted text-sm">{{ __('Gagnez de l\'argent avec votre contenu sur Attasa') }}</p>
        </div>
        @if(!$program)
        <button onclick="act('/creator/apply','POST').then(()=>location.reload()).catch(()=>{})" class="btn-primary">{{ __('Postuler au programme') }}</button>
        @else
        <span class="badge {{ $program->status==='active'?'bg-green-500':'' }}">{{ ucfirst($program->status) }}</span>
        @endif
    </div>

    @include('creator._abonnes', ['earnings_followers' => $earnings['followers']])

    @if($program && $program->status === 'active')
    {{-- Statistiques revenus --}}
    <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-6">
        <div class="card card-body text-center">
            <p class="text-3xl font-bold text-primary">{{ number_format($earnings['reels'],0,',',' ') }}</p>
            <p class="text-xs text-muted mt-1">{{ __('XOF Reels') }}</p>
        </div>
        <div class="card card-body text-center">
            <p class="text-3xl font-bold text-accent">{{ number_format($earnings['watch'],0,',',' ') }}</p>
            <p class="text-xs text-muted mt-1">{{ __('XOF Watch') }}</p>
        </div>
        <div class="card card-body text-center">
            <p class="text-3xl font-bold" style="color:#f59e0b">{{ number_format($earnings['badges'],0,',',' ') }}</p>
            <p class="text-xs text-muted mt-1">{{ __('XOF Badges') }}</p>
        </div>
        <div class="card card-body text-center">
            <p class="text-3xl font-bold" style="color:#10b981">{{ number_format($earnings['tips'],0,',',' ') }}</p>
            <p class="text-xs text-muted mt-1">{{ __('XOF Pourboires') }}</p>
        </div>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-6">
        {{-- Solde & virement --}}
        <div class="card card-body">
            <h3 class="font-bold mb-4">{{ __('Solde créateur') }}</h3>
            <div class="rounded-xl p-5 text-white mb-4" style="background:linear-gradient(135deg,var(--c-primary) 0%,var(--c-primary-d) 55%,var(--c-grad-b) 100%)">
                <p class="text-sm opacity-80 mb-1">{{ __('Disponible au virement') }}</p>
                <p class="text-3xl font-bold">{{ number_format($balance,0,',',' ') }} <span class="text-lg">{{ __('XOF') }}</span></p>
                <p class="text-xs opacity-70 mt-1">{{ __('Min.') }} {{ number_format(config('monetization.withdrawal.min'),0,',',' ') }} {{ __('XOF pour retirer ·') }} {{ number_format(config('monetization.creator.rate_per_1000_views'),0,',',' ') }} {{ __('XOF / 1000 vues') }}</p>
            </div>
            @if(!$pin_defined)
                <p class="text-sm text-muted">{{ __('Définissez d\'abord votre code PIN dans') }} <a class="underline" href="{{ route('wallet.index') }}">{{ __('Attasa Pay') }}</a>.</p>
            @elseif($methods->isEmpty())
                <p class="text-sm text-muted">{{ __('Ajoutez un moyen de paiement (Mobile Money, banque) pour recevoir vos retraits.') }}</p>
            @else
            <form class="space-y-2" x-data="{err:'',ok:''}" @submit.prevent="err='';ok='';const f=$event.target;fetch('{{ route('creator.withdraw') }}',{method:'POST',headers:{'Content-Type':'application/json','Accept':'application/json','X-CSRF-TOKEN':'{{ csrf_token() }}'},body:JSON.stringify({amount:f.amount.value,payment_method_id:f.payment_method_id.value,pin:f.pin.value})}).then(async r=>{const d=await r.json();if(r.ok){ok='Demande enregistrée ('+d.reference+').';setTimeout(()=>location.reload(),1200)}else{err=d.message||'Erreur'}})">
                <select name="payment_method_id" class="input-field">@foreach($methods as $m)<option value="{{ $m->id }}">{{ $m->label }} {{ $m->masked }}</option>@endforeach</select>
                <input type="number" name="amount" class="input-field" placeholder="{{ __('Montant (XOF)') }}" min="{{ config('monetization.withdrawal.min') }}" required>
                <input type="password" name="pin" inputmode="numeric" maxlength="4" class="input-field text-center tracking-widest" placeholder="{{ __('PIN') }}" required>
                <p class="text-sm text-red-600" x-show="err" x-text="err"></p><p class="text-sm text-green-600" x-show="ok" x-text="ok"></p>
                <button class="btn-primary w-full"><x-icon name="landmark" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Demander un retrait') }}</button>
            </form>
            @endif
        </div>

        {{-- Stats performance --}}
        <div class="card card-body">
            <h3 class="font-bold mb-4">{{ __('Performance du contenu') }}</h3>
            <div class="space-y-3">
                <div class="flex justify-between items-center text-sm py-2 border-b" style="border-color:var(--c-border)">
                    <span class="text-muted">{{ __('Vues Reels (30j)') }}</span>
                    <span class="font-semibold">{{ number_format($stats['reel_views']) }}</span>
                </div>
                <div class="flex justify-between items-center text-sm py-2 border-b" style="border-color:var(--c-border)">
                    <span class="text-muted">{{ __('Vues Watch (30j)') }}</span>
                    <span class="font-semibold">{{ number_format($stats['watch_views']) }}</span>
                </div>
                <div class="flex justify-between items-center text-sm py-2 border-b" style="border-color:var(--c-border)">
                    <span class="text-muted">{{ __('Abonnés') }}</span>
                    <span class="font-semibold">{{ number_format($stats['followers']) }}</span>
                </div>
                <div class="flex justify-between items-center text-sm py-2 border-b" style="border-color:var(--c-border)">
                    <span class="text-muted">{{ __('Durée de visionnage (vidéos)') }}</span>
                    <span class="font-semibold">{{ number_format($stats['video_minutes'], 0, ',', ' ') }} {{ __('min') }}</span>
                </div>
                <div class="flex justify-between items-center text-sm py-2 border-b" style="border-color:var(--c-border)">
                    <span class="text-muted">{{ __('Durée d\'écoute (audios)') }}</span>
                    <span class="font-semibold">{{ number_format($stats['audio_minutes'], 0, ',', ' ') }} {{ __('min') }}</span>
                </div>
                <div class="flex justify-between items-center text-sm py-2 border-b" style="border-color:var(--c-border)">
                    <span class="text-muted">{{ __('Vidéos publiées') }}</span>
                    <span class="font-semibold">{{ number_format($stats['videos'], 0, ',', ' ') }}</span>
                </div>
                <div class="flex justify-between items-center text-sm py-2">
                    <span class="text-muted">{{ __('Engagement moyen') }}</span>
                    <span class="font-semibold">{{ number_format($stats['engagement_rate'],1) }}%</span>
                </div>
            </div>
        </div>
    </div>

    {{-- Étoiles (Stars) --}}
    <div class="card card-body mb-6">
        <h3 class="font-bold mb-3"><x-icon name="star" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Étoiles reçues') }}</h3>
        <p class="text-sm text-muted mb-4">{{ __('Les étoiles sont achetées par vos abonnés et converties en revenus.') }}</p>
        <div class="flex items-center gap-6">
            <div class="text-center"><p class="text-2xl font-bold">{{ number_format($stats['stars_received']) }}</p><p class="text-xs text-muted">{{ __('Étoiles reçues') }}</p></div>
            <div class="text-center"><p class="text-2xl font-bold text-primary">{{ number_format($stats['stars_value'],0,',',' ') }}</p><p class="text-xs text-muted">{{ __('XOF générés') }}</p></div>
        </div>
    </div>
    @else
    {{-- Pas encore dans le programme --}}
    <div class="card text-center py-12">
        <p class="text-5xl mb-4"><x-icon name="star" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> </p>
        <h3 class="text-xl font-bold mb-2">{{ __('Devenez créateur Attasa') }}</h3>
        <p class="text-muted text-sm mb-6 max-w-md mx-auto">{{ __('Monétisez votre contenu, recevez des étoiles de vos fans, et gagnez de l\'argent avec vos Reels et vidéos Watch.') }}</p>
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-8 text-left max-w-2xl mx-auto">
            <div class="p-4 bg-surface rounded-xl"><div class="text-2xl mb-2"><x-icon name="clapper" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> </div><p class="font-semibold text-sm">Reels & Watch</p><p class="text-xs text-muted">{{ __('Gagnez par vue sur vos vidéos') }}</p></div>
            <div class="p-4 bg-surface rounded-xl"><div class="text-2xl mb-2"><x-icon name="star" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> </div><p class="font-semibold text-sm">{{ __('Étoiles') }}</p><p class="text-xs text-muted">{{ __('Recevez des étoiles de vos fans') }}</p></div>
            <div class="p-4 bg-surface rounded-xl"><div class="text-2xl mb-2"><x-icon name="wallet" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> </div><p class="font-semibold text-sm">{{ __('Badges Live') }}</p><p class="text-xs text-muted">{{ __('Vendez des badges pendant vos lives') }}</p></div>
        </div>
        <p class="text-xs text-muted">
            {{ __('Critères : :abo abonnés minimum · :vues vues les 60 derniers jours', ['abo' => number_format(config('monetization.creator.min_followers'), 0, ',', ' '), 'vues' => number_format(config('monetization.creator.min_views_60_days'), 0, ',', ' ')]) }}
        </p>
    </div>
    @endif
</div>
@endsection
