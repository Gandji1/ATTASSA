@extends('layouts.app')
@section('title','Comptabilité')
@section('content')
@php $xof = fn ($v) => number_format((float) $v, 0, ',', ' '); @endphp
<div class="max-w-6xl mx-auto px-4 py-6">
    <div class="flex items-start justify-between gap-3 mb-1 flex-wrap">
        <h1 class="text-2xl font-bold"><x-icon name="receipt" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Comptabilité') }}</h1>
        <div class="flex items-center gap-2">
            <a href="{{ route('admin.comptabilite.export', ['periode' => $periode]) }}" class="btn-ghost text-sm"><x-icon name="download" class="w-4 h-4" /> {{ __('Exporter en CSV') }}</a>
            <a href="{{ route('admin.finance.index') }}" class="btn-ghost text-sm"><x-icon name="wallet" class="w-4 h-4" /> {{ __('Finances') }}</a>
        </div>
    </div>
    <p class="text-sm text-muted mb-4">
        {{ __('Tout ce qu\'un membre dépense sur Attasa est inscrit ici : cadeaux de live, pourboires, étoiles, abonnements de pages,
        billets, ventes du Marketplace, transferts,') }} <b>{{ __('boosts et campagnes publicitaires') }}</b> {{ __('et frais de retrait.
        Chaque ligne dit ce que le membre a payé, ce qui a été reversé à un bénéficiaire et ce que la plateforme garde.') }}
    </p>

    {{-- Période --}}
    <div class="flex flex-wrap gap-2 mb-5">
        @foreach($periodes as $cle => $p)
        <a href="{{ route('admin.comptabilite.index', ['periode' => $cle]) }}"
           class="px-3 py-1.5 rounded-full text-sm border {{ $periode === $cle ? 'bg-primary text-white border-transparent' : '' }}"
           @if($periode !== $cle) style="border-color:var(--c-border)" @endif>{{ $p['libelle'] }}</a>
        @endforeach
    </div>

    {{-- Résultat de la période --}}
    <div class="grid grid-cols-2 md:grid-cols-5 gap-3 mb-6">
        <div class="card card-body text-center"><p class="text-xl font-bold">{{ $xof($totaux['paye_par_les_membres']) }}</p><p class="text-xs text-muted">{{ __('XOF payés par les membres') }}</p></div>
        <div class="card card-body text-center"><p class="text-xl font-bold">{{ $xof($totaux['reverse_aux_membres']) }}</p><p class="text-xs text-muted">{{ __('XOF reversés aux membres') }}</p></div>
        <div class="card card-body text-center"><p class="text-xl font-bold text-green-600">{{ $xof($totaux['recettes']) }}</p><p class="text-xs text-muted">{{ __('XOF de recettes') }}</p></div>
        <div class="card card-body text-center"><p class="text-xl font-bold" style="color:#b91c1c">− {{ $xof($totaux['charges']) }}</p><p class="text-xs text-muted">{{ __('XOF de charges') }}</p></div>
        <div class="card card-body text-center"><p class="text-xl font-bold text-primary">{{ $xof($totaux['resultat']) }}</p><p class="text-xs text-muted">{{ __('XOF de résultat') }} {{ $libellePeriode }}</p></div>
    </div>

    {{-- La séparation : la caisse, ce qu'on doit, ce qui nous reste --}}
    <div class="card card-body mb-6">
        <h3 class="font-bold mb-1">{{ __('Ce qui appartient à Attasa, et ce qui ne lui appartient pas') }}</h3>
        <p class="text-xs text-muted mb-3">
            {{ __('Depuis le début, tous comptes confondus. Tout l\'argent est sur les mêmes comptes de paiement, mais une
            partie seulement est à la plateforme : le reste est l\'argent des membres, qu\'ils peuvent retirer à tout moment.') }}
        </p>
        <div class="grid sm:grid-cols-3 gap-3">
            <div class="p-3 rounded-xl bg-surface">
                <p class="text-xs text-muted">{{ __('Entré par les passerelles, moins les retraits payés') }}</p>
                <p class="text-lg font-bold">{{ $xof($disponible['caisse']) }} XOF</p>
                <p class="text-[11px] text-muted mt-1">{{ $xof($disponible['entre']) }} {{ __('encaissés −') }} {{ $xof($disponible['sorti']) }} {{ __('versés') }}</p>
            </div>
            <div class="p-3 rounded-xl bg-surface">
                <p class="text-xs text-muted">{{ __('Dû aux membres (à rendre ou à verser)') }}</p>
                <p class="text-lg font-bold" style="color:#b91c1c">− {{ $xof($disponible['du']) }} XOF</p>
                <p class="text-[11px] text-muted mt-1">{{ __('portefeuilles, séquestre, budgets non consommés, retraits en attente') }}</p>
            </div>
            <div class="p-3 rounded-xl" style="background:rgba(16,185,129,.08)">
                <p class="text-xs text-muted">{{ __('Disponible pour la plateforme') }}</p>
                <p class="text-lg font-bold {{ $disponible['a_nous'] >= 0 ? 'text-green-700' : '' }}" @if($disponible['a_nous'] < 0) style="color:#b91c1c" @endif>{{ $xof($disponible['a_nous']) }} XOF</p>
                <p class="text-[11px] text-muted mt-1">{{ __('ce qui reste une fois tout l\'argent des membres rendu') }}</p>
            </div>
        </div>
        @if($disponible['a_nous'] < 0)
        <p class="text-sm mt-3 p-3 rounded-xl" style="background:rgba(185,28,28,.08);color:#b91c1c">
            <b>{{ __('Attention :') }}</b> {{ __('la plateforme doit aux membres plus qu\'elle n\'a réellement encaissé par les passerelles.
            Trois causes possibles : des gains versés aux créateurs supérieurs aux recettes, des crédits offerts depuis
            l\'administration, ou des soldes créés sans passer par une passerelle de paiement. À regarder avant
            d\'accepter de gros retraits.') }}
        </p>
        @endif
        <p class="text-xs text-muted mt-3">
            {{ __('Gains cumulés depuis le début (recettes moins charges) :') }} <b>{{ $xof($disponible['gains']) }} XOF</b>{{ __('.
            C\'est le bénéfice comptable ; la case verte ci-dessus est l\'argent réellement disponible, qui en diffère
            tant que des membres n\'ont pas encore retiré leurs gains.') }}
        </p>
    </div>

    {{-- Produits par catégorie --}}
    <div class="card card-body mb-6">
        <h3 class="font-bold mb-1">{{ __('Recettes par catégorie') }}</h3>
        <p class="text-xs text-muted mb-3">{{ $totaux['ecritures'] }} écriture{{ $totaux['ecritures'] > 1 ? 's' : '' }} {{ $libellePeriode }}. Pour un boost, « payé » est le budget retenu au lancement, « gardé » ce qui a été consommé en affichages et « reversé » le reliquat rendu à l'annonceur.</p>
        <div class="overflow-x-auto">
        <table class="w-full text-sm">
            <thead><tr class="border-b text-muted" style="border-color:var(--c-border)">
                <th class="text-left p-2">{{ __('Catégorie') }}</th><th class="text-right p-2">{{ __('Opérations') }}</th>
                <th class="text-right p-2">{{ __('Payé par les membres') }}</th><th class="text-right p-2">{{ __('Reversé') }}</th><th class="text-right p-2">{{ __('Gardé par Attasa') }}</th>
            </tr></thead>
            <tbody>
            @forelse($produits as $l)
                <tr class="border-b" style="border-color:var(--c-border)">
                    <td class="p-2">{{ $l->libelle }}@if($l->depense)<span class="badge badge-muted ml-1">{{ __('charge') }}</span>@endif</td>
                    <td class="p-2 text-right">{{ $xof($l->operations) }}</td>
                    <td class="p-2 text-right">{{ $xof($l->paye) }}</td>
                    <td class="p-2 text-right">{{ $xof($l->reverse) }}</td>
                    <td class="p-2 text-right font-bold {{ $l->depense ? '' : 'text-green-600' }}" @if($l->depense) style="color:#b91c1c" @endif>{{ $l->depense ? '−' : '' }}{{ $xof($l->garde) }}</td>
                </tr>
            @empty
                <tr><td colspan="5" class="p-4 text-center text-muted">{{ __('Aucune opération sur cette période.') }}</td></tr>
            @endforelse
            </tbody>
        </table>
        </div>
    </div>

    {{-- Trésorerie --}}
    <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-6">
        <div class="card card-body">
            <h3 class="font-bold mb-1">{{ __('Trésorerie') }} {{ $libellePeriode }}</h3>
            <p class="text-xs text-muted mb-3">{{ __('Argent réellement entré par les passerelles de paiement et sorti vers les comptes Mobile Money.') }}</p>
            <div class="space-y-1.5 text-sm">
                <div class="flex justify-between"><span class="text-muted">{{ __('Recharges encaissées (') }}{{ $tresorerie['recharges_n'] }})</span><b class="text-green-600">+{{ $xof($tresorerie['recharges']) }}</b></div>
                <div class="flex justify-between"><span class="text-muted">{{ __('Retraits payés (') }}{{ $tresorerie['retraits_n'] }})</span><b style="color:#b91c1c">−{{ $xof($tresorerie['retraits']) }}</b></div>
                <div class="flex justify-between"><span class="text-muted">{{ __('dont frais gardés sur les retraits') }}</span><b>{{ $xof($tresorerie['retraits_frais']) }}</b></div>
                <div class="flex justify-between border-t pt-1.5 mt-1.5" style="border-color:var(--c-border)"><span class="font-semibold">{{ __('Solde des mouvements') }}</span><b>{{ $xof($tresorerie['recharges'] - $tresorerie['retraits']) }}</b></div>
            </div>
            @if($tresorerie['par_passerelle']->isNotEmpty())
            <div class="mt-3 pt-3 border-t text-xs" style="border-color:var(--c-border)">
                @foreach($tresorerie['par_passerelle'] as $p)
                <div class="flex justify-between py-0.5"><span class="text-muted">{{ ucfirst($p->provider ?: 'inconnue') }} ({{ $p->n }})</span><b>{{ $xof($p->total) }} XOF</b></div>
                @endforeach
            </div>
            @endif
        </div>

        <div class="card card-body">
            <h3 class="font-bold mb-1">{{ __('Argent détenu pour les membres') }}</h3>
            <p class="text-xs text-muted mb-3">{{ __('Ces sommes ne sont pas des recettes : la plateforme les garde en dépôt et devra les rendre ou les verser.') }}</p>
            <div class="space-y-1.5 text-sm">
                <div class="flex justify-between"><span class="text-muted">{{ __('Argent des membres (portefeuilles)') }}</span><b>{{ $xof($engagements['portefeuilles']) }}</b></div>
                <div class="flex justify-between text-amber-700"><span>🎁 {{ __('Dotation détenue (offerte par Attasa)') }}</span><b>{{ $xof($engagements['dotation']) }}</b></div>
                <div class="flex justify-between"><span class="text-muted">{{ __('Séquestre des ventes Marketplace') }}</span><b>{{ $xof($engagements['sequestre']) }}</b></div>

                <div class="flex justify-between"><span class="text-muted">{{ __('Retraits demandés, pas encore payés') }}</span><b>{{ $xof($engagements['retraits_en_attente']) }}</b></div>
                <div class="flex justify-between border-t pt-1.5 mt-1.5" style="border-color:var(--c-border)"><span class="font-semibold">{{ __('Total dû aux membres') }}</span><b>{{ $xof($disponible['du']) }}</b></div>
            </div>
            <p class="text-[11px] text-muted mt-3 pt-3 border-t" style="border-color:var(--c-border)">
                {{ __('Les budgets de boost n\'entrent pas dans ce total : ils sont encaissés dès le paiement, puisque le
                boost démarre aussitôt sans validation. Il reste') }} <b>{{ $xof($engagements['budgets_pub']) }} XOF</b>
                {{ __('non encore diffusés, qui seraient rendus à l\'annonceur si son boost était arrêté avant la fin.') }}
            </p>
        </div>
    </div>

    {{-- Contrôle de cohérence --}}
    <div class="card card-body mb-6">
        <h3 class="font-bold mb-1">{{ __('Contrôle des écritures') }}</h3>
        @if($controle['ecarts'] === 0)
        <p class="text-sm text-green-700">{{ __('Aucun écart : aucune écriture ne reverse ni ne garde plus que ce que le membre a payé.') }}</p>
        @else
        <p class="text-sm" style="color:#b91c1c">{{ $controle['ecarts'] }} écriture{{ $controle['ecarts'] > 1 ? 's' : '' }} reverse{{ $controle['ecarts'] > 1 ? 'nt' : '' }} ou garde{{ $controle['ecarts'] > 1 ? 'nt' : '' }} plus que ce qui a été payé. À signaler : c'est un bogue, pas une erreur de saisie.</p>
        <ul class="text-xs text-muted mt-2 space-y-0.5">
            @foreach($controle['exemples'] as $e)
            <li><code>{{ $e->reference }}</code> — payé {{ $xof($e->gross) }}, reversé {{ $xof($e->payee_amount) }}, gardé {{ $xof($e->commission) }}</li>
            @endforeach
        </ul>
        @endif
        <p class="text-xs text-muted mt-2">
            {{ __('Encore détenu, ni reversé ni consommé :') }} <b>{{ $xof($controle['en_attente']) }} XOF</b>
            {{ __('(ventes Marketplace encore en séquestre). Cette somme deviendra une recette
            à mesure qu\'elle est consommée, ou sera rendue au membre.') }}
        </p>
    </div>

    {{-- Journal --}}
    <div class="card card-body">
        <h3 class="font-bold mb-3">{{ __('Journal des écritures') }}</h3>
        <div class="overflow-x-auto">
        <table class="w-full text-sm">
            <thead><tr class="border-b text-muted" style="border-color:var(--c-border)">
                <th class="text-left p-2">{{ __('Date') }}</th><th class="text-left p-2">{{ __('Catégorie') }}</th><th class="text-left p-2">{{ __('Référence') }}</th>
                <th class="text-left p-2">{{ __('Payé par') }}</th><th class="text-right p-2">{{ __('Payé') }}</th><th class="text-right p-2">{{ __('Reversé') }}</th><th class="text-right p-2">{{ __('Gardé') }}</th>
            </tr></thead>
            <tbody>
            @forelse($journal as $l)
                <tr class="border-b" style="border-color:var(--c-border)">
                    <td class="p-2 whitespace-nowrap">{{ $l->created_at?->format('d/m/Y H:i') }}</td>
                    <td class="p-2">{{ $l->libelle }}</td>
                    <td class="p-2"><code class="text-xs">{{ $l->reference }}</code></td>
                    <td class="p-2">{{ $l->payer?->full_name ?? '—' }}</td>
                    <td class="p-2 text-right">{{ $xof($l->gross) }}</td>
                    <td class="p-2 text-right">{{ $xof($l->payee_amount) }}</td>
                    <td class="p-2 text-right font-bold">{{ $xof($l->commission) }}</td>
                </tr>
            @empty
                <tr><td colspan="7" class="p-4 text-center text-muted">{{ __('Aucune écriture sur cette période.') }}</td></tr>
            @endforelse
            </tbody>
        </table>
        </div>
        <div class="mt-3">{{ $journal->links() }}</div>
    </div>
</div>
@endsection
