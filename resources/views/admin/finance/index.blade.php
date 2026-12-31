@extends('layouts.app')
@section('title','Finances')
@section('content')
<div class="max-w-6xl mx-auto px-4 py-6">
    <div class="flex items-center justify-between gap-3 mb-6 flex-wrap">
        <h1 class="text-2xl font-bold"><x-icon name="wallet" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> Finances & Transactions</h1>
        <a href="{{ route('admin.comptabilite.index') }}" class="btn-ghost text-sm"><x-icon name="receipt" class="w-4 h-4" /> {{ __('Comptabilité complète') }}</a>
    </div>
    @if(session('success'))<div class="mb-4 p-3 rounded-xl bg-green-50 text-green-800 text-sm">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="mb-4 p-3 rounded-xl bg-red-50 text-red-800 text-sm">{{ session('error') }}</div>@endif
    <div class="grid grid-cols-2 md:grid-cols-4 gap-4 mb-4">
        <div class="card card-body text-center"><p class="text-2xl font-bold text-primary">{{ number_format($stats['topups_month'],0,',',' ') }}</p><p class="text-xs text-muted">{{ __('XOF rechargés ce mois') }}<br>({{ number_format($stats['topups_today'],0,',',' ') }} {{ __('aujourd\'hui)') }}</p></div>
        <div class="card card-body text-center"><p class="text-2xl font-bold text-green-600">{{ number_format($stats['commission_month'],0,',',' ') }}</p><p class="text-xs text-muted">{{ __('XOF de commissions ce mois') }}<br>({{ number_format($stats['commission_today'],0,',',' ') }} {{ __('aujourd\'hui)') }}</p></div>
        <div class="card card-body text-center"><p class="text-2xl font-bold">{{ number_format($stats['total_balance_held'],0,',',' ') }}</p><p class="text-xs font-bold text-amber-700" data-dotation-detenue>🎁 {{ __('Dotation') }} : {{ number_format($stats['dotation_held'],0,',',' ') }}</p><p class="text-xs text-muted">{{ __('XOF d\'argent des membres') }}<br>({{ number_format($stats['active_wallets'],0,',',' ') }} {{ __('portefeuilles non vides)') }}</p></div>
        <div class="card card-body text-center"><p class="text-2xl font-bold {{ $stats['pending_withdrawals_total'] > 0 ? 'text-amber-600' : '' }}">{{ number_format($stats['pending_withdrawals_total'],0,',',' ') }}</p><p class="text-xs text-muted">{{ __('XOF de retraits à envoyer') }}<br>({{ number_format($stats['withdrawn_month'],0,',',' ') }} {{ __('versés ce mois)') }}</p></div>
    </div>
    <div class="card card-body mb-6" style="border-left:4px solid {{ $integrity['ok'] ? '#16a34a' : '#dc2626' }}">
        @if($integrity['ok'])
            <p class="text-sm"><x-icon name="check-circle" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" style="color:#16a34a" /> <b>{{ __('Comptes cohérents') }}</b> {{ __(': la somme des soldes (') }}{{ number_format($integrity['held'],0,',',' ') }} {{ __('XOF) correspond aux crédits (') }}{{ number_format($integrity['credits'],0,',',' ') }}{{ __(') moins les débits (') }}{{ number_format($integrity['debits'],0,',',' ') }}{{ __(') enregistrés.') }}</p>
        @else
            <p class="text-sm" style="color:#b91c1c"><x-icon name="alert" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> <b>{{ __('Écart de') }} {{ number_format($integrity['gap'],2,',',' ') }} XOF</b> {{ __('entre la somme des soldes (') }}{{ number_format($integrity['held'],2,',',' ') }}{{ __(') et les transactions enregistrées (crédits') }} {{ number_format($integrity['credits'],2,',',' ') }} {{ __('− débits') }} {{ number_format($integrity['debits'],2,',',' ') }}{{ __('). Vérifiez les portefeuilles ci-dessous avant tout versement.') }}</p>
            @if($integrity['wallets']->count())
            <table class="w-full text-xs mt-2"><thead><tr class="text-muted text-left"><th class="p-1">{{ __('Membre') }}</th><th class="p-1 text-right">{{ __('Solde') }}</th><th class="p-1 text-right">{{ __('Selon les transactions') }}</th><th class="p-1 text-right">{{ __('Écart') }}</th></tr></thead><tbody>
                @foreach($integrity['wallets'] as $w)<tr class="border-t" style="border-color:var(--c-border)"><td class="p-1">{{ $w->user?->full_name ?? 'Membre #'.$w->user_id }}</td><td class="p-1 text-right">{{ number_format($w->balance,2,',',' ') }}</td><td class="p-1 text-right">{{ number_format($w->net,2,',',' ') }}</td><td class="p-1 text-right font-bold">{{ number_format($w->gap,2,',',' ') }}</td></tr>@endforeach
            </tbody></table>
            @endif
        @endif
    </div>
    <div class="card card-body mb-6">
        <h3 class="font-bold mb-1">{{ __('Taux de commission et retraits') }}</h3>
        <p class="text-xs text-muted mb-3">{{ __('« Part d\'Attasa » = pourcentage gardé par la plateforme sur chaque paiement entre membres ; le reste est') }} <b>{{ __('crédité immédiatement') }}</b> {{ __('au bénéficiaire (créateur, vendeur de billets, page…). Les changements s\'appliquent aux opérations suivantes, sans redéploiement.') }}</p>
        <form method="POST" action="{{ route('admin.finance.rates') }}" class="grid grid-cols-2 md:grid-cols-4 gap-3 items-end">
            @csrf
            @foreach(\App\Services\FinanceRates::COMMISSIONS as $k => [$label])
            <label class="text-xs text-muted">{{ $label }} (%)<input type="number" step="any" min="0" max="60" name="{{ $k }}" value="{{ old($k, $rates[$k]) }}" class="input-field w-full"></label>
            @endforeach
            <label class="text-xs text-muted">{{ __('Pourboires — part d\'Attasa (%)') }}<input type="number" step="any" min="0" max="60" name="tip" value="{{ old('tip', $rates['tip']) }}" class="input-field w-full"></label>
            <label class="text-xs text-muted">{{ __('Frais de retrait (%)') }}<input type="number" step="any" min="0" max="20" name="withdrawal_fee" value="{{ old('withdrawal_fee', $rates['withdrawal_fee']) }}" class="input-field w-full"></label>
            <label class="text-xs text-muted">{{ __('Retrait minimum (XOF)') }}<input type="number" step="1" min="100" name="withdrawal_min" value="{{ old('withdrawal_min', $rates['withdrawal_min']) }}" class="input-field w-full"></label>
            <label class="text-xs text-muted">{{ __('Retrait : plafond par demande (XOF)') }}<input type="number" step="1" min="1000" name="withdrawal_max" value="{{ old('withdrawal_max', $rates['withdrawal_max']) }}" class="input-field w-full"></label>
            <label class="text-xs text-muted">{{ __('Retrait : plafond sur 24 h (XOF)') }}<input type="number" step="1" min="1000" name="withdrawal_daily_max" value="{{ old('withdrawal_daily_max', $rates['withdrawal_daily_max']) }}" class="input-field w-full"></label>
            <label class="text-xs text-muted">{{ __('Retrait : demandes max sur 24 h') }}<input type="number" min="1" max="50" name="withdrawal_daily_count" value="{{ old('withdrawal_daily_count', $rates['withdrawal_daily_count']) }}" class="input-field w-full"></label>
            <label class="text-xs text-muted">{{ __('Retrait : envoi automatique jusqu\'à (XOF, au-delà = contrôle admin)') }}<input type="number" step="1" min="0" name="withdrawal_auto_max" value="{{ old('withdrawal_auto_max', $rates['withdrawal_auto_max']) }}" class="input-field w-full"></label>
            <label class="text-xs text-muted">{{ __('Retrait : ancienneté minimale du compte (heures, 0 = aucune)') }}<input type="number" min="0" max="720" name="withdrawal_new_account_hours" value="{{ old('withdrawal_new_account_hours', $rates['withdrawal_new_account_hours']) }}" class="input-field w-full"></label>
            <label class="text-xs text-muted">{{ __('Retrait : blocage des recharges récentes (heures, 0 = aucun)') }}<input type="number" min="0" max="240" name="withdrawal_topup_hold_hours" value="{{ old('withdrawal_topup_hold_hours', $rates['withdrawal_topup_hold_hours']) }}" class="input-field w-full"></label>
            <label class="text-xs text-muted">{{ __('Boost : budget minimum (XOF)') }}<input type="number" step="1" min="10" name="boost_min" value="{{ old('boost_min', $rates['boost_min']) }}" class="input-field w-full"></label>
            <label class="text-xs text-muted">{{ __('Pub : prix pour 1000 affichages (XOF)') }}<input type="number" step="any" min="50" name="ads_cpm" value="{{ old('ads_cpm', $rates['ads_cpm']) }}" class="input-field w-full"></label>
            <label class="text-xs text-muted">{{ __('Pub : prix par clic (XOF)') }}<input type="number" step="any" min="1" name="ads_cpc" value="{{ old('ads_cpc', $rates['ads_cpc']) }}" class="input-field w-full"></label>
            <label class="text-xs text-muted">{{ __('Campagne : budget minimum (XOF)') }}<input type="number" step="1" min="100" name="ads_min_budget" value="{{ old('ads_min_budget', $rates['ads_min_budget']) }}" class="input-field w-full"></label>
            <label class="text-xs text-muted">{{ __('Marketplace sécurisé — part d\'Attasa (%)') }}<input type="number" step="any" min="0" max="60" name="marketplace_fee" value="{{ old('marketplace_fee', $rates['marketplace_fee']) }}" class="input-field w-full"></label>
            <label class="text-xs text-muted">{{ __('Marketplace sécurisé — commission minimum (XOF)') }}<input type="number" step="1" min="0" name="marketplace_min_fee" value="{{ old('marketplace_min_fee', $rates['marketplace_min_fee']) }}" class="input-field w-full"></label>
            <label class="text-xs text-muted">{{ __('Marketplace sécurisé — libération auto après remise (heures)') }}<input type="number" step="1" min="24" max="720" name="marketplace_release_hours" value="{{ old('marketplace_release_hours', $rates['marketplace_release_hours']) }}" class="input-field w-full"></label>
            <label class="text-xs text-muted">{{ __('Créateurs : gain pour 1000 vues (XOF)') }}<input type="number" step="any" min="0" name="creator_rate_1000_views" value="{{ old('creator_rate_1000_views', $rates['creator_rate_1000_views']) }}" class="input-field w-full"></label>
            <label class="text-xs text-muted">{{ __('Créateurs : gain par abonné (XOF)') }}<input type="number" step="any" min="0" name="creator_rate_follower" value="{{ old('creator_rate_follower', $rates['creator_rate_follower']) }}" class="input-field w-full"></label>
            <label class="text-xs text-muted">{{ __('Créateurs : abonnés minimum pour être payé') }}<input type="number" step="1" min="1" name="creator_follower_min" value="{{ old('creator_follower_min', $rates['creator_follower_min']) }}" class="input-field w-full"></label>
            <label class="text-xs text-muted">{{ __('Créateurs : minutes de visionnage minimum') }}<input type="number" step="1" min="0" name="creator_watch_minutes" value="{{ old('creator_watch_minutes', $rates['creator_watch_minutes']) }}" class="input-field w-full"></label>
            <p class="text-xs text-muted col-span-2 md:col-span-4 -mt-1">{{ __('Rémunération par abonné : chaque abonné vaut le montant ci-dessus. Le créateur voit ce montant en virtuel ; quand il atteint LES DEUX seuils (abonnés et minutes regardées par des membres), il en demande le versement, que vous validez plus bas. Un abonné n\'est jamais payé deux fois.') }} <a class="underline" href="{{ route('admin.settings.index') }}#cfg-creators">{{ __('Aussi dans Paramètres → Programme créateur') }}</a></p>
            <label class="text-xs text-muted col-span-2 flex items-center gap-2"><input type="hidden" name="boost_auto" value="0"><input type="checkbox" name="boost_auto" value="1" @checked(old('boost_auto', $rates['boost_auto']))> {{ __('Les boosts démarrent seuls quand les contrôles automatiques passent') }}</label>
            <button class="btn btn-primary">{{ __('Enregistrer les taux') }}</button>
        </form>
        @if($errors->any())<p class="text-sm text-red-600 mt-2">{{ $errors->first() }}</p>@endif
    </div>
    <div class="card card-body mb-6">
        <h3 class="font-bold mb-1">{{ __('Trésorerie (repères)') }}</h3>
        <p class="text-xs text-muted mb-3">{{ __('L\'argent des recharges arrive sur le compte marchand de chaque prestataire de paiement (') }}<a href="{{ route('admin.payment-providers.index') }}" class="text-accent hover:underline">{{ __('Passerelles de paiement') }}</a>{{ __(') ; les soldes des membres sont ce que vous leur devez.') }}</p>
        <div class="grid grid-cols-2 md:grid-cols-4 gap-3 text-center">
            <div><p class="text-xl font-bold">{{ number_format($stats['topups_total'],0,',',' ') }}</p><p class="text-xs text-muted">{{ __('XOF rechargés (confirmés)') }}</p></div>
            <div><p class="text-xl font-bold">{{ number_format($stats['total_balance_held'],0,',',' ') }}</p><p class="text-xs text-muted">{{ __('XOF d\'argent des membres (portefeuilles)') }}</p><p class="text-xs font-bold text-amber-700">🎁 {{ __('Dotation') }} : {{ number_format($stats['dotation_held'],0,',',' ') }} XOF</p></div>
            <div><p class="text-xl font-bold text-primary">{{ number_format($stats['pending_withdrawals_total'],0,',',' ') }}</p><p class="text-xs text-muted">{{ __('XOF de retraits à envoyer') }}</p></div>
            <div><p class="text-xl font-bold">{{ number_format($stats['withdrawn_total'],0,',',' ') }}</p><p class="text-xs text-muted">{{ __('XOF déjà versés aux membres') }}</p></div>
            <div><p class="text-xl font-bold">{{ number_format($stats['marketplace_escrow'],0,',',' ') }}</p><p class="text-xs text-muted">{{ __('XOF en séquestre (ventes sécurisées) —') }} <a class="text-primary" href="{{ route('admin.marketplace-orders.index') }}">{{ __('voir') }}</a></p></div>
        </div>
    </div>
    <div class="card card-body mb-6">
        <h3 class="font-bold mb-1">{{ __('Commissions d\'Attasa') }}</h3>
        <p class="text-xs text-muted mb-3">{{ __('Part gardée par la plateforme sur chaque cadeau, pourboire, étoile, abonnement de page et billet (le reste est crédité au bénéficiaire),') }} <b>{{ __('ainsi que les frais de boostage et de publicité') }}</b>{{ __(', qui lui reviennent en entier.') }}</p>
        <div class="grid grid-cols-3 gap-3 mb-4 text-center">
            <div><p class="text-xl font-bold text-green-600">{{ number_format($stats['commission_today'],0,',',' ') }}</p><p class="text-xs text-muted">{{ __('XOF aujourd\'hui') }}</p></div>
            <div><p class="text-xl font-bold text-primary">{{ number_format($stats['commission_month'],0,',',' ') }}</p><p class="text-xs text-muted">{{ __('XOF ce mois') }}</p></div>
            <div><p class="text-xl font-bold">{{ number_format($stats['commission_total'],0,',',' ') }}</p><p class="text-xs text-muted">{{ __('XOF depuis le début') }}</p></div>
        </div>
        <table class="w-full text-sm">
            <thead><tr class="border-b text-muted" style="border-color:var(--c-border)"><th class="text-left p-2">{{ __('Source (ce mois)') }}</th><th class="text-right p-2">{{ __('Opérations') }}</th><th class="text-right p-2">{{ __('Payé par les membres') }}</th><th class="text-right p-2">{{ __('Versé aux créateurs') }}</th><th class="text-right p-2">{{ __('Commission') }}</th></tr></thead>
            <tbody>
            @forelse($commissions_by_source as $c)
                <tr class="border-b" style="border-color:var(--c-border)"><td class="p-2">{{ \App\Models\PlatformRevenue::SOURCES[$c->source] ?? $c->source }}</td><td class="p-2 text-right">{{ $c->n }}</td><td class="p-2 text-right">{{ number_format($c->gross,0,',',' ') }}</td><td class="p-2 text-right">{{ number_format($c->payee,0,',',' ') }}</td><td class="p-2 text-right font-bold">{{ number_format($c->commission,0,',',' ') }}</td></tr>
            @empty
                <tr><td colspan="5" class="p-4 text-center text-muted">{{ __('Aucune commission ce mois-ci.') }}</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    {{-- Boosts et publicités : le détail de l'argent, du budget retenu jusqu'à la recette --}}
    <div class="card card-body mb-6">
        <h3 class="font-bold mb-1">{{ __('Boosts et publicités') }}</h3>
        <p class="text-xs text-muted mb-3">
            {{ __('Le budget d\'un boost est retenu sur le portefeuille de l\'annonceur au moment du lancement (référence') }} <code>{{ __('ADHOLD-B…') }}</code>{{ __('),
            puis consommé au fil des affichages. Ce qui est consommé devient une recette de la plateforme ; ce qui ne l\'est pas
            est rendu à la fin (référence') }} <code>{{ __('ADREFUND-B…') }}</code>{{ __('). Recherchez ces références dans les transactions ci-dessous
            pour retrouver chaque paiement.') }}
        </p>
        <div class="grid grid-cols-2 md:grid-cols-5 gap-3 text-center">
            <div><p class="text-xl font-bold text-green-600">{{ number_format($stats['ads_today'],0,',',' ') }}</p><p class="text-xs text-muted">{{ __('XOF encaissés aujourd\'hui') }}</p></div>
            <div><p class="text-xl font-bold text-primary">{{ number_format($stats['ads_month'],0,',',' ') }}</p><p class="text-xs text-muted">{{ __('XOF ce mois') }}</p></div>
            <div><p class="text-xl font-bold">{{ number_format($stats['ads_total'],0,',',' ') }}</p><p class="text-xs text-muted">{{ __('XOF depuis le début') }}</p></div>
            <div><p class="text-xl font-bold">{{ number_format($stats['ads_running'],0,',',' ') }}</p><p class="text-xs text-muted">{{ __('XOF consommés, pas encore inscrits') }}</p></div>
            <div><p class="text-xl font-bold">{{ number_format($stats['ads_held'],0,',',' ') }}</p><p class="text-xs text-muted">XOF retenus sur {{ $stats['ads_en_cours'] }} boost{{ $stats['ads_en_cours'] > 1 ? 's' : '' }} ou campagne{{ $stats['ads_en_cours'] > 1 ? 's' : '' }} en cours</p></div>
        </div>
        <p class="text-xs text-muted mt-3">{{ __('Remboursés aux annonceurs ce mois :') }} <b>{{ number_format($stats['ads_refunded_month'],0,',',' ') }} XOF</b>. <a href="{{ route('admin.ads.index') }}" class="text-primary hover:underline">{{ __('Voir les boosts et campagnes') }}</a></p>
    </div>

    <div class="card card-body mb-6">
        <h3 class="font-bold mb-1">{{ __('Offrir des crédits à un membre') }}</h3>
        <p class="text-xs text-muted mb-3">{{ __('Pour une promotion, un geste commercial ou pour tester les cadeaux de live. Le montant est ajouté au portefeuille du membre, compté comme dépense de la plateforme et tracé dans le journal d\'audit.') }}</p>
        <form method="POST" action="{{ route('admin.finance.grant') }}" class="grid grid-cols-1 md:grid-cols-4 gap-2" onsubmit="return confirm('Offrir ce montant à ce membre ? L\'opération sera définitive et tracée.')">@csrf
            <input name="member" class="input-field" placeholder="E-mail, @identifiant, téléphone ou n°" value="{{ old('member') }}" required>
            <input name="amount" type="number" min="10" max="100000" class="input-field" placeholder="{{ __('Montant (XOF)') }}" value="{{ old('amount') }}" required>
            <input name="reason" class="input-field" placeholder="{{ __('Motif (ex. test des cadeaux)') }}" value="{{ old('reason') }}" required>
            <button class="btn-primary">{{ __('Offrir') }}</button>
        </form>
        @error('member')<p class="text-sm text-red-600 mt-2">{{ $message }}</p>@enderror
    </div>
    <div class="card overflow-x-auto mb-6" id="abonnes">
        <h3 class="font-bold mb-1">{{ __('Gains d\'abonnés à valider') }} ({{ $follower_requests->count() }})</h3>
        <p class="text-xs text-muted mb-4">{{ __('Les créateurs qui ont atteint les deux conditions demandent leur argent ici. « Valider » l\'ajoute à leur portefeuille ; « Refuser » ne verse rien.') }}</p>
        <table class="w-full text-sm">
            <thead><tr class="border-b text-muted" style="border-color:var(--c-border)"><th class="text-left p-3">{{ __('Membre') }}</th><th class="text-left p-3">{{ __('Montant') }}</th><th class="text-left p-3">{{ __('Audience') }}</th><th class="p-3">{{ __('Actions') }}</th></tr></thead>
            <tbody>
            @forelse($follower_requests as $d)
                @php $now = $follower_now[$d->id]; @endphp
                <tr class="border-b" style="border-color:var(--c-border)">
                    <td class="p-3">{{ $d->user->full_name ?? '—' }}<br><span class="text-xs text-muted">{{ $d->created_at->format('d/m/Y H:i') }}</span></td>
                    <td class="p-3"><b>{{ number_format($d->amount, 0, ',', ' ') }} XOF</b><br><span class="text-xs text-muted">{{ number_format($d->followers, 0, ',', ' ') }} × {{ number_format($d->rate, 0, ',', ' ') }} XOF</span></td>
                    <td class="p-3 text-xs">@if($now)<div>{{ __('Abonnés actuels') }} : {{ number_format($now['followers'], 0, ',', ' ') }}</div><div>{{ __('Visionnage éligible') }} : {{ number_format($now['minutes'], 0, ',', ' ') }} {{ __('min') }}</div><div class="text-muted">{{ __('Visionnage total') }} : {{ number_format($now['total_minutes'], 0, ',', ' ') }} {{ __('min') }}</div>@endif</td>
                    <td class="p-3">
                        <form method="POST" action="{{ route('admin.finance.followers.approve', $d) }}" class="mb-2" onsubmit="return confirm(@js(__('Ajouter ce montant au portefeuille du membre ?')))">@csrf<button class="btn-primary text-xs px-3">{{ __('Valider') }}</button></form>
                        <form method="POST" action="{{ route('admin.finance.followers.reject', $d) }}" class="flex gap-1">@csrf<input name="reason" required maxlength="500" class="input-field text-xs" placeholder="{{ __('Motif du refus') }}"><button class="btn-secondary text-xs px-3">{{ __('Refuser') }}</button></form>
                    </td>
                </tr>
            @empty
                <tr><td colspan="4" class="p-4 text-center text-muted">{{ __('Aucune demande en attente.') }}</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="card overflow-x-auto mb-6" id="retraits">
        <h3 class="font-bold mb-1">Retraits à traiter ({{ $pending_withdrawals->count() }})</h3>
        <p class="text-xs mb-4 {{ $payout_auto ? 'text-green-700' : 'text-amber-700' }}">
            @if($payout_auto) <x-icon name="check-circle" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Envoi automatique Mobile Money actif (prestataires activés dans') }} <a href="{{ route('admin.payment-providers.index') }}" class="underline">{{ __('Passerelles de paiement') }}</a>) : les retraits partent seuls ; ne restent ici que ceux qui demandent votre attention.
            @else <x-icon name="alert" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Envoi automatique inactif : envoyez l\'argent vous-même puis cliquez « Payé ». Pour l\'activer, activez un prestataire qui envoie de l\'argent (FedaPay, CinetPay, PayDunya) dans') }} <a href="{{ route('admin.payment-providers.index') }}" class="underline">{{ __('Passerelles de paiement') }}</a> et approvisionnez son solde.
            @endif
        </p>
        <table class="w-full text-sm">
            <thead><tr class="border-b text-muted" style="border-color:var(--c-border)"><th class="text-left p-3">{{ __('Membre') }}</th><th class="text-left p-3">{{ __('Montant net') }}</th><th class="text-left p-3">{{ __('Destination') }}</th><th class="text-left p-3">{{ __('Date') }}</th><th class="p-3">{{ __('Actions') }}</th></tr></thead>
            <tbody>
            @forelse($pending_withdrawals as $w)
                <tr class="border-b" style="border-color:var(--c-border)">
                    <td class="p-3">{{ $w->user->full_name ?? '—' }}<br><span class="text-xs text-muted">{{ $w->reference }}</span></td>
                    <td class="p-3 font-bold">{{ number_format($w->net_amount,0,',',' ') }} {{ $w->currency }}</td>
                    <td class="p-3 text-xs">@foreach((array) $w->destination as $k=>$v)@if(is_scalar($v))<div>{{ $k }} : {{ $v }}</div>@endif @endforeach @if($w->status==='pending' && $w->paymentMethod?->account_number)<div class="font-semibold">compte : {{ $w->paymentMethod->account_number }}</div>@endif</td>
                    <td class="p-3 text-muted">{{ $w->created_at->format('d/m/Y H:i') }}</td>
                    <td class="p-3">
                        @if($w->status === 'processing')
                            <span class="badge">{{ __('⏳ Envoi en cours chez l\'opérateur') }}</span>
                            <p class="text-xs text-muted mt-1">{{ \App\Services\Payments\ProviderCatalog::label($w->payout_provider ?: 'cinetpay') }} · réf. {{ $w->payout_reference ?: '—' }} · mise à jour automatique.</p>
                        @else
                        @if($w->payout_error)<p class="text-xs text-red-600 mb-2"><x-icon name="alert" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> Envoi automatique impossible : {{ $w->payout_error }}</p>@endif
                        @if($payout_auto)<form method="POST" action="{{ route('admin.finance.withdrawals.retry', $w) }}" class="mb-2">@csrf<button class="btn-secondary text-xs px-3">{{ ($w->amount > config('monetization.withdrawal.auto_max') && config('monetization.withdrawal.auto_max') > 0) ? '✔ Contrôlé : envoyer maintenant' : '↻ Réessayer l\'envoi automatique' }}</button></form>@endif
                        <form method="POST" action="{{ route('admin.finance.withdrawals.pay', $w) }}" class="flex gap-2 mb-2" onsubmit="return confirm('Confirmer que {{ number_format($w->net_amount,0,',',' ') }} {{ $w->currency }} ont bien été envoyés à ce membre ?')">@csrf
                            <input name="payout_reference" class="input-field text-xs" placeholder="{{ __('Réf. du versement') }}"><button class="btn-primary text-xs px-3">{{ __('Payé') }}</button></form>
                        <form method="POST" action="{{ route('admin.finance.withdrawals.reject', $w) }}" class="flex gap-2" onsubmit="return confirm('Refuser ce retrait ? Le membre sera remboursé intégralement.')">@csrf
                            <input name="reason" class="input-field text-xs" placeholder="{{ __('Motif du refus') }}" required><button class="btn-secondary text-xs px-3">{{ __('Refuser') }}</button></form>
                        @endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="5" class="p-6 text-center text-muted">{{ __('Aucun retrait en attente.') }}</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    <div class="card overflow-x-auto mb-6">
        <h3 class="font-bold mb-4">{{ __('Retraits traités récemment') }}</h3>
        <table class="w-full text-sm"><thead><tr class="border-b text-muted" style="border-color:var(--c-border)"><th class="text-left p-2">{{ __('Membre') }}</th><th class="text-left p-2">{{ __('Net') }}</th><th class="text-left p-2">{{ __('Résultat') }}</th><th class="text-left p-2">{{ __('Traité par') }}</th><th class="text-left p-2">{{ __('Date') }}</th></tr></thead><tbody>
        @php $wl = ['paid' => [__('Payé'), 'bg-green-100 text-green-800'], 'rejected' => [__('Refusé'), 'bg-red-100 text-red-800'], 'failed' => [__('Échoué'), 'bg-red-100 text-red-800'], 'cancelled' => [__('Annulé'), 'bg-surface text-muted']]; @endphp
        @forelse($processed_withdrawals as $w)
            <tr class="border-b" style="border-color:var(--c-border)"><td class="p-2">{{ $w->user->full_name ?? '—' }}<br><span class="text-xs text-muted">{{ $w->reference }}</span></td><td class="p-2 font-bold">{{ number_format($w->net_amount,0,',',' ') }} {{ $w->currency }}</td>
                <td class="p-2"><span class="px-2 py-0.5 text-xs rounded-full {{ $wl[$w->status][1] ?? 'bg-surface text-muted' }}">{{ $wl[$w->status][0] ?? $w->status }}</span>@if($w->rejection_reason)<div class="text-xs text-muted mt-1">« {{ $w->rejection_reason }} »</div>@endif @if($w->payout_reference)<div class="text-xs text-muted">Réf. {{ $w->payout_reference }}</div>@endif</td>
                <td class="p-2 text-muted">{{ $w->reviewer?->full_name ?? 'Automatique' }}</td><td class="p-2 text-muted">{{ ($w->reviewed_at ?? $w->updated_at)?->format('d/m/Y H:i') }}</td></tr>
        @empty
            <tr><td colspan="5" class="p-4 text-center text-muted">{{ __('Aucun retrait traité.') }}</td></tr>
        @endforelse
        </tbody></table>
    </div>
    <div class="card overflow-x-auto mb-6">
        <h3 class="font-bold mb-4">{{ __('Recharges récentes') }}</h3>
        @php $pl = ['succeeded' => [__('Confirmée'), 'bg-green-100 text-green-800'], 'pending' => [__('En attente'), 'bg-amber-100 text-amber-800'], 'failed' => [__('Échouée'), 'bg-red-100 text-red-800']]; @endphp
        <table class="w-full text-sm"><tbody>
        @forelse($recent_payments as $p)
            <tr class="border-b" style="border-color:var(--c-border)"><td class="p-2">{{ $p->user->full_name ?? '—' }}</td><td class="p-2">{{ number_format($p->amount,0,',',' ') }} {{ $p->currency }}</td><td class="p-2"><span class="px-2 py-0.5 text-xs rounded-full {{ $pl[$p->status][1] ?? 'bg-surface text-muted' }}">{{ $pl[$p->status][0] ?? $p->status }}</span></td><td class="p-2 text-muted">{{ $p->reference }}</td><td class="p-2 text-muted">{{ $p->created_at->format('d/m/Y H:i') }}</td></tr>
        @empty
            <tr><td class="p-4 text-center text-muted">{{ __('Aucune recharge.') }}</td></tr>
        @endforelse
        </tbody></table>
    </div>
    <div class="card overflow-x-auto" id="transactions">
        <h3 class="font-bold mb-3">{{ __('Transactions des portefeuilles') }}</h3>
        <form method="GET" action="{{ route('admin.finance.index') }}#transactions" class="flex flex-wrap gap-2 mb-4">
            <input type="search" name="q" value="{{ request('q') }}" placeholder="{{ __('Membre, description ou référence') }}" class="input-field w-60">
            <select name="type" class="input-field w-36"><option value="">{{ __('Crédits et débits') }}</option><option value="credit" @selected(request('type')==='credit')>{{ __('Crédits') }}</option><option value="debit" @selected(request('type')==='debit')>{{ __('Débits') }}</option></select>
            <input type="date" name="from" value="{{ request('from') }}" class="input-field"><input type="date" name="to" value="{{ request('to') }}" class="input-field">
            <button class="btn-primary">{{ __('Filtrer') }}</button>
            <a href="{{ route('admin.finance.transactions', request()->query()) }}" class="btn-ghost"><x-icon name="download" class="inline-block w-[1em] h-[1em] align-[-0.15em]" /> {{ __('Exporter (CSV)') }}</a>
        </form>
        <table class="w-full text-sm">
            <thead><tr class="border-b text-muted" style="border-color:var(--c-border)">
                <th class="text-left p-3">{{ __('Membre') }}</th><th class="text-left p-3">{{ __('Type') }}</th><th class="text-left p-3">{{ __('Montant') }}</th><th class="text-left p-3">{{ __('Description') }}</th><th class="text-left p-3">{{ __('Date') }}</th>
            </tr></thead>
            <tbody>
                @forelse($recent_transactions as $tx)
                <tr class="border-b hover:bg-surface" style="border-color:var(--c-border)">
                    <td class="p-3">{{ $tx->wallet->user->full_name ?? '—' }}</td>
                    <td class="p-3"><span class="px-2 py-0.5 text-xs rounded-full {{ $tx->type==='credit'?'bg-green-100 text-green-800':'bg-red-100 text-red-800' }}">{{ $tx->type==='credit' ? 'Crédit' : 'Débit' }}</span></td>
                    <td class="p-3 font-bold {{ $tx->type==='credit'?'text-green-600':'text-red-600' }}">{{ $tx->type==='credit'?'+':'-' }}{{ number_format($tx->amount,0,',',' ') }} XOF</td>
                    <td class="p-3 text-muted">{{ $tx->description }}<br>@include('wallet._mouvement-dotation')</td>
                    <td class="p-3 text-muted">{{ $tx->created_at->format('d/m/Y H:i') }}</td>
                </tr>
                @empty
                <tr><td colspan="5" class="p-6 text-center text-muted">{{ __('Aucune transaction.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="mt-4">{{ $recent_transactions->links() }}</div>
</div>
@endsection
