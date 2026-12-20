@props(['icon' => 'sparkles', 'title' => '', 'text' => null, 'href' => null, 'action' => null, 'span' => null])
@php $svg = \App\Support\IconMap::resolve((string) $icon); @endphp
<div {{ $attributes->merge(['class' => 'empty-state '.($span ?? '')]) }}>
    <div class="empty-state-icon" aria-hidden="true">@if($svg)<x-icon :name="$svg" class="w-9 h-9" :stroke="1.6" />@else{{ $icon }}@endif</div>
    @if($title)<p class="empty-state-title">{{ $title }}</p>@endif
    @if($text)<p class="empty-state-text">{{ $text }}</p>@endif
    @if($href && $action)<a href="{{ $href }}" class="btn-primary mt-4 inline-flex">{{ $action }}</a>@endif
    {{ $slot }}
</div>
