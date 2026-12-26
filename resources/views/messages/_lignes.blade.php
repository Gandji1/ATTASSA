{{-- Une ligne par discussion. Rendue par le serveur, puis rafraîchie telle quelle quand un message arrive. --}}
@php
    $heure = function (?string $iso) {
        if (! $iso) return '';
        $d = \Illuminate\Support\Carbon::parse($iso)->setTimezone(config('app.timezone'));
        return $d->isToday() ? $d->format('H:i') : ($d->isYesterday() ? __('Hier') : $d->format('d/m/Y'));
    };
@endphp
@forelse($conversations as $c)
<a href="{{ $c['url'] }}" class="wa-ligne {{ ($actif ?? null) === $c['id'] ? 'est-active' : '' }} {{ $c['unread_count'] || $c['marked_unread'] ? 'est-non-lue' : '' }}"
   data-id="{{ $c['id'] }}" data-name="{{ mb_strtolower($c['name'].' '.($c['listing_title'] ?? '')) }}" data-unread="{{ $c['unread_count'] || $c['marked_unread'] ? 1 : 0 }}"
   data-fav="{{ $c['favorite'] ? 1 : 0 }}" data-group="{{ $c['type'] === 'group' ? 1 : 0 }}" data-pinned="{{ $c['pinned'] ? 1 : 0 }}" data-muted="{{ $c['is_muted'] ? 1 : 0 }}" data-archived="{{ $c['archived'] ? 1 : 0 }}"
   x-show="visible($el)">
    <span class="relative flex-shrink-0">
        <img src="{{ $c['avatar'] }}" alt="" class="wa-avatar" loading="lazy">
        @if($c['is_online'])<span class="online-dot"></span>@endif
    </span>
    <span class="flex-1 min-w-0">
        <span class="flex items-baseline gap-2">
            <span class="wa-nom">{{ $c['name'] }}</span>
            <span class="wa-quand">{{ $heure($c['last_at']) }}</span>
        </span>
        @if($c['listing_title'] ?? null)<span class="block text-xs truncate" style="color:var(--c-primary)"><x-icon name="cart" class="inline-block w-[1em] h-[1em] align-[-0.15em]" /> {{ $c['listing_title'] }}</span>@endif
        <span class="flex items-center gap-1">
            <span class="wa-apercu" data-apercu>@if($c['last_mine'])@include('messages._coches', ['statut' => $c['last_status']]) @endif{{ $c['last_author'] ? $c['last_author'].' : ' : '' }}{{ $c['last_message'] ?? __('Aucun message') }}</span>
            <span class="wa-apercu wa-ecrit" data-ecrit hidden></span>
            <span class="wa-marques">
                @if($c['is_muted'])<x-icon name="bell-off" class="w-4 h-4" />@endif
                @if($c['pinned'])<x-icon name="pin" class="w-4 h-4" />@endif
                @if($c['unread_count'])<span class="wa-pastille">{{ $c['unread_count'] > 99 ? '99+' : $c['unread_count'] }}</span>@elseif($c['marked_unread'])<span class="wa-pastille">&nbsp;</span>@endif
            </span>
        </span>
    </span>
    <button type="button" class="wa-ligne-menu" data-menu aria-label="{{ __('Options de la discussion') }}"><x-icon name="chevron-down" class="w-4 h-4" /></button>
</a>
@empty
<p class="p-6 text-center text-sm text-muted">{{ $archived ? __('Aucune conversation archivée.') : __('Aucune conversation pour l\'instant. Cliquez sur le crayon pour écrire à un ami.') }}</p>
@endforelse
