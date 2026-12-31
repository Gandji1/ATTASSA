{{-- Composant : Popup réactions flottantes --}}
@props(['postId', 'initialType' => null, 'initialCount' => 0, 'size' => 'md'])

<div x-data="reactions({{ $postId }}, '{{ $initialType }}', {{ $initialCount }})"
     class="relative inline-flex"
     x-on:post-compteurs.window="compteurs($event.detail)"
     @mouseleave="showBar=false">

    {{-- Bouton J'aime principal --}}
    <button
        @mouseenter="showBar=true"
        @touchstart.passive="startPress()"
        @touchend.passive="endPress()"
        @click="quickReact()"
        :class="myReaction ? 'text-primary' : 'text-muted hover:text-primary'"
        class="reaction-btn">
        <span class="text-base" x-text="activeEmoji">👍</span>
        <span class="hidden sm:inline" x-text="activeLabel">{{ __('J\'aime') }}</span>
        <span x-show="counts.total>0" x-text="counts.total" class="font-normal text-xs text-muted ml-0.5"></span>
    </button>

    {{-- Barre de réactions flottante --}}
    <div x-show="showBar"
         x-cloak
         class="reactions-bar"
         @mouseenter="showBar=true"
         @mouseleave="showBar=false">
        <template x-for="e in emojis" :key="e.type">
            <div class="relative group">
                <button @click.stop="react(e.type)"
                        class="reaction-emoji"
                        :class="myReaction===e.type?'ring-2 ring-primary rounded-full':''">
                    <span x-text="e.emoji"></span>
                </button>
                <span class="absolute bottom-full left-1/2 -translate-x-1/2 mb-1
                             bg-ink text-card text-[10px] font-semibold px-1.5 py-0.5 rounded-md
                             opacity-0 group-hover:opacity-100 transition whitespace-nowrap pointer-events-none"
                      x-text="e.label"></span>
            </div>
        </template>
    </div>
</div>
