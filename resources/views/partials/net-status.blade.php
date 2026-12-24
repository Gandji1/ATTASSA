{{-- Pastille « En ligne / Hors ligne » (barre du haut, à droite) : état du réseau et actions en attente d'envoi. --}}
<div class="relative" x-data="{ open: false }" @click.outside="open = false" @keydown.escape="open = false" data-net-status>
    <button type="button" class="net-pill" :class="$store.offline.online ? 'is-online' : 'is-offline'"
            @click="open = !open; if (open) $store.offline.refresh()"
            :aria-label="$store.offline.online ? trad('En ligne') : trad('Hors ligne')" :aria-expanded="open" data-net-btn>
        <span class="net-dot" aria-hidden="true"></span>
        <span class="net-text" x-text="$store.offline.online ? trad('En ligne') : trad('Hors ligne')">{{ __('En ligne') }}</span>
        <span class="net-count" x-show="$store.outbox.count > 0" x-cloak x-text="$store.outbox.count"></span>
    </button>

    <div x-show="open" x-cloak class="dropdown-menu p-3 space-y-3" style="width:19rem;right:0;left:auto">
        <div class="flex items-center gap-2">
            <span class="net-dot" :class="$store.offline.online ? 'is-online' : 'is-offline'" aria-hidden="true"></span>
            <b class="text-sm" x-text="$store.offline.online ? 'Vous êtes en ligne' : trad('Vous êtes hors ligne')"></b>
        </div>
        <p class="text-xs text-muted" x-show="!$store.offline.online" x-cloak>
            {{ __('Vous pouvez continuer à lire, aimer, réagir, commenter et publier : tout part dès que la connexion revient.') }}
        </p>

        {{-- Actions en attente --}}
        <div x-show="$store.outbox.count > 0" x-cloak class="space-y-1">
            <p class="text-xs font-bold uppercase tracking-wide text-muted">{{ __('En attente d\'envoi (') }}<span x-text="$store.outbox.count"></span>)</p>
            <template x-for="item in $store.outbox.items.slice(0, 6)" :key="item.id">
                <div class="flex items-center gap-2 text-sm py-1">
                    <span class="flex-1 truncate" x-text="item.label + (item.meta && item.meta.preview ? ' · ' + item.meta.preview : '')"></span>
                    <button type="button" class="text-xs text-muted hover:underline" @click="$store.outbox.cancel(item.id)" data-outbox-cancel>{{ __('Retirer') }}</button>
                </div>
            </template>
            <button type="button" class="btn btn-primary btn-sm w-full mt-1" :disabled="!$store.offline.online || $store.outbox.sending"
                    @click="$store.outbox.send()" data-outbox-send>
                <span x-text="$store.outbox.sending ? trad('Envoi…') : 'Envoyer maintenant'"></span>
            </button>
        </div>
        <p x-show="$store.outbox.count === 0" x-cloak class="text-xs text-muted">{{ __('Rien n\'attend d\'être envoyé.') }}</p>

        @auth
        {{-- Économie de données : on voit tout de suite si le mode est actif, et on le bascule d'ici --}}
        <form method="POST" action="{{ route('economie-donnees') }}" class="border-t pt-2" style="border-color:var(--c-border)">
            @csrf
            <input type="hidden" name="actif" value="{{ auth()->user()->data_saver ? 0 : 1 }}">
            <div class="flex items-center gap-2">
                <span class="text-xs flex-1">{{ __('Économie de données :') }}
                    <b>{{ auth()->user()->data_saver ? 'activée' : 'désactivée' }}</b>
                </span>
                <button type="submit" class="text-xs text-primary hover:underline">{{ auth()->user()->data_saver ? 'Désactiver' : 'Activer' }}</button>
            </div>
            @if(auth()->user()->data_saver)
            <p class="text-[11px] text-muted mt-1">{{ __('Les vidéos ne démarrent plus toutes seules et rien n\'est préchargé.') }}</p>
            @endif
        </form>
        @endauth

        {{-- Contenu gardé pour la lecture hors ligne --}}
        <div class="text-xs text-muted border-t pt-2" style="border-color:var(--c-border)" x-show="$store.offline.supported">
            <span x-text="$store.offline.pages"></span> {{ __('page(s) et') }} <span x-text="$store.offline.media"></span> {{ __('média(s) gardés
            (') }}<span x-text="$store.offline.sizeMb"></span> Mo).
            @auth<a href="{{ route('settings.index') }}#hors-ligne" class="text-primary hover:underline">{{ __('Réglages') }}</a>@endauth
        </div>
    </div>
</div>
