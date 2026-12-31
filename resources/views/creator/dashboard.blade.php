@extends('layouts.app')
@section('title', __('app.creator_studio'))
@section('content')
@php
    $nb = fn ($v) => number_format((float) $v, 0, ',', ' ');
    $actif = $program?->status === 'active';
    $etat = match ($program?->status) {
        null => __('Pas encore inscrit'), 'active' => __('Actif'), 'pending' => __('En attente'),
        'suspended' => __('Suspendu'), 'rejected' => __('Refusé'), default => ucfirst($program->status),
    };
    $totalRecu = array_sum($earnings);
@endphp
<div class="max-w-5xl mx-auto px-4 py-6">
    <div class="flex items-start justify-between gap-3 mb-6">
        <div class="min-w-0">
            <h1 class="text-2xl font-bold"><x-icon name="star" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('app.creator_studio') }}</h1>
            <p class="text-muted text-sm">{{ __('Vos publications, vos chiffres et l\'argent reçu') }}</p>
        </div>
        <span class="badge shrink-0 {{ $actif ? 'bg-green-500' : '' }}" data-etat-programme>{{ $etat }}</span>
    </div>

    {{-- Programme créateur : où en est l'inscription --}}
    @unless($actif)
    <div class="card card-body mb-6" data-programme>
        <h3 class="font-bold mb-1">{{ __('Programme créateur : être payé pour les vues') }}</h3>
        <p class="text-sm text-muted mb-4">
            @if($program?->status === 'pending')
                {{ __('Votre inscription est enregistrée. Elle sera activée toute seule dès que les deux conditions seront atteintes (vérification chaque jour).') }}
            @elseif($program)
                {{ __('Votre accès au programme n\'est pas actif pour le moment.') }}
            @else
                {{ __('Inscrivez-vous maintenant : le programme s\'active tout seul dès que les deux conditions sont atteintes.') }}
            @endif
        </p>
        <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            @foreach($criteres as $c)
            @php $pct = $c['seuil'] > 0 ? min(100, (int) floor($c['valeur'] / $c['seuil'] * 100)) : 100; @endphp
            <div class="rounded-2xl border p-3" style="border-color:var(--c-border)">
                <p class="text-xs font-semibold text-muted">{{ $c['libelle'] }}</p>
                <p class="text-lg font-bold">{{ $nb($c['valeur']) }} <span class="text-xs font-normal text-muted">/ {{ $nb($c['seuil']) }}</span></p>
                <div class="h-1.5 rounded-full overflow-hidden mt-1" style="background:var(--c-border)"><div class="h-full" style="background:var(--c-primary);width:{{ $pct }}%"></div></div>
            </div>
            @endforeach
        </div>
        @unless($program)
        <button type="button" onclick="this.disabled=true;act('{{ route('creator.apply') }}','POST').then(()=>location.reload()).catch(()=>{this.disabled=false})" class="btn-primary w-full mt-4">{{ __('Postuler au programme') }}</button>
        @endunless
    </div>
    @endunless

    {{-- Audience --}}
    <h2 class="font-bold mb-2">{{ __('Audience') }}</h2>
    <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 mb-6 text-center" data-audience>
        @foreach([
            [__('Vues des vidéos'), $nb($stats['video_views'])],
            [__('Vues des audios'), $nb($stats['audio_views'])],
            [__('Durée de visionnage (vidéos)'), $nb($stats['video_minutes']).' '.__('min')],
            [__('Durée d\'écoute (audios)'), $nb($stats['audio_minutes']).' '.__('min')],
            [__('Abonnés'), $nb($stats['followers'])],
            [__('J\'aime reçus'), $nb($stats['likes'])],
            [__('Commentaires reçus'), $nb($stats['comments'])],
            [__('Engagement moyen'), number_format($stats['engagement_rate'], 1, ',', ' ').' %'],
        ] as [$lib, $val])
        <div class="rounded-2xl border p-3" style="border-color:var(--c-border)">
            <p class="text-xl font-bold">{{ $val }}</p>
            <p class="text-xs text-muted mt-0.5">{{ $lib }}</p>
        </div>
        @endforeach
    </div>

    {{-- Argent reçu --}}
    <h2 class="font-bold">{{ __('Argent reçu') }}</h2>
    <p class="text-xs text-muted mb-2">{{ __('Montants réellement versés sur votre portefeuille, après la part d\'Attasa.') }}</p>
    <div class="grid grid-cols-2 sm:grid-cols-3 gap-3 mb-3 text-center" data-recu>
        @foreach([
            [__('Cadeaux de live'), $earnings['badges'], null],
            [__('Pourboires'), $earnings['tips'], null],
            [__('Étoiles'), $earnings['stars'], $stats['stars_received'] ? __(':n étoiles reçues', ['n' => $nb($stats['stars_received'])]) : null],
            [__('XOF Reels'), $earnings['reels'], null],
            [__('XOF Watch'), $earnings['watch'], null],
            [__('Abonnés validés'), $earnings['followers'], null],
        ] as [$lib, $val, $detail])
        <div class="rounded-2xl border p-3" style="border-color:var(--c-border)">
            <p class="text-xl font-bold text-primary">{{ $nb($val) }} <span class="text-xs">XOF</span></p>
            <p class="text-xs text-muted mt-0.5">{{ $lib }}</p>
            @if($detail)<p class="text-xs text-muted">{{ $detail }}</p>@endif
        </div>
        @endforeach
    </div>
    <p class="text-sm font-semibold mb-6" data-total-recu>{{ __('Total reçu : :montant XOF', ['montant' => $nb($totalRecu)]) }}@if($recuDotation > 0) <span class="text-amber-700">· 🎁 {{ __('dont :montant XOF de dotation', ['montant' => $nb($recuDotation)]) }}</span>@endif</p>

    <div class="grid grid-cols-1 md:grid-cols-2 gap-6 mb-6">
        {{-- Solde & virement --}}
        <div class="card card-body">
            <h3 class="font-bold mb-4">{{ __('Solde créateur') }}</h3>
            <div class="rounded-xl p-5 text-white mb-4" style="background:linear-gradient(135deg,var(--c-primary) 0%,var(--c-primary-d) 55%,var(--c-grad-b) 100%)">
                <p class="text-sm opacity-80 mb-1">💵 {{ __('Mon argent') }}</p>
                <p class="text-3xl font-bold">{{ $nb($balance) }} <span class="text-lg">{{ __('XOF') }}</span></p>
                <p class="text-xs opacity-70 mt-1">{{ __('Min.') }} {{ $nb(config('monetization.withdrawal.min')) }} {{ __('XOF pour retirer ·') }} {{ $nb(config('monetization.creator.rate_per_1000_views')) }} {{ __('XOF / 1000 vues') }}</p>
            </div>
            <a href="{{ route('wallet.dotation') }}" class="block rounded-xl p-4 mb-4 bg-amber-100 text-amber-900" data-dotation>
                <p class="text-sm font-bold">🎁 {{ __('Ma dotation') }} : {{ $nb($maDotation) }} XOF ›</p>
                <div class="text-xs mt-1">@include('wallet._etat-dotation')</div>
            </a>
            @if(!$actif)
                <a class="btn-primary w-full text-center" href="{{ route('wallet.index') }}">{{ __('Ouvrir Attasa Pay') }}</a>
            @elseif(!$pin_defined)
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

        {{-- Derniers versements --}}
        <div class="card card-body" data-historique>
            <h3 class="font-bold mb-3">{{ __('Derniers versements reçus') }}</h3>
            @forelse($historique as $t)
            <div class="flex justify-between gap-3 text-sm py-2 border-b last:border-0" style="border-color:var(--c-border)">
                <div class="min-w-0">
                    <p class="truncate">{{ $t->description }}</p>
                    <p class="text-xs text-muted">{{ $t->created_at->translatedFormat('j M Y, H:i') }}</p>
                    @include('wallet._mouvement-dotation', ['tx' => $t])
                </div>
                <p class="font-semibold shrink-0" style="color:#16a34a">+{{ $nb($t->amount) }} XOF</p>
            </div>
            @empty
            <p class="text-sm text-muted">{{ __('Rien reçu pour le moment. Les cadeaux de vos lives, les pourboires et les étoiles apparaîtront ici.') }}</p>
            @endforelse
        </div>
    </div>

    {{-- Publications --}}
    <div class="card card-body mb-6" id="publications" data-publications>
        <h3 class="font-bold mb-1">{{ __('Mes vidéos et audios') }}</h3>
        <p class="text-xs text-muted mb-3">{{ __(':v vidéos · :a audios', ['v' => $nb($stats['videos']), 'a' => $nb($stats['audios'])]) }}</p>
        @forelse($contenus as $post)
        @php
            $media = $post->media->first(fn ($m) => in_array($m->type, ['video', 'audio'], true));
            $vues = max((int) ($vuesReels[$post->id] ?? 0), $post->total_views);
        @endphp
        <a href="{{ route('posts.show', $post->id) }}" class="flex items-center gap-3 py-2.5 border-b last:border-0" style="border-color:var(--c-border)">
            <span class="w-14 h-14 shrink-0 rounded-xl overflow-hidden flex items-center justify-center bg-surface">
                @if($media?->thumbnail_url)<img src="{{ $media->thumbnail_url }}" alt="" class="w-full h-full object-cover" loading="lazy">
                @else<x-icon name="{{ $media?->type === 'audio' ? 'music' : 'clapper' }}" class="w-6 h-6 text-muted" />@endif
            </span>
            <span class="min-w-0 flex-1">
                <span class="block text-sm font-semibold truncate">{{ \Illuminate\Support\Str::limit(trim((string) $post->content) ?: ($media?->type === 'audio' ? __('Audio') : __('Vidéo')), 80) }}</span>
                <span class="block text-xs text-muted">{{ $post->created_at->translatedFormat('j M Y') }}</span>
                <span class="block text-xs mt-0.5">{{ __('Vues') }} : {{ $nb($vues) }} · {{ __('J\'aime') }} : {{ $nb($post->reactions_count) }} · {{ __('Commentaires') }} : {{ $nb($post->all_comments_count) }} · {{ __('Regardé') }} : {{ \App\Services\WatchTimeService::humain((int) ($secondes[$post->id] ?? 0)) }}</span>
            </span>
        </a>
        @empty
        <p class="text-sm text-muted">{{ __('Vous n\'avez pas encore publié de vidéo ni d\'audio.') }}</p>
        @endforelse
        @if($contenus->hasPages())<div class="mt-3">{{ $contenus->links() }}</div>@endif
    </div>

    @include('creator._abonnes')
</div>
@endsection
