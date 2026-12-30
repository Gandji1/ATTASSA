{{-- Ce que rapportent les abonnés : montant virtuel (hors portefeuille) tant qu'il n'est pas validé. Visible par tous. --}}
@php $nb = fn ($v) => number_format((float) $v, 0, ',', ' '); $taux = rtrim(rtrim(number_format($abonnes['rate'], 2, ',', ' '), '0'), ','); @endphp
<div class="card card-body mb-6" id="abonnes" data-gains-abonnes>
    <h3 class="font-bold mb-1"><x-icon name="users" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Ce que vos abonnés vous rapportent') }}</h3>
    <p class="text-sm text-muted mb-4">{{ __('Chaque abonné vous rapporte') }} <b>{{ $taux }} XOF</b>.</p>

    <div class="grid grid-cols-2 gap-3 mb-4 text-center">
        <div class="border rounded-xl p-3" style="border-color:var(--c-border)">
            <p class="text-2xl font-bold text-primary" data-gains-virtuels>{{ $nb($abonnes['pending_amount']) }} XOF</p>
            <p class="text-xs text-muted">{{ __('Gains virtuels (pas encore sur votre portefeuille)') }}</p>
        </div>
        <div class="border rounded-xl p-3" style="border-color:var(--c-border)">
            <p class="text-2xl font-bold">{{ $nb($earnings_followers) }} XOF</p>
            <p class="text-xs text-muted">{{ __('Déjà validés (versés sur votre portefeuille)') }}</p>
        </div>
    </div>

    <p class="font-semibold text-sm mb-2">{{ __('Les deux conditions pour recevoir cet argent') }}</p>
    <div class="space-y-3">
        <div>
            <div class="flex justify-between text-sm mb-1">
                <span class="text-muted">{{ __('Abonnés') }}</span>
                <span class="font-semibold">{{ $nb($abonnes['followers']) }} / {{ $nb($abonnes['min_followers']) }}</span>
            </div>
            <div class="h-2 rounded-full overflow-hidden" style="background:var(--c-border)">
                <div class="h-full" style="background:var(--c-primary);width:{{ $abonnes['followers_pct'] }}%"></div>
            </div>
        </div>
        <div>
            <div class="flex justify-between text-sm mb-1">
                <span class="text-muted">{{ __('Visionnage éligible') }}</span>
                <span class="font-semibold">{{ $nb($abonnes['minutes']) }} / {{ $nb($abonnes['min_minutes']) }} {{ __('min') }}</span>
            </div>
            <div class="h-2 rounded-full overflow-hidden" style="background:var(--c-border)">
                <div class="h-full" style="background:#9333ea;width:{{ $abonnes['minutes_pct'] }}%"></div>
            </div>
        </div>
    </div>

    <div class="grid grid-cols-2 gap-3 mt-4 text-center">
        <div class="border rounded-xl p-3" style="border-color:var(--c-border)">
            <p class="text-xl font-bold" data-visionnage-total>{{ $nb($abonnes['total_minutes']) }} {{ __('min') }}</p>
            <p class="text-xs text-muted">{{ __('Visionnage total') }}</p>
        </div>
        <div class="border rounded-xl p-3" style="border-color:var(--c-border)">
            <p class="text-xl font-bold" data-visionnage-eligible>{{ $nb($abonnes['minutes']) }} {{ __('min') }}</p>
            <p class="text-xs text-muted">{{ __('Visionnage éligible') }}</p>
        </div>
    </div>
    <p class="text-xs text-muted mt-2">{{ __('Le visionnage éligible est celui des membres inscrits sur Attasa, abonnés ou non. Vos propres lectures ne sont jamais comptées.') }}</p>

    @if($abonnes['request'])
        <p class="text-sm mt-3 font-semibold text-amber-600">{{ __('Votre demande de :montant XOF est en attente de validation par Attasa.', ['montant' => $nb($abonnes['request']->amount)]) }}</p>
    @else
        @if($abonnes['rejected'])
            <p class="text-sm mt-3 text-red-600">{{ __('Dernière demande refusée : :motif', ['motif' => $abonnes['rejected']->reason]) }}</p>
        @endif
        @if($abonnes['payable'] && $abonnes['pending_amount'] > 0)
            <button type="button" class="btn-primary w-full mt-3" onclick="this.disabled=true;act('{{ route('creator.follower-payout') }}','POST').then(()=>location.reload()).catch(()=>{this.disabled=false})">
                {{ __('Demander la validation de :montant XOF', ['montant' => $nb($abonnes['pending_amount'])]) }}
            </button>
        @elseif($abonnes['payable'])
            <p class="text-sm mt-3" style="color:#16a34a">{{ __('Les deux conditions sont atteintes. Tous vos abonnés actuels ont déjà été payés.') }}</p>
        @else
            <p class="text-sm text-muted mt-3">
                {{ __('Il vous manque') }}
                @if($abonnes['followers'] < $abonnes['min_followers'])<b>{{ $nb($abonnes['min_followers'] - $abonnes['followers']) }} {{ __('abonnés') }}</b>@endif
                @if($abonnes['followers'] < $abonnes['min_followers'] && $abonnes['minutes'] < $abonnes['min_minutes']) {{ __('et') }} @endif
                @if($abonnes['minutes'] < $abonnes['min_minutes'])<b>{{ $nb($abonnes['min_minutes'] - $abonnes['minutes']) }} {{ __('minutes de visionnage éligible') }}</b>@endif
                {{ __('pour demander cet argent.') }}
            </p>
        @endif
    @endif
    <p class="text-xs text-muted mt-2">{{ __('Tant qu\'ils ne sont pas validés, ces gains ne peuvent être ni retirés ni utilisés pour offrir des cadeaux.') }}</p>
</div>
