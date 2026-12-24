@extends('layouts.app')
@section('title','Passerelles de paiement')
@section('content')
<div class="max-w-5xl mx-auto px-4 py-6" x-data="{copied:''}">
    <h1 class="text-2xl font-bold mb-2"><x-icon name="link" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Passerelles de paiement') }}</h1>
    <p class="text-sm text-muted mb-4">{{ __('Saisissez ici les clés de vos prestataires (FedaPay, CinetPay, PayDunya, KKiaPay…). Chaque membre est dirigé vers un prestataire') }} <b>{{ __('actif') }}</b> {{ __('qui couvre son pays ; si l\'un ne couvre pas une zone ou refuse un envoi, le suivant (par priorité) prend le relais. Les clés sont') }} <b>{{ __('chiffrées') }}</b> {{ __('et ne sont jamais réaffichées.') }}</p>
    @if(session('success'))<div class="mb-4 p-3 rounded-xl bg-green-50 text-green-800 text-sm">{{ session('success') }}</div>@endif
    @if(session('error'))<div class="mb-4 p-3 rounded-xl bg-red-50 text-red-800 text-sm">{{ session('error') }}</div>@endif
    @if($errors->any())<div class="mb-4 p-3 rounded-xl bg-red-50 text-red-800 text-sm">{{ $errors->first() }}</div>@endif

    <div class="card card-body mb-4 text-sm" data-server-ip>
        <p class="font-semibold mb-1">{{ __('Adresse IP de ce serveur') }}</p>
        @if($serverIp)
            <p>{{ __('Les prestataires qui filtrent les envois d\'argent par adresse IP (FedaPay : « Adresses IP autorisées ») doivent autoriser :') }} <code class="font-bold select-all">{{ $serverIp }}</code></p>
        @else
            <p class="text-muted">{{ __('Adresse non détectée pour le moment ; actualisez la page dans quelques minutes.') }}</p>
        @endif
        <p class="text-muted mt-1">{{ __('Ce filtre ne concerne que les') }} <b>{{ __('retraits automatiques') }}</b> {{ __('(envois d\'argent). Les recharges des membres n\'en ont pas besoin.') }}</p>
    </div>

    <div class="card card-body mb-6 text-sm">
        <p class="font-semibold mb-1">{{ __('Ordre actuel pour les recharges') }}</p>
        @if($order)
            <p>@foreach($order as $i => $k){{ $i+1 }}. <b>{{ \App\Services\Payments\ProviderCatalog::label($k) }}</b>@if(!$loop->last) → @endif @endforeach</p>
        @else
            <p class="text-amber-700"><x-icon name="alert" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Aucun prestataire actif : les membres ne peuvent pas recharger leur portefeuille.') }}</p>
        @endif
        <p class="text-xs text-muted mt-2">{{ __('Retraits automatiques :') }} {{ $autoPayout ? 'autorisés' : 'désactivés par la configuration (WITHDRAWAL_AUTO)' }} {{ __('· les montants maximum se règlent dans') }} <a class="text-accent hover:underline" href="{{ route('admin.finance.index') }}">{{ __('Finances') }}</a>.</p>
    </div>

    @foreach($providers as $key => $p)
    @php($def = $p['def'])
    <div class="card card-body mb-6" id="p-{{ $key }}">
        <div class="flex flex-wrap items-center gap-2 mb-1">
            <h2 class="text-lg font-bold">{{ $def['label'] }}</h2>
            @if($p['topup_active'])<span class="badge" style="background:#dcfce7;color:#166534">{{ __('Recharges actives') }}</span>@endif
            @if($p['payout_active'])<span class="badge" style="background:#dcfce7;color:#166534">{{ __('Retraits automatiques actifs') }}</span>@endif
            @if(!$p['topup_active'] && !$p['payout_active'])<span class="badge">{{ __('Inactif') }}</span>@endif
            @if($p['legacy'])<span class="badge" style="background:#fef3c7;color:#92400e">{{ __('Actif via variables d\'environnement') }}</span>@endif
            @if($p['row'] && $p['row']->mode === 'sandbox')<span class="badge" style="background:#fef3c7;color:#92400e">{{ __('Mode essais') }}</span>@endif
        </div>
        <p class="text-xs text-muted mb-3">{{ $def['summary'] }}</p>

        <details class="mb-4 text-sm"><summary class="cursor-pointer font-semibold text-accent">{{ __('Pas à pas : où trouver les clés') }}</summary>
            <ol class="list-decimal ml-5 mt-2 space-y-1">@foreach($def['steps'] as $step)<li>{{ $step }}</li>@endforeach</ol>
            <p class="mt-2"><a href="{{ $def['dashboard'] }}" target="_blank" rel="noopener" class="text-accent hover:underline">{{ __('Ouvrir le tableau de bord') }} {{ $def['label'] }} ↗</a></p>
        </details>

        <form method="POST" action="{{ route('admin.payment-providers.update', $key) }}" class="space-y-4">
            @csrf @method('PUT')
            <div class="grid md:grid-cols-2 gap-3">
                @foreach($p['fields'] as $f)
                <div>
                    <label class="text-xs font-semibold block mb-1" for="f-{{ $key }}-{{ $f['key'] }}">{{ $f['label'] }}@if(!empty($f['optional'])) <span class="text-muted font-normal">{{ __('(facultatif)') }}</span>@endif</label>
                    <input id="f-{{ $key }}-{{ $f['key'] }}" type="{{ ($f['secret'] ?? true) ? 'password' : 'text' }}" name="credentials[{{ $f['key'] }}]" autocomplete="off" class="input-field text-sm"
                           placeholder="{{ $f['set'] ? 'Enregistré : '.$f['preview'].' — laisser vide pour conserver' : 'Non renseigné' }}">
                    <p class="text-[11px] text-muted mt-1">{{ $f['help'] }}
                        @if($f['set'] && $p['row'] && isset(($p['row']->credentials ?? [])[$f['key']]))
                            · <label class="inline-flex items-center gap-1"><input type="checkbox" name="clear[]" value="{{ $f['key'] }}"> {{ __('supprimer cette clé') }}</label>
                        @elseif($f['set'])
                            · lue dans les variables d'environnement
                        @endif
                    </p>
                </div>
                @endforeach
            </div>

            <div class="grid md:grid-cols-4 gap-3 items-end">
                <label class="text-sm flex items-center gap-2"><input type="checkbox" name="enabled" value="1" @checked($p['row']?->enabled ?? $p['legacy'])> <b>{{ __('Activer') }}</b></label>
                <div>
                    <label class="text-xs font-semibold block mb-1">{{ __('Mode de fonctionnement') }}</label>
                    <select name="mode" class="input-field text-sm">
                        <option value="live" @selected(($p['row']?->mode ?? 'live') === 'live')>{{ __('Production (live)') }}</option>
                        @if($def['sandbox'])<option value="sandbox" @selected(($p['row']?->mode) === 'sandbox')>{{ __('Essais (sandbox)') }}</option>@endif
                    </select>
                </div>
                <div>
                    <label class="text-xs font-semibold block mb-1">{{ __('Priorité (1 = d\'abord)') }}</label>
                    <input type="number" name="priority" min="1" max="999" value="{{ $p['row']?->priority ?? 100 }}" class="input-field text-sm">
                </div>
                <div class="text-sm space-y-1">
                    <label class="flex items-center gap-2"><input type="checkbox" name="topup_enabled" value="1" @checked($p['row']?->topup_enabled ?? true)> {{ __('Recharges') }}</label>
                    @if($def['payout'])<label class="flex items-center gap-2"><input type="checkbox" name="payout_enabled" value="1" @checked($p['row']?->payout_enabled ?? true)> {{ __('Retraits automatiques') }}</label>@else<p class="text-[11px] text-muted">{{ __('Pas d\'envoi d\'argent') }}</p>@endif
                </div>
            </div>

            <div>
                <p class="text-xs font-semibold mb-1">{{ __('Pays couverts') }} <span class="text-muted font-normal">{{ __('(rien de coché = couverture par défaut :') }} {{ implode(', ', $def['countries']) }})</span></p>
                <div class="flex flex-wrap gap-x-4 gap-y-1 text-sm">
                    @foreach($countries as $iso => $nom)
                        <label class="inline-flex items-center gap-1"><input type="checkbox" name="countries[]" value="{{ $iso }}" @checked(in_array($iso, (array) ($p['row']?->countries ?? []), true))> {{ $nom }}</label>
                    @endforeach
                </div>
            </div>

            <div class="rounded-xl p-3 text-xs space-y-1" style="background:var(--c-surface,#f3f4f6)">
                <p class="font-semibold">{{ __('Adresses à déclarer chez') }} {{ $def['label'] }} {{ __('(notifications)') }}</p>
                @foreach($p['webhooks'] as $nom => $url)
                    <div class="flex flex-wrap items-center gap-2"><span class="text-muted">{{ $nom }} :</span> <code class="break-all">{{ $url }}</code>
                        <button type="button" class="btn-ghost text-xs px-2 py-0.5" @click="navigator.clipboard.writeText('{{ $url }}');copied='{{ $key.$loop->index }}';setTimeout(()=>copied='',1500)" x-text="copied==='{{ $key.$loop->index }}'?'Copié ✓':trad('Copier')"></button></div>
                @endforeach
            </div>

            <div class="flex flex-wrap items-center gap-3">
                <button class="btn-primary px-5">{{ __('Enregistrer') }}</button>
                <span class="text-xs text-muted">{{ __('Recharges réussies :') }} <b>{{ $p['stats']['topups'] }}</b> ({{ number_format($p['stats']['topups_amount'],0,',',' ') }} {{ __('XOF) · Retraits versés :') }} <b>{{ $p['stats']['payouts'] }}</b> ({{ number_format($p['stats']['payouts_amount'],0,',',' ') }} {{ __('XOF)') }}</span>
            </div>
        </form>

        <form method="POST" action="{{ route('admin.payment-providers.test', $key) }}" class="mt-3 flex flex-wrap items-center gap-3">
            @csrf
            <button class="btn-secondary px-4 text-sm">{{ __('Tester la connexion') }}</button>
            @if($p['row']?->last_test_at)
                <span class="text-xs {{ $p['row']->last_test_ok ? 'text-green-700' : 'text-red-700' }}">
                    <x-icon name="{{ $p['row']->last_test_ok ? 'check-circle' : 'alert' }}" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" />
                    {{ $p['row']->last_test_message }} ({{ $p['row']->last_test_at->diffForHumans() }})
                </span>
            @endif
        </form>
    </div>
    @endforeach
    <p class="text-xs text-muted">{{ __('Un autre prestataire (Flutterwave, pawaPay…) s\'ajoute en une classe de code : voir docs/PASSERELLES.md.') }}</p>
</div>
@endsection
