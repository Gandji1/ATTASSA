{{--
    Boutons d'envoi vers l'extérieur (WhatsApp, Facebook, X, Telegram) pour une
    publication ou une annonce Marketplace.

    Le lien envoyé est celui de la page d'aperçu public : les réseaux sociaux
    vont la lire sans être connectés et y trouvent l'image et le texte.

    variant="row"  : rangée de boutons (page d'aperçu, fiche d'annonce)
    variant="menu" : lignes de menu déroulant (carte de publication)
--}}
@props(['subject', 'variant' => 'row'])

@php
    $service = app(\App\Services\SocialShare::class);
    $cibles  = $service->targets($subject);
    $lien    = $service->url($subject);
    $titre   = $service->title($subject);
    $natif   = $subject instanceof \App\Models\MarketplaceListing
        ? $service->whatsappText($subject)
        : $titre;
@endphp

<div x-data="shareLinks(@js($lien), @js($titre), @js($natif))"
     @if($variant === 'row') class="flex flex-wrap gap-2" @endif>

    @foreach($cibles as $cle => $cible)
        <a href="{{ $cible['url'] }}" target="_blank" rel="noopener noreferrer"
           @class([
               'btn btn-ghost btn-sm' => $variant === 'row',
               'dropdown-item'        => $variant === 'menu',
           ])
           data-share="{{ $cle }}">{{ $cible['emoji'] }} {{ $cible['label'] }}</a>
    @endforeach

    <button type="button" x-on:click="copy()"
            @class([
                'btn btn-ghost btn-sm' => $variant === 'row',
                'dropdown-item'        => $variant === 'menu',
            ])><x-icon name="link" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> Copier le lien</button>

    <button type="button" x-show="canShareNatively" x-cloak x-on:click="native()"
            @class([
                'btn btn-ghost btn-sm' => $variant === 'row',
                'dropdown-item'        => $variant === 'menu',
            ])><x-icon name="download" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> Autres applications</button>
</div>
