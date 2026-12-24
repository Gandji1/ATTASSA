@extends('layouts.app')
@section('title','Pixels de suivi')
@section('content')
<div class="max-w-4xl mx-auto px-4 py-6" x-data="{name:'',busy:false}">
    <div class="flex items-center justify-between mb-2 flex-wrap gap-2">
        <h1 class="text-2xl font-bold"><x-icon name="target" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Pixels de suivi') }}</h1>
        <a href="{{ route('ads.dashboard') }}" class="btn-ghost text-sm">{{ __('← Gestionnaire de publicités') }}</a>
    </div>
    <p class="text-sm text-muted mb-6">{{ __('Collez le code d\'un pixel sur votre site : Attasa compte les visites et les conversions (achat, inscription…) et les rattache à la publicité dont le visiteur est venu. Aucune adresse IP n\'est conservée.') }}</p>

    <form class="card card-body flex gap-2 mb-6" x-on:submit.prevent="busy=true;act('{{ route('ads.pixels.store') }}','POST',{name}).then(()=>location.reload()).catch(()=>busy=false)">
        <input x-model="name" maxlength="80" class="input-field flex-1" placeholder="{{ __('Nom du pixel (ex. Boutique en ligne)') }}" required data-pixel-name>
        <button class="btn-primary" :disabled="busy" data-pixel-create>{{ __('Créer un pixel') }}</button>
    </form>

    @forelse($pixels as $pixel)
    <div class="card card-body mb-4 space-y-3" data-pixel="{{ $pixel->pixel_id }}">
        <div class="flex items-center gap-2 flex-wrap">
            <h2 class="font-bold flex-1">{{ $pixel->name }}</h2>
            <span class="text-xs text-muted">{{ number_format($pixel->events_count, 0, ',', ' ') }} événements · dernier : {{ $pixel->last_event_at?->diffForHumans() ?? 'aucun' }}</span>
            <button class="btn-ghost text-xs text-red-500" onclick="if(confirm('Supprimer ce pixel et son historique ?'))act('{{ route('ads.pixels.destroy', $pixel) }}','DELETE').then(()=>location.reload())">{{ __('Supprimer') }}</button>
        </div>
        <div>
            <p class="text-xs font-semibold mb-1">{{ __('1 · Code à placer dans l\'en-tête de chaque page de votre site') }}</p>
            <pre class="p-3 bg-surface rounded-lg text-xs overflow-x-auto" data-snippet>&lt;script async src="{{ route('px.script', $pixel->pixel_id) }}"&gt;&lt;/script&gt;</pre>
            <p class="text-xs font-semibold mt-2 mb-1">{{ __('Consentement de vos visiteurs') }}</p>
            <p class="text-xs text-muted mb-1">{{ __('Par défaut, le pixel n\'écrit rien dans le navigateur du visiteur. Si votre bannière de cookies recueille un accord, transmettez-le (le pixel peut alors reconnaître un visiteur d\'une page à l\'autre) ; en cas de refus, plus aucun événement n\'est envoyé. Vous restez responsable du recueil du consentement sur votre site.') }}</p>
            <pre class="p-3 bg-surface rounded-lg text-xs overflow-x-auto">{{ __('atx.consent(true);   // ou atx.consent(false) en cas de refus') }}</pre>
            <p class="text-xs font-semibold mt-2 mb-1">{{ __('2 · Enregistrer une conversion (ex. sur la page de confirmation de commande)') }}</p>
            <pre class="p-3 bg-surface rounded-lg text-xs overflow-x-auto">atx('Purchase', { value: 15000, currency: 'XOF' });</pre>
        </div>
        <details>
            <summary class="text-xs text-muted cursor-pointer">{{ __('Envoi depuis votre serveur (jeton secret)') }}</summary>
            <p class="text-xs text-muted mt-2">{{ __('Ne partagez jamais ce jeton. Il sert à envoyer des événements de confiance depuis votre serveur :') }}</p>
            <pre class="p-3 bg-surface rounded-lg text-xs overflow-x-auto mt-1">curl -X POST {{ route('px.event', $pixel->pixel_id) }} \
  -H "Authorization: Bearer {{ $pixel->token_value }}" \
  -d ev=Purchase -d v=15000 -d cur=XOF -d ad=ID_DE_LA_PUB</pre>
            <button class="btn-ghost text-xs mt-1" onclick="if(confirm('Régénérer le jeton ? L\'ancien cessera de fonctionner.'))act('{{ route('ads.pixels.rotate', $pixel) }}','POST').then(()=>location.reload())">{{ __('Régénérer le jeton') }}</button>
        </details>
        <div>
            <p class="text-xs font-semibold mb-1">{{ __('Événements — 30 derniers jours') }}</p>
            @forelse($pixel->by_event as $e)
            <div class="flex justify-between text-sm py-1 border-b" style="border-color:var(--c-border)"><span>{{ $e->event }}</span><span class="text-muted">{{ number_format($e->total, 0, ',', ' ') }} · {{ number_format($e->visitors, 0, ',', ' ') }} visiteur(s)@if($e->value > 0) · {{ number_format($e->value, 0, ',', ' ') }} de valeur @endif</span></div>
            @empty
            <p class="text-sm text-muted">{{ __('Aucun événement reçu pour l\'instant.') }}</p>
            @endforelse
        </div>
        @if($pixel->by_ad->count())
        <div>
            <p class="text-xs font-semibold mb-1">{{ __('Conversions attribuées à vos publicités') }}</p>
            @foreach($pixel->by_ad as $a)
            <div class="flex justify-between text-sm py-1"><span>{{ $a->ad?->headline ?? 'Publicité #'.$a->ad_id }}</span><span class="text-muted">{{ number_format($a->total, 0, ',', ' ') }} événement(s)@if($a->value > 0) · {{ number_format($a->value, 0, ',', ' ') }}@endif</span></div>
            @endforeach
        </div>
        @endif
    </div>
    @empty
    <div class="card text-center py-10 text-muted">{{ __('Aucun pixel pour l\'instant.') }}</div>
    @endforelse
</div>
@endsection
