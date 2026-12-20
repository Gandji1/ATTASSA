{{-- Icône SVG professionnelle : <x-icon name="video" class="w-5 h-5" /> (liste : resources/icons.php). Accepte aussi un emoji (voir App\Support\IconMap). --}}
@props(['name', 'stroke' => 1.9])
@php
    static $set = null;
    $set ??= require resource_path('icons.php');
    $key = \App\Support\IconMap::resolve((string) $name) ?? 'info';
    $body = $set[$key];
@endphp
<svg {{ $attributes->merge(['class' => 'w-5 h-5']) }} xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="{{ $stroke }}" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">{!! $body !!}</svg>
