@props(['icon' => '✨', 'title' => '', 'text' => null, 'href' => null, 'action' => null, 'span' => null])
<div {{ $attributes->merge(['class' => 'empty-state '.($span ?? '')]) }}>
    <div class="empty-state-icon" aria-hidden="true">{{ $icon }}</div>
    @if($title)<p class="empty-state-title">{{ $title }}</p>@endif
    @if($text)<p class="empty-state-text">{{ $text }}</p>@endif
    @if($href && $action)<a href="{{ $href }}" class="btn-primary mt-4 inline-flex">{{ $action }}</a>@endif
    {{ $slot }}
</div>
