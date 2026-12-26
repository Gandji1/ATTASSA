{{-- Coches d'état d'un message envoyé : envoyé, distribué, lu. --}}
<svg class="wa-coches {{ $statut === 'read' ? 'est-lu' : '' }}" viewBox="0 0 {{ $statut === 'sent' ? 12 : 18 }} 12" aria-label="{{ $statut === 'read' ? __('Lu') : ($statut === 'delivered' ? __('Distribué') : __('Envoyé')) }}" role="img">
    <path d="M1 6.5 4.2 9.7 11 2.5"/>@if($statut !== 'sent')<path d="M8.6 9.7 17 2.5M7 8.2l1.6 1.5"/>@endif
</svg>
