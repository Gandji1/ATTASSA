{{-- Panneau « Informations » : contact ou groupe, médias, réglages de la discussion. --}}
<div x-data="convPanel({{ $conversation->id }}, {{ $estGroupe ? 'true' : 'false' }})" @ouvrir-infos.window="open=true; load()" @pins-changed.window="load()">
    <div x-show="open" x-cloak class="fixed inset-0 z-[110] flex justify-end" style="background:rgba(0,0,0,.4)" @click.self="open=false" @keydown.escape.window="open=false">
        <div class="w-full max-w-sm h-full overflow-y-auto wa-infos">
            <div class="flex items-center justify-between p-3"><h3 class="font-bold text-lg">{{ __('Informations') }}</h3><button type="button" class="wa-bouton" @click="open=false" aria-label="{{ __('Fermer') }}"><x-icon name="x" class="w-5 h-5" /></button></div>
            <div class="text-center px-4 pb-3">
                <img :src="info.avatar_url || @js($image)" src="{{ $image }}" alt="" class="w-24 h-24 rounded-full object-cover mx-auto">
                <p class="font-bold text-xl mt-2" x-text="info.other?.name || info.name">{{ $titre }}</p>
                <p class="text-sm text-muted" x-show="info.other" x-text="info.other ? '@' + info.other.username : ''"></p>
                <p class="text-sm text-muted" x-show="isGroup" x-text="trad('Groupe') + ' · ' + (info.members||[]).length + ' ' + trad('membres')"></p>
                @if($other)<a href="{{ url('/'.$other->username) }}" class="text-sm text-primary">{{ __('Voir le profil') }}</a>@endif
            </div>
            <p class="text-sm text-red-600 px-4 mb-2" x-text="err" x-show="err"></p>

            <div class="wa-bloc">
                <button type="button" @click="ouvrirMedias('medias')"><x-icon name="image" class="w-5 h-5" /> {{ __('Médias, liens et documents') }}</button>
                <a href="{{ route('messages.starred') }}"><x-icon name="star" class="w-5 h-5" /> {{ __('Messages importants') }}</a>
                <div x-show="medias.ouvert" class="px-3 pb-3">
                    <div class="wa-filtres mb-2">
                        <button type="button" class="wa-filtre" :class="medias.onglet==='medias'&&'est-choisi'" @click="ouvrirMedias('medias')">{{ __('Médias') }}</button>
                        <button type="button" class="wa-filtre" :class="medias.onglet==='docs'&&'est-choisi'" @click="ouvrirMedias('docs')">{{ __('Documents') }}</button>
                        <button type="button" class="wa-filtre" :class="medias.onglet==='liens'&&'est-choisi'" @click="ouvrirMedias('liens')">{{ __('Liens') }}</button>
                    </div>
                    <div class="grid grid-cols-3 gap-1" x-show="medias.onglet==='medias'">
                        <template x-for="m in medias.liste" :key="m.id">
                            <a :href="m.url" target="_blank" rel="noopener" class="wa-grille">
                                <template x-if="m.type!=='video'"><img :src="m.url" alt="" loading="lazy"></template>
                                <template x-if="m.type==='video'"><span class="wa-grille-video"><x-icon name="play" class="w-6 h-6" /></span></template>
                            </a>
                        </template>
                    </div>
                    <div x-show="medias.onglet!=='medias'">
                        <template x-for="m in medias.liste" :key="m.id">
                            <a :href="m.link || m.url" target="_blank" rel="noopener nofollow" class="block py-1.5 text-sm truncate underline" x-text="m.link || m.name || trad('Fichier')"></a>
                        </template>
                    </div>
                    <p class="text-sm text-muted text-center py-2" x-show="!medias.liste.length && !medias.charge">{{ __('Rien pour le moment.') }}</p>
                </div>
            </div>

            <div class="wa-bloc">
                <button type="button" @click="toggleMute()"><x-icon name="bell-off" class="w-5 h-5" /> <span x-text="info.is_muted ? trad('Réactiver les notifications') : trad('Mettre en sourdine')"></span></button>
                <div class="px-3 pb-2 flex gap-1" x-show="choixSourdine">
                    <button type="button" class="wa-filtre" @click="sourdine('8h')">{{ __('8 heures') }}</button>
                    <button type="button" class="wa-filtre" @click="sourdine('1w')">{{ __('1 semaine') }}</button>
                    <button type="button" class="wa-filtre" @click="sourdine('always')">{{ __('Toujours') }}</button>
                </div>
                <label class="wa-reglage"><x-icon name="clock" class="w-5 h-5" /><span class="flex-1">{{ __('Messages éphémères') }}</span>
                    <select class="input-field text-sm w-auto" :value="String(info.ephemeral_seconds || 0)" @change="reglage({ephemeral_seconds: Number($event.target.value)})" :disabled="isGroup && info.my_role!=='admin'">
                        <option value="0">{{ __('Désactivés') }}</option><option value="86400">{{ __('24 heures') }}</option><option value="604800">{{ __('7 jours') }}</option><option value="7776000">{{ __('90 jours') }}</option>
                    </select>
                </label>
                <button type="button" @click="toggle('pin')"><x-icon name="pin" class="w-5 h-5" /> <span x-text="info.is_pinned ? trad('Désépingler la discussion') : trad('Épingler la discussion')"></span></button>
                <button type="button" @click="toggle('favorite')"><x-icon name="star" class="w-5 h-5" /> <span x-text="info.is_favorite ? trad('Retirer des favoris') : trad('Ajouter aux favoris')"></span></button>
                <button type="button" @click="toggleArchive()"><x-icon name="folder" class="w-5 h-5" /> <span x-text="info.is_archived ? trad('Désarchiver') : trad('Archiver')"></span></button>
                <a href="{{ route('conversations.export', $conversation->id) }}" download><x-icon name="download" class="w-5 h-5" /> {{ __('Exporter la discussion') }}</a>
            </div>

            <template x-if="isGroup">
                <div class="px-4">
                    <div x-show="info.my_role==='admin'" class="space-y-2 mb-4 p-3 rounded-xl bg-surface">
                        <p class="text-xs font-semibold">{{ __('Réglages du groupe') }}</p>
                        <input type="text" x-model="form.name" maxlength="100" class="input-field text-sm" placeholder="{{ __('Nom du groupe') }}">
                        <textarea x-model="form.description" maxlength="500" rows="2" class="textarea-field text-sm" placeholder="{{ __('Description') }}"></textarea>
                        <input type="file" accept="image/png,image/jpeg,image/webp" x-ref="avatar" class="text-xs">
                        <button type="button" class="btn-primary w-full text-sm" @click="save()">{{ __('Enregistrer') }}</button>
                        <label class="flex items-center gap-2 text-sm"><input type="checkbox" :checked="info.admins_only" @change="reglage({admins_only: $event.target.checked})"> {{ __('Seuls les administrateurs envoient des messages') }}</label>
                    </div>
                    <p x-show="info.description" class="text-sm text-muted mb-3" x-text="info.description"></p>
                    <div x-show="info.invite_url" class="mb-4 p-3 rounded-xl bg-surface">
                        <p class="text-xs font-semibold mb-1">{{ __('Lien d\'invitation') }}</p>
                        <input type="text" readonly :value="info.invite_url" class="input-field text-xs" @focus="$event.target.select()">
                        <div class="flex gap-2 mt-2">
                            <button type="button" class="btn-ghost flex-1 text-xs" @click="navigator.clipboard.writeText(info.invite_url);toast(trad('Lien copié'),'success')">{{ __('Copier') }}</button>
                            <button type="button" class="btn-ghost flex-1 text-xs" @click="if(confirm(trad('L\'ancien lien ne fonctionnera plus. Continuer ?')))resetLink()">{{ __('Régénérer') }}</button>
                        </div>
                    </div>
                    <div x-show="info.my_role==='admin'" class="mb-4">
                        <p class="text-xs font-semibold mb-1">{{ __('Ajouter des membres') }}</p>
                        <input type="search" x-model="cq" @input.debounce.300ms="loadContacts()" @focus="loadContacts()" class="input-field text-sm" placeholder="{{ __('Rechercher un membre') }}" maxlength="100">
                        <div class="max-h-40 overflow-y-auto mt-1">
                            <template x-for="u in contacts" :key="u.id">
                                <button type="button" class="w-full flex items-center gap-2 p-2 text-left hover:bg-surface rounded-lg" @click="addMember(u)">
                                    <img :src="u.avatar_url||'/images/default-avatar.svg'" class="avatar avatar-sm"><span class="text-sm flex-1 truncate" x-text="u.name"></span><span class="text-primary text-xs">{{ __('Ajouter') }}</span>
                                </button>
                            </template>
                        </div>
                    </div>
                    <p class="text-xs font-semibold mb-1" x-text="trad('Membres')+' ('+(info.members||[]).length+')'"></p>
                    <template x-for="m in (info.members||[])" :key="m.id">
                        <div class="flex items-center gap-2 py-1.5">
                            <img :src="m.avatar_url||'/images/default-avatar.svg'" class="avatar avatar-sm">
                            <a :href="'/'+m.username" class="text-sm flex-1 truncate hover:underline" x-text="m.name+(m.is_me?' ('+trad('vous')+')':'')"></a>
                            <span x-show="m.role==='admin'" class="text-[10px] px-1.5 py-0.5 rounded-full bg-primary/10 text-primary">{{ __('Admin') }}</span>
                            <template x-if="info.my_role==='admin' && !m.is_me">
                                <span class="flex gap-1">
                                    <button type="button" class="text-xs text-primary" @click="setRole(m, m.role==='admin'?'member':'admin')" x-text="m.role==='admin'?trad('Rétrograder'):trad('Promouvoir')"></button>
                                    <button type="button" class="text-xs text-red-500" @click="if(confirm(trad('Retirer ce membre du groupe ?')))removeMember(m)">{{ __('Retirer') }}</button>
                                </span>
                            </template>
                        </div>
                    </template>
                </div>
            </template>

            <div class="wa-bloc">
                <button type="button" class="text-red-500" @click="effacer(false)"><x-icon name="ban" class="w-5 h-5" /> {{ __('Effacer les messages') }}</button>
                <button type="button" class="text-red-500" @click="effacer(true)"><x-icon name="trash" class="w-5 h-5" /> {{ __('Supprimer la discussion') }}</button>
                @if($other)
                <button type="button" class="text-red-500" @click="bloquer()"><x-icon name="ban" class="w-5 h-5" /> <span x-text="info.other?.blocked ? trad('Débloquer') : trad('Bloquer')"></span></button>
                <button type="button" class="text-red-500" @click="window.reportContent(@js(\App\Models\User::class), {{ $other->id }})"><x-icon name="flag" class="w-5 h-5" /> {{ __('Signaler le contact') }}</button>
                @endif
                <button type="button" class="text-red-500" x-show="isGroup" @click="if(confirm(trad('Quitter ce groupe ?')))leave()"><x-icon name="log-out" class="w-5 h-5" /> {{ __('Quitter le groupe') }}</button>
            </div>
        </div>
    </div>
</div>
