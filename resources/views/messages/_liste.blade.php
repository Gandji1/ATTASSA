{{-- Colonne des discussions : recherche, filtres, menu de chaque discussion, nouvelle conversation. --}}
<div class="wa-liste w-full md:w-80" x-data="discussions({ moi: {{ auth()->id() }}, archivees: {{ $archived ? 'true' : 'false' }}, active: {{ $actif ?? 'null' }} })">
    <div class="wa-liste-tete">
        <div class="flex items-center gap-1">
            <h2 class="text-xl font-bold flex-1">{{ $archived ? __('Archivées') : __('Discussions') }}</h2>
            <a href="{{ route('messages.calls') }}" class="wa-bouton" title="{{ __('Appels') }}" aria-label="{{ __('Appels') }}"><x-icon name="phone" class="w-5 h-5" /></a>
            <a href="{{ route('messages.starred') }}" class="wa-bouton" title="{{ __('Messages importants') }}" aria-label="{{ __('Messages importants') }}"><x-icon name="star" class="w-5 h-5" /></a>
            <button type="button" class="wa-bouton" title="{{ __('Nouvelle conversation') }}" aria-label="{{ __('Nouvelle conversation') }}" @click="ouvrirNouvelle()"><x-icon name="pencil" class="w-5 h-5" /></button>
        </div>
        <input type="search" x-model="q" @input.debounce.300ms="chercher()" placeholder="{{ __('Rechercher') }}" aria-label="{{ __('Rechercher une conversation ou un message') }}" class="wa-recherche" maxlength="100">
        <div class="wa-filtres">
            @if($archived)
                <a href="{{ route('messages.index') }}" class="wa-filtre">{{ __('Retour aux discussions') }}</a>
            @else
                <button type="button" class="wa-filtre" :class="filtre==='tout'&&'est-choisi'" @click="filtre='tout'">{{ __('Toutes') }}</button>
                <button type="button" class="wa-filtre" :class="filtre==='nonlues'&&'est-choisi'" @click="filtre='nonlues'">{{ __('Non lues') }}</button>
                <button type="button" class="wa-filtre" :class="filtre==='favoris'&&'est-choisi'" @click="filtre='favoris'">{{ __('Favoris') }}</button>
                <button type="button" class="wa-filtre" :class="filtre==='groupes'&&'est-choisi'" @click="filtre='groupes'">{{ __('Groupes') }}</button>
                <a href="{{ route('messages.index', ['archived' => 1]) }}" class="wa-filtre">{{ $archivedCount ? __('Archivées').' ('.$archivedCount.')' : __('Archivées') }}</a>
            @endif
        </div>
    </div>
    <div class="flex-1 overflow-y-auto">
        <template x-if="resultats.length">
            <div class="border-b" style="border-color:var(--c-border)">
                <p class="px-3 pt-2 text-xs font-semibold text-muted">{{ __('Messages trouvés') }}</p>
                <template x-for="r in resultats" :key="r.message_id">
                    <a :href="'/messages/'+r.conversation_id+'?msg='+r.message_id" class="block px-3 py-2 hover:bg-surface">
                        <span class="text-sm font-semibold" x-text="r.name"></span>
                        <span class="block text-xs text-muted truncate" x-text="r.snippet"></span>
                    </a>
                </template>
            </div>
        </template>
        <div x-ref="lignes" @click.capture="clic($event)" @contextmenu="menuContextuel($event)" @pointerdown="appuiDebut($event)" @pointerup="appuiFin()" @pointerleave="appuiFin()" @pointermove="appuiBouge($event)">
            @include('messages._lignes', ['actif' => $actif ?? null])
        </div>
    </div>

    {{-- Menu d'une discussion (appui long ou clic droit) --}}
    <div x-show="menu" x-cloak class="wa-voile" @click.self="menu=null" @keydown.escape.window="menu=null">
        <div class="wa-feuille">
            <p class="wa-feuille-titre truncate" x-text="menu?.nom"></p>
            <button type="button" @click="agir('pin')"><x-icon name="pin" class="w-5 h-5" /> <span x-text="menu?.epinglee ? trad('Désépingler') : trad('Épingler')"></span></button>
            <button type="button" @click="agir('unread')"><x-icon name="eye" class="w-5 h-5" /> <span x-text="menu?.nonLue ? trad('Marquer comme lue') : trad('Marquer comme non lue')"></span></button>
            <button type="button" @click="agir('favorite')"><x-icon name="star" class="w-5 h-5" /> <span x-text="menu?.favori ? trad('Retirer des favoris') : trad('Ajouter aux favoris')"></span></button>
            <button type="button" x-show="!menu?.muette" @click="agir('mute','8h')"><x-icon name="bell-off" class="w-5 h-5" /> {{ __('Sourdine pendant 8 heures') }}</button>
            <button type="button" x-show="!menu?.muette" @click="agir('mute','1w')"><x-icon name="bell-off" class="w-5 h-5" /> {{ __('Sourdine pendant 1 semaine') }}</button>
            <button type="button" x-show="!menu?.muette" @click="agir('mute','always')"><x-icon name="bell-off" class="w-5 h-5" /> {{ __('Toujours en sourdine') }}</button>
            <button type="button" x-show="menu?.muette" @click="agir('mute','off')"><x-icon name="bell" class="w-5 h-5" /> {{ __('Réactiver les notifications') }}</button>
            <button type="button" @click="agir('archive')"><x-icon name="folder" class="w-5 h-5" /> <span x-text="menu?.archivee ? trad('Désarchiver') : trad('Archiver')"></span></button>
            <button type="button" class="text-red-500" @click="agir('delete')"><x-icon name="trash" class="w-5 h-5" /> {{ __('Supprimer la discussion') }}</button>
        </div>
    </div>

    {{-- Nouvelle conversation --}}
    <div x-show="modal" x-cloak class="fixed inset-0 z-[110] flex items-center justify-center p-4" style="background:rgba(0,0,0,.5)" @keydown.escape.window="modal=false" @click.self="modal=false">
        <div class="card p-5 w-full max-w-md max-h-[85vh] flex flex-col">
            <div class="flex items-center justify-between mb-3">
                <h3 class="font-bold text-lg" x-text="groupe ? trad('Nouveau groupe') : trad('Nouvelle conversation')"></h3>
                <button type="button" @click="modal=false" class="btn-ghost p-1">✕</button>
            </div>
            <div class="flex gap-2 mb-3">
                <button type="button" @click="groupe=false;choisis=[]" :class="!groupe?'btn-primary':'btn-ghost'" class="flex-1 text-sm"><x-icon name="message" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Privée') }}</button>
                <button type="button" @click="groupe=true" :class="groupe?'btn-primary':'btn-ghost'" class="flex-1 text-sm"><x-icon name="users" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Groupe') }}</button>
            </div>
            <input x-show="groupe" type="text" x-model="nomGroupe" maxlength="100" class="input-field mb-2" placeholder="{{ __('Nom du groupe') }}">
            <div x-show="choisis.length" class="flex flex-wrap gap-1 mb-2">
                <template x-for="p in choisis" :key="p.id"><span class="text-xs px-2 py-1 rounded-full bg-surface"><span x-text="p.name"></span> <button type="button" @click="basculer(p)">✕</button></span></template>
            </div>
            <input type="search" x-model="cq" @input.debounce.300ms="contactsCharger()" class="input-field mb-2" placeholder="{{ __('Rechercher un membre (nom, @pseudo, e-mail)') }}" maxlength="100">
            <div class="flex-1 overflow-y-auto min-h-[8rem] border rounded-xl" style="border-color:var(--c-border)">
                <template x-for="u in contacts" :key="u.id">
                    <button type="button" @click="choisir(u)" class="w-full flex items-center gap-3 p-2.5 text-left hover:bg-surface">
                        <img :src="u.avatar_url||'/images/default-avatar.svg'" class="avatar avatar-sm">
                        <span class="flex-1 min-w-0"><span class="block text-sm font-semibold truncate" x-text="u.name"></span><span class="block text-xs text-muted" x-text="'@'+u.username+(u.is_friend?' · '+trad('ami'):'')"></span></span>
                        <span x-show="groupe && estChoisi(u)" class="text-primary">✓</span>
                    </button>
                </template>
                <p x-show="!contacts.length && !chargement" class="p-4 text-center text-sm text-muted" x-text="cq ? trad('Aucun membre trouvé.') : trad('Vous n\'avez pas encore d\'amis : recherchez un membre par son nom.')"></p>
            </div>
            <p class="text-sm text-red-600 mt-2" x-text="erreur" x-show="erreur"></p>
            <button x-show="groupe" type="button" class="btn-primary w-full mt-3" :disabled="occupe||!choisis.length||!nomGroupe.trim()" @click="creerGroupe()">{{ __('Créer le groupe') }}</button>
        </div>
    </div>
</div>
