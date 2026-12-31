{{-- Fenêtres de la discussion : menu d'un message, réactions, transfert, infos, suppression, aperçu avant envoi, visionneuse. --}}
<div class="wa-voile" x-show="menu" x-cloak @click.self="menu=null">
    <div class="wa-feuille">
        <div class="wa-reagir" x-show="menu && !menu.is_deleted_for_all">
            <template x-for="e in emojis" :key="e"><button type="button" :class="maReaction(menu)===e && 'est-choisi'" @click="react(menu, e)" x-text="e"></button></template>
            <button type="button" @click="plusReactions=!plusReactions" aria-label="{{ __('Autres réactions') }}">＋</button>
        </div>
        <div class="wa-emojis" x-show="plusReactions"><template x-for="e in palette" :key="e"><button type="button" @click="react(menu, e)" x-text="e"></button></template></div>
        <button type="button" x-show="menu && !menu.is_deleted_for_all" @click="repondre(menu)"><x-icon name="reply" class="w-5 h-5" /> {{ __('Répondre') }}</button>
        <button type="button" x-show="menu && transferable(menu)" @click="transfererOuvrir([menu])"><x-icon name="forward" class="w-5 h-5" /> {{ __('Transférer') }}</button>
        <button type="button" x-show="menu?.content && !menu?.is_deleted_for_all" @click="copier([menu])"><x-icon name="copy" class="w-5 h-5" /> {{ __('Copier') }}</button>
        <button type="button" x-show="menu && !menu.is_deleted_for_all" @click="important(menu)"><x-icon name="star" class="w-5 h-5" /> <span x-text="menu?.starred ? trad('Retirer des importants') : trad('Marquer important')"></span></button>
        <button type="button" x-show="menu && !menu.is_deleted_for_all && (!cfg.group || cfg.admin)" @click="epingler(menu)"><x-icon name="pin" class="w-5 h-5" /> <span x-text="estEpingle(menu) ? trad('Désépingler') : trad('Épingler')"></span></button>
        <button type="button" x-show="menu && !menu.is_deleted_for_all && (menu.type==='sticker' || menu.type==='gif')" @click="mettreDeCote(menu)"><x-icon name="smile" class="w-5 h-5" /> {{ __('Garder ce sticker') }}</button>
        <button type="button" x-show="menu && modifiable(menu)" @click="modifier(menu)"><x-icon name="pencil" class="w-5 h-5" /> {{ __('Modifier') }}</button>
        <button type="button" x-show="menu && mien(menu) && !menu.is_deleted_for_all && menu.type!=='call_log'" @click="infosMessage(menu)"><x-icon name="info" class="w-5 h-5" /> {{ __('Infos') }}</button>
        <button type="button" @click="selection=[menu.id]; menu=null"><x-icon name="check" class="w-5 h-5" /> {{ __('Sélectionner') }}</button>
        <button type="button" x-show="menu && !mien(menu) && !menu.is_deleted_for_all" @click="signaler(menu)"><x-icon name="flag" class="w-5 h-5" /> {{ __('Signaler') }}</button>
        <button type="button" class="text-red-500" @click="supprimerDemander([menu])" data-del-me><x-icon name="trash" class="w-5 h-5" /> {{ __('Supprimer') }}</button>
    </div>
</div>

<div class="wa-voile" x-show="suppression.length" x-cloak @click.self="suppression=[]">
    <div class="wa-feuille">
        <p class="wa-feuille-titre">{{ __('Supprimer le message ?') }}</p>
        <button type="button" class="text-red-500" x-show="suppressionPourTous()" @click="supprimer(true)" data-del-all><x-icon name="ban" class="w-5 h-5" /> {{ __('Supprimer pour tout le monde') }}</button>
        <button type="button" class="text-red-500" @click="supprimer(false)"><x-icon name="trash" class="w-5 h-5" /> {{ __('Supprimer pour moi') }}</button>
        <button type="button" @click="suppression=[]"><x-icon name="x" class="w-5 h-5" /> {{ __('Annuler') }}</button>
    </div>
</div>

<div class="wa-voile" x-show="reactionsVoir" x-cloak @click.self="reactionsVoir=null">
    <div class="wa-feuille">
        <p class="wa-feuille-titre">{{ __('Réactions') }}</p>
        <template x-for="r in (reactionsVoir?.reactions || [])" :key="r.user_id">
            <button type="button" @click="r.user_id===cfg.me && react(reactionsVoir, r.emoji)">
                <span class="text-xl" x-text="r.emoji"></span>
                <span class="flex-1 text-left" x-text="r.user_id===cfg.me ? trad('Vous (toucher pour retirer)') : nomDe(r.user_id)"></span>
            </button>
        </template>
    </div>
</div>

<div class="wa-voile" x-show="infos" x-cloak @click.self="infos=null">
    <div class="wa-feuille">
        <p class="wa-feuille-titre">{{ __('Infos du message') }}</p>
        <p class="px-4 text-xs text-muted"><span>{{ __('Envoyé') }}</span> <span x-text="quand(infos?.sent_at)"></span><span x-show="infos?.edited_at"> · <span>{{ __('modifié') }}</span> <span x-text="quand(infos?.edited_at)"></span></span></p>
        <template x-for="d in (infos?.recipients || [])" :key="d.id">
            <div class="flex items-center gap-3 px-4 py-2">
                <img :src="d.avatar_url || '/images/default-avatar.svg'" alt="" class="avatar avatar-sm">
                <span class="flex-1 min-w-0">
                    <strong class="block text-sm truncate" x-text="d.name"></strong>
                    <span class="block text-xs" x-show="d.opened_at"><span>{{ __('Ouvert') }}</span> <span x-text="quand(d.opened_at)"></span></span>
                    <span class="block text-xs" x-show="d.played_at"><span>{{ __('Écouté') }}</span> <span x-text="quand(d.played_at)"></span></span>
                    <span class="block text-xs"><span class="wa-lu-texte">{{ __('Lu') }}</span> <span x-text="d.read_at ? quand(d.read_at) : '—'"></span></span>
                    <span class="block text-xs text-muted"><span>{{ __('Distribué') }}</span> <span x-text="d.delivered_at ? quand(d.delivered_at) : trad('en attente')"></span></span>
                </span>
            </div>
        </template>
    </div>
</div>

<div class="wa-voile" x-show="transfert.ouvert" x-cloak @click.self="transfert.ouvert=false">
    <div class="wa-feuille">
        <p class="wa-feuille-titre">{{ __('Transférer à…') }}</p>
        <input type="search" x-model="transfert.q" class="wa-recherche mx-4" placeholder="{{ __('Rechercher') }}">
        <div class="max-h-72 overflow-y-auto">
            <template x-for="c in transfert.liste.filter(c => c.name.toLowerCase().includes(transfert.q.toLowerCase()))" :key="c.id">
                <button type="button" @click="transfererCocher(c.id)">
                    <img :src="c.avatar" alt="" class="avatar avatar-sm"><span class="flex-1 text-left truncate" x-text="c.name"></span>
                    <span class="wa-rond" :class="transfert.choisis.includes(c.id) && 'est-coche'"></span>
                </button>
            </template>
        </div>
        <button type="button" class="btn-primary mx-4 my-2 justify-center" :disabled="!transfert.choisis.length || transfert.envoi" @click="transferer()">{{ __('Envoyer') }} <span x-show="transfert.choisis.length" x-text="'('+transfert.choisis.length+')'"></span></button>
    </div>
</div>

<div class="wa-voile" x-show="contact.ouvert" x-cloak @click.self="contact.ouvert=false">
    <div class="wa-feuille">
        <p class="wa-feuille-titre">{{ __('Partager un contact') }}</p>
        <input type="search" x-model="contact.q" @input.debounce.300ms="contactsCharger()" class="wa-recherche mx-4" placeholder="{{ __('Rechercher un membre') }}" maxlength="100">
        <div class="max-h-72 overflow-y-auto">
            <template x-for="u in contact.liste" :key="u.id">
                <button type="button" @click="contactEnvoyer(u)"><img :src="u.avatar_url || '/images/default-avatar.svg'" alt="" class="avatar avatar-sm"><span class="flex-1 text-left truncate" x-text="u.name"></span></button>
            </template>
        </div>
    </div>
</div>

<div class="wa-voile" x-show="sondage.ouvert" x-cloak @click.self="sondage.ouvert=false">
    <div class="wa-feuille px-4 pb-3">
        <p class="wa-feuille-titre">{{ __('Créer un sondage') }}</p>
        <input type="text" x-model="sondage.question" class="input-field" maxlength="255" placeholder="{{ __('Posez une question') }}">
        <template x-for="(o,n) in sondage.options" :key="n">
            <input type="text" x-model="sondage.options[n]" @input="sondageAjuster()" class="input-field mt-2" maxlength="100" :placeholder="trad('Option')+' '+(n+1)">
        </template>
        <label class="flex items-center gap-2 text-sm my-3"><input type="checkbox" x-model="sondage.multiple"> {{ __('Autoriser plusieurs réponses') }}</label>
        <button type="button" class="btn-primary justify-center" @click="sondageEnvoyer()">{{ __('Envoyer') }}</button>
    </div>
</div>

{{-- Aperçu avant envoi : légende, vue unique --}}
<div class="wa-apercu-envoi" x-show="envoi.length" x-cloak>
    <div class="flex items-center gap-2 p-3">
        <button type="button" class="wa-bouton text-white" @click="envoiAnnuler()" aria-label="{{ __('Annuler') }}"><x-icon name="x" class="w-6 h-6" /></button>
        <span class="flex-1 text-white font-semibold" x-text="envoi.length > 1 ? envoi.length + ' ' + trad('fichiers') : (envoi[0]?.file.name || '')"></span>
        <button type="button" class="wa-unique" x-show="envoi.length===1 && envoi[0]?.visuel" :class="vueUnique && 'est-active'" @click="vueUnique=!vueUnique" :aria-pressed="vueUnique">① {{ __('Vue unique') }}</button>
    </div>
    <div class="flex-1 min-h-0 flex items-center justify-center p-2">
        <template x-if="envoi[envoiRang]?.type==='image'"><img :src="envoi[envoiRang].url" alt="" class="max-h-full max-w-full object-contain"></template>
        <template x-if="envoi[envoiRang]?.type==='video'"><video :src="envoi[envoiRang].url" controls playsinline class="max-h-full max-w-full"></video></template>
        <template x-if="envoi[envoiRang] && !envoi[envoiRang].visuel"><div class="text-white text-center"><x-icon name="file" class="w-16 h-16 mx-auto" /><p x-text="envoi[envoiRang].file.name"></p><p class="text-sm opacity-70" x-text="poids(envoi[envoiRang].file.size)"></p></div></template>
    </div>
    <div class="flex gap-2 justify-center px-3 overflow-x-auto" x-show="envoi.length>1">
        <template x-for="(f,n) in envoi" :key="n">
            <button type="button" class="wa-vignette" :class="n===envoiRang && 'est-choisie'" @click="envoiRang=n">
                <template x-if="f.type==='image'"><img :src="f.url" alt=""></template>
                <template x-if="f.type!=='image'"><x-icon name="file" class="w-6 h-6 text-white" /></template>
            </button>
        </template>
    </div>
    <div class="flex items-end gap-2 p-3">
        <textarea x-model="legende" rows="1" class="wa-legende" placeholder="{{ __('Ajouter une légende') }}" x-show="!vueUnique"></textarea>
        <span class="flex-1 text-white text-sm" x-show="vueUnique">{{ __('Le destinataire ne pourra l\'ouvrir qu\'une fois.') }}</span>
        <button type="button" class="wa-envoyer" @click="envoiConfirmer()" aria-label="{{ __('Envoyer') }}"><x-icon name="send" class="w-5 h-5" /></button>
    </div>
</div>

{{-- Visionneuse plein écran --}}
<div class="wa-visionneuse" x-show="vue" x-cloak @click.self="vueFermer()" @contextmenu="vue?.unique && $event.preventDefault()" @touchstart.passive="vueX=$event.touches[0].clientX" @touchend="vueGlisse($event)">
    <div class="flex items-center gap-2 p-3 text-white">
        <button type="button" class="wa-bouton text-white" @click="vueFermer()" aria-label="{{ __('Fermer') }}"><x-icon name="arrow-left" class="w-6 h-6" /></button>
        <span class="flex-1 min-w-0"><strong class="block truncate" x-text="vue?.nom"></strong><span class="text-xs opacity-70" x-text="quand(vue?.date)"></span></span>
        <a class="wa-bouton text-white" x-show="vue && !vue.unique" :href="vue?.url" download aria-label="{{ __('Télécharger') }}"><x-icon name="download" class="w-6 h-6" /></a>
    </div>
    <div class="flex-1 min-h-0 flex items-center justify-center" @click.self="vueFermer()">
        <template x-if="vue && vue.type==='image'"><img :src="vue.url" alt="" class="max-h-full max-w-full object-contain select-none" draggable="false"></template>
        <template x-if="vue && vue.type==='video'"><video :src="vue.url" controls autoplay playsinline class="max-h-full max-w-full" controlslist="nodownload"></video></template>
    </div>
    <p class="text-center text-white p-3 text-sm" x-text="vue?.legende"></p>
</div>
