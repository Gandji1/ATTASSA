{{-- Petits cadres des revenus d'abonnés, communs au profil et à l'espace créateur.
     Non actif = virtuel, pas encore validé ; actif = validé et versé sur le portefeuille. --}}
@php $nb = fn ($v) => number_format((float) $v, 0, ',', ' '); @endphp
<div class="grid grid-cols-2 gap-3 text-center">
    <div class="rounded-2xl border p-3" style="border-color:rgba(217,119,6,.4);background:rgba(245,158,11,.10)">
        <p class="text-xs font-semibold text-muted">{{ __('Revenu non actif') }}</p>
        <p class="text-xl sm:text-2xl font-bold text-amber-600" data-gains-virtuels>{{ $nb($g['pending_amount']) }} XOF</p>
        <p class="text-xs text-muted">{{ __('En attente de validation') }}</p>
    </div>
    <div class="rounded-2xl border p-3" style="border-color:rgba(22,163,74,.4);background:rgba(22,163,74,.10)">
        <p class="text-xs font-semibold text-muted">{{ __('Revenu actif') }}</p>
        <p class="text-xl sm:text-2xl font-bold" style="color:#16a34a" data-gains-actifs>{{ $nb($g['validated']) }} XOF</p>
        <p class="text-xs text-muted">{{ __('Versé sur votre portefeuille') }}</p>
    </div>
</div>
<div class="grid grid-cols-2 sm:grid-cols-3 gap-3 mt-3 text-center">
    @foreach([
        [__('Abonnés'), $g['followers'], $g['min_followers'], $g['followers_pct'], 'var(--c-primary)', ''],
        [__('Visionnage éligible'), $g['minutes'], $g['min_minutes'], $g['minutes_pct'], '#9333ea', ' '.__('min')],
    ] as [$lib, $val, $min, $pct, $couleur, $unite])
    <div class="rounded-2xl border p-3" style="border-color:var(--c-border)">
        <p class="text-xs font-semibold text-muted">{{ $lib }}</p>
        <p class="text-lg font-bold">{{ $nb($val) }}<span class="text-xs font-normal text-muted"> / {{ $nb($min) }}{{ $unite }}</span></p>
        <div class="h-1.5 rounded-full overflow-hidden mt-1" style="background:var(--c-border)">
            <div class="h-full" style="background:{{ $couleur }};width:{{ $pct }}%"></div>
        </div>
    </div>
    @endforeach
    <div class="rounded-2xl border p-3 col-span-2 sm:col-span-1" style="border-color:var(--c-border)">
        <p class="text-xs font-semibold text-muted">{{ __('Visionnage total') }}</p>
        <p class="text-lg font-bold" data-visionnage-total>{{ $nb($g['total_minutes']) }} <span class="text-xs font-normal text-muted">{{ __('min') }}</span></p>
    </div>
</div>
