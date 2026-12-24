{{-- Icône SVG professionnelle : <x-icon name="video" class="w-5 h-5" /> (liste : resources/icons.php). Accepte aussi un emoji (voir App\Support\IconMap).

     Deux économies de données, invisibles à l'écran : le tracé n'est écrit qu'une fois par page
     (partials/icon-sprite, référencé ici par <use>), et l'habillage (trait, fill, jointures) vient
     de la classe CSS « ico » au lieu d'être recopié dans chaque balise. Sur une page de fil,
     les deux retirent environ 150 ko de HTML — le forfait Internet des membres coûte cher. --}}
@props(['name', 'stroke' => null])
@php
    $key = \App\Support\IconMap::resolve((string) $name) ?? 'info';
@endphp
<svg {{ $attributes->merge(['class' => 'ico w-5 h-5']) }} viewBox="0 0 24 24" @if($stroke) stroke-width="{{ $stroke }}" @endif aria-hidden="true"><use href="#i-{{ $key }}"/></svg>
