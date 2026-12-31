{{-- Composant : Story Viewer fullscreen --}}
@props(['stories' => [], 'startGroupIndex' => 0])

<div x-data="storyViewer({{ json_encode($stories) }})"
     @open-story.window="open($event.detail.group, $event.detail.story || 0)"
     @open-highlight.window="openHighlight($event.detail.id)"
     x-bind:data-story-ouverte="isOpen ? '1' : false"
     x-cloak>

    <div x-show="isOpen && group"
         class="story-viewer-backdrop"
         @keydown.arrowleft.window="if(isOpen && !$event.target.closest('input,textarea,select,[contenteditable]')) prev()"
         @keydown.arrowright.window="if(isOpen && !$event.target.closest('input,textarea,select,[contenteditable]')) next()"
         @keydown.space.window="if(isOpen && !$event.target.closest('input,textarea,select,button,a,[contenteditable]')) { $event.preventDefault(); togglePause() }"
         @keydown.escape.window="if(isOpen) close()">

        {{-- Fond cliquable pour fermer --}}
        <div class="absolute inset-0" @click.self="close()"></div>

        {{-- Container story --}}
        <div class="relative w-full max-w-sm mx-auto h-full max-h-[90dvh] flex flex-col">

            {{-- Barres de progression --}}
            <div class="flex gap-1 p-3 absolute top-0 left-0 right-0 z-20">
                <template x-for="(s,i) in (group?.stories||[])" :key="i">
                    <div class="progress flex-1" style="background:rgba(255,255,255,.3)">
                        <div class="progress-bar"
                             style="background:white;transition:width linear"
                             :style="{
                                 width: i < storyIdx ? '100%' : i === storyIdx ? progress+'%' : '0%',
                                 transitionDuration: i === storyIdx && playing ? '50ms' : '0ms'
                             }"></div>
                    </div>
                </template>
            </div>

            {{-- Header auteur --}}
            <div class="flex items-center gap-3 p-3 pt-10 absolute top-0 left-0 right-0 z-20"
                 style="background:linear-gradient(to bottom,rgba(0,0,0,.6),transparent)">
                <img :src="group?.user?.avatar_url || '/images/default-avatar.svg'"
                     class="avatar avatar-sm" style="border-color:white">
                <div class="flex-1">
                    <p class="text-white text-sm font-semibold" x-text="group?.user?.full_name"></p>
                    <p class="text-white/70 text-xs" x-text="story?.created_at_human"></p>
                    <p class="text-white/90 text-xs font-semibold" x-show="story?.reshared" data-story-origine
                       x-text="'↻ ' + trad('Repartagé de') + ' ' + (story?.reshared?.auteur || '')"></p>
                </div>
                <button @click="togglePause()" class="text-white/80 hover:text-white">
                    <span x-text="playing ? 'II' : '▶'"></span>
                </button>
                <button @click="close()" class="text-white/80 hover:text-white text-xl leading-none ml-1">✕</button>
            </div>

            {{-- Média --}}
            <div class="flex-1 relative overflow-hidden rounded-2xl story-zone" style="background:#000" data-story-zone
                 @pointerdown="appui($event)" @pointerup="relache($event)" @pointercancel="annuleAppui()" @contextmenu.prevent>
                {{-- La vidéo n'existe dans la page que lorsque le lecteur est OUVERT par un clic : jamais de son au chargement du fil --}}
                <template x-if="isOpen && story?.type==='video' && story?.media_url">
                    {{-- « loop » : une vidéo plus courte que 30 s se répète jusqu'à la durée d'affichage du statut (30 à 90 s) --}}
                    <video :src="story.media_url" class="w-full h-full object-contain"
                           autoplay playsinline preload="auto" loop
                           @loadeddata="playing=true"
                           @loadedmetadata="if (isFinite($el.duration) && $el.duration > 0) curDur = Math.min(Math.max($el.duration * 1000, 30000), 90000)"
                           x-ref="videoEl"
                           x-effect="$el.isConnected && (playing ? $el.play().catch(()=>{ $el.muted = true; $el.play().catch(()=>{}) }) : $el.pause())"></video>
                </template>
                <template x-if="story?.type!=='video'">
                    <div class="w-full h-full flex items-center justify-center"
                         :style="story?.background_color ? `background:${story.background_color}` : 'background:#1c1e21'">
                        <img x-show="story?.media_url" :src="story?.media_url"
                             class="w-full h-full object-contain absolute inset-0">
                        <p x-show="story?.text_content"
                           class="relative z-10 text-white font-bold text-xl text-center px-6 leading-snug"
                           x-text="story?.text_content"
                           :style="story?.text_color ? `color:${story.text_color}` : ''"></p>
                        {{-- Publication partagée dans la story : carte cliquable --}}
                        <template x-if="story?.shared">
                            <a :href="story.shared.url" data-story-partage
                               class="relative z-10 block w-[86%] max-w-sm rounded-2xl overflow-hidden bg-white/95 text-left shadow-xl">
                                <img x-show="story.shared.image && !story.shared.video" :src="story.shared.image || null" alt="" class="w-full max-h-56 object-cover">
                                <template x-if="story.shared.video">
                                    <video :src="story.shared.video" :poster="story.shared.image || null" class="w-full max-h-72 object-contain bg-black" muted autoplay loop playsinline preload="metadata" data-story-video></video>
                                </template>
                                <span class="block p-3">
                                    <span class="flex items-center gap-2 mb-1">
                                        <img :src="story.shared.avatar" alt="" class="w-6 h-6 rounded-full object-cover">
                                        <b class="text-sm text-gray-900" x-text="story.shared.auteur"></b>
                                    </span>
                                    <span class="block text-sm text-gray-700 leading-snug" x-text="story.shared.texte"></span>
                                    <span class="block text-xs font-semibold mt-2" style="color:var(--c-primary)">{{ __('Voir la publication') }}</span>
                                </span>
                            </a>
                        </template>
                    </div>
                </template>
            </div>

            {{-- Footer --}}
            <div class="absolute bottom-0 left-0 right-0 p-4 z-20"
                 style="background:linear-gradient(to top,rgba(0,0,0,.6),transparent)">
                <template x-if="group?.is_me">
                    <button type="button" data-story-vues @click="ouvrirVues()" class="block w-full text-center text-white text-sm font-semibold py-2"><x-icon name="eye" class="inline-block w-[1.3em] h-[1.3em] align-[-0.3em]" /> <span x-text="story?.views_count||0"></span> {{ __('vue(s) · voir qui') }}</button>
                </template>
                <template x-if="!group?.is_me && !group?.is_highlight && story?.allow_reshare && story?.privacy === 'public' && !story?.reshared?.mien">
                    <div class="flex justify-center mb-2">
                        <button type="button" data-story-repartager @click="repartager()" :disabled="!!story?.repartage"
                                class="rounded-full bg-white/20 border border-white/30 px-4 py-1.5 text-white text-sm font-semibold">
                            <span x-text="story?.repartage ? '✓ ' + trad('Ajouté à votre statut') : '↻ ' + trad('Repartager dans mon statut')"></span>
                        </button>
                    </div>
                </template>
                <template x-if="!group?.is_me && !group?.is_highlight">
                    <div class="flex items-center gap-3">
                        <input type="text" placeholder="{{ __('Répondre…') }}" x-model="replyText" @focus="playing=false" @blur="playing=true" @keydown.enter.prevent="sendReply()"
                               class="flex-1 bg-white/20 border border-white/30 rounded-full px-4 py-2 text-white text-sm placeholder-white/60 outline-none focus:bg-white/30">
                        <button type="button" @click="sendReply('❤️')" class="text-white text-2xl hover:scale-110 transition-transform">❤️</button>
                        <span class="text-white text-xs" x-show="replySent" x-cloak>{{ __('Envoyé ✓') }}</span>
                    </div>
                </template>
            </div>

            {{-- Qui a vu mon statut : panneau qui monte du bas, le statut attend derrière --}}
            <div x-show="vues.ouvert" x-cloak data-story-panneau class="absolute inset-0 z-30 flex flex-col justify-end" style="background:rgba(0,0,0,.4)" @click.self="fermerVues()">
                <div class="card card-flush flex flex-col" style="max-height:70%;border-radius:1rem 1rem 0 0">
                    <div class="flex items-center justify-between p-3" style="border-bottom:1px solid var(--c-border)">
                        <b class="text-sm"><x-icon name="eye" class="inline-block w-[1.2em] h-[1.2em] align-[-0.25em]" /> <span x-text="trad('Vu par') + ' ' + (vues.total ?? '…')"></span></b>
                        <button type="button" @click="fermerVues()" class="text-lg leading-none" aria-label="{{ __('Fermer') }}">✕</button>
                    </div>
                    <div class="overflow-y-auto">
                        <p class="p-6 text-center text-sm text-muted" x-show="vues.total === 0">{{ __('Personne n\'a encore vu cette story.') }}</p>
                        <p class="p-6 text-center text-sm text-muted" x-show="vues.erreur">{{ __('Contenu indisponible') }}</p>
                        <template x-for="(v,i) in vues.liste" :key="i">
                            <a :href="v.url" class="flex items-center gap-3 p-3 hover:bg-hover">
                                <img :src="v.avatar" alt="" class="avatar avatar-sm">
                                <span class="flex-1 min-w-0">
                                    <b class="block text-sm truncate" x-text="v.nom"></b>
                                    <span class="block text-xs text-muted truncate" x-text="v.reponse ? v.reponse : v.quand"></span>
                                </span>
                            </a>
                        </template>
                        <a x-show="vues.total > vues.liste.length" :href="'/stories/'+story?.id+'/viewers'" class="block p-3 text-center text-sm text-primary">{{ __('Voir tout') }}</a>
                    </div>
                </div>
            </div>

            {{-- Navigation précédent --}}
            <button type="button" class="story-nav prev" @click="prev()" x-show="!isFirst" aria-label="{{ __('Statut précédent') }}">
                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="3">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7"/>
                </svg>
            </button>

            {{-- Navigation suivant --}}
            <button type="button" class="story-nav next" @click="next()" x-show="!isLast" aria-label="{{ __('Statut suivant') }}">
                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="3">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/>
                </svg>
            </button>

        </div>
    </div>

</div>
