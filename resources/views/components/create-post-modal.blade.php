{{-- Composant : Modal Création de Publication --}}
<div x-data="createPost()" @open-post-modal.window="open_modal()">

    {{-- Trigger box (fil d'actualité) --}}
    <div class="card p-3 mb-4">
        <div class="flex items-center gap-3">
            <img src="{{ auth()->user()->avatar_url }}" class="avatar avatar-md flex-shrink-0">
            <button @click="open_modal()"
                    class="flex-1 text-left px-4 py-2.5 rounded-full text-muted text-sm font-medium transition hover:bg-hover border"
                    style="border-color:var(--c-border)">
                {{ __('feed.whats_on_your_mind', ['name' => auth()->user()->first_name]) }}
            </button>
        </div>
        <div class="flex gap-1 mt-3 pt-3 border-t" style="border-color:var(--c-border)">
            @foreach([['tab'=>'photo','icon'=>'image','label'=>'Photo','color'=>'text-green-600'],['tab'=>'video','icon'=>'video','label'=>'Vidéo','color'=>'text-red-500'],['tab'=>'audio','icon'=>'music','label'=>'Audio','color'=>'text-purple-500'],['tab'=>'feeling','icon'=>'smile','label'=>'Humeur','color'=>'text-yellow-500'],['tab'=>'checkin','icon'=>'map-pin','label'=>'Lieu','color'=>'text-blue-500']] as $a)
            <button @click="open_modal();choisirOnglet('{{ $a['tab'] }}', true)" class="flex items-center gap-1.5 flex-1 justify-center py-2 rounded-lg hover:bg-hover transition text-sm font-semibold {{ $a['color'] }}">
                <x-icon :name="$a['icon']" class="w-5 h-5" />
                <span class="hidden sm:inline text-muted font-medium">{{ $a['label'] }}</span>
            </button>
            @endforeach
        </div>
    </div>

    {{-- MODAL PRINCIPALE --}}
    <div x-show="open" x-cloak class="modal-backdrop" @keydown.escape.window="close()">
        <div class="modal modal-md" @click.outside="close()">

            {{-- Header --}}
            <div class="modal-header">
                <div class="w-8"></div>
                <h2 class="modal-title">{{ __('feed.create_post') }}</h2>
                <button @click="close()" class="btn-close" aria-label="{{ __('Fermer') }}"><x-icon name="x" class="w-5 h-5" /></button>
            </div>

            {{-- Auteur + confidentialité --}}
            <div class="flex items-center gap-3 px-4 pt-4">
                <img src="{{ auth()->user()->avatar_url }}" class="avatar avatar-lg">
                <div>
                    <p class="font-bold">{{ auth()->user()->full_name }}</p>
                    <select x-model="privacy" class="select text-xs mt-1 w-auto py-1 px-2 h-auto" style="border-radius:.5rem">
                        <option value="public">{{ __('app.public') }}</option>
                        <option value="friends">{{ __('app.friends') }}</option>
                        <option value="only_me">{{ __('app.only_me') }}</option>
                    </select>
                </div>
            </div>

            {{-- Onglets de type --}}
            <div class="flex gap-1 px-4 pt-3 border-b pb-3 overflow-x-auto no-scroll" style="border-color:var(--c-border)">
                @foreach([['t'=>'text','icon'=>'text','label'=>'Texte'],['t'=>'photo','icon'=>'image','label'=>'Photo'],['t'=>'video','icon'=>'video','label'=>'Vidéo'],['t'=>'audio','icon'=>'music','label'=>'Audio'],['t'=>'feeling','icon'=>'smile','label'=>'Humeur'],['t'=>'poll','icon'=>'chart','label'=>'Sondage'],['t'=>'checkin','icon'=>'map-pin','label'=>'Lieu'],['t'=>'gif','icon'=>'gif','label'=>'GIF']] as $t)
                <button @click="choisirOnglet('{{ $t['t'] }}')"
                        :class="tab==='{{ $t['t'] }}' ? 'bg-primary text-white' : 'bg-hover text-muted hover:bg-border'"
                        class="flex items-center gap-1 px-3 py-1.5 rounded-full text-xs font-semibold whitespace-nowrap transition flex-shrink-0">
                    <x-icon :name="$t['icon']" class="w-4 h-4" /> {{ $t['label'] }}
                </button>
                @endforeach
            </div>

            {{-- Corps du modal --}}
            <div class="px-4 py-3">
                {{-- Zone texte --}}
                <div :class="bgColor ? 'rounded-xl p-4 text-white text-center text-lg font-bold min-h-24' : ''"
                     :style="bgColor ? `background:${bgColor}` : ''">
                    <textarea x-ref="textarea" x-model="content"
                              :placeholder="tab==='poll' ? @js(__('Question du sondage…')) : @js(__('feed.post_placeholder'))"
                              :class="bgColor ? 'bg-transparent text-white placeholder-white/70 text-center' : ''"
                              class="w-full resize-none outline-none bg-transparent text-base min-h-[5rem] leading-relaxed"
                              @input="$el.style.height='auto';$el.style.height=$el.scrollHeight+'px'; detectMention($el)"
                              @keydown="mentionKey($event)" @click="detectMention($el)" @blur="setTimeout(() => mention.open = false, 150)"></textarea>

                    {{-- Suggestions @ : amis, abonnés, tout le monde, puis membres --}}
                    <div x-show="mention.open" x-cloak class="mt-1 rounded-xl border shadow-lg overflow-hidden text-left text-sm"
                         style="background:var(--c-card);border-color:var(--c-border);color:var(--c-text)" role="listbox">
                        <template x-for="(it, i) in mention.items" :key="it.word + i">
                            <button type="button" @mousedown.prevent="pickMention(it)" role="option"
                                    class="w-full flex items-center gap-2 px-3 py-2 text-left hover:bg-primary/10"
                                    :class="i === mention.idx ? 'bg-primary/10' : ''">
                                <template x-if="it.group"><span class="w-8 h-8 rounded-full bg-primary/15 text-primary flex items-center justify-center shrink-0">
                                    <template x-if="it.word==='amis'"><x-icon name="users" class="w-4 h-4" /></template>
                                    <template x-if="it.word==='public'"><x-icon name="megaphone" class="w-4 h-4" /></template>
                                    <template x-if="it.word!=='amis' && it.word!=='public'"><x-icon name="users" class="w-4 h-4" /></template>
                                </span></template>
                                <template x-if="!it.group"><img :src="it.avatar" alt="" class="w-8 h-8 rounded-full object-cover shrink-0"></template>
                                <span class="min-w-0"><span class="block font-semibold truncate" x-text="it.label"></span><span class="block text-xs text-muted truncate" x-text="it.group ? '@' + it.word + ' · ' + it.hint : it.hint"></span></span>
                            </button>
                        </template>
                    </div>

                    {{-- Compteur caractères --}}
                    <div x-show="content.length > 100" class="flex justify-end mt-1" x-cloak>
                        <div class="relative w-8 h-8">
                            <svg class="w-full h-full -rotate-90" viewBox="0 0 32 32">
                                <circle cx="16" cy="16" r="14" fill="none" stroke="var(--c-border)" stroke-width="3"/>
                                <circle cx="16" cy="16" r="14" fill="none"
                                        :stroke="charPct>=100?'var(--c-danger)':charPct>=85?'var(--c-warning)':'var(--c-primary)'"
                                        stroke-width="3"
                                        :stroke-dasharray="`${charPct*0.88} 88`"/>
                            </svg>
                            <span x-show="charPct>=85"
                                  class="absolute inset-0 flex items-center justify-center text-[9px] font-bold"
                                  :class="charPct>=100?'text-danger':'text-muted'"
                                  x-text="charLimit-charCount"></span>
                        </div>
                    </div>
                </div>

                {{-- Fonds colorés --}}
                <div x-show="tab==='text' && !files.length" class="flex gap-2 flex-wrap mt-2" x-cloak>
                    <button @click="bgColor=''" class="w-8 h-8 rounded-full border-2 border-muted bg-card" :class="!bgColor?'ring-2 ring-primary':''"></button>
                    @foreach(['#F97316','#1877F2','#8B5CF6','#10B981','#EF4444','#F59E0B','linear-gradient(135deg,#F97316,#1877F2)','linear-gradient(135deg,#8B5CF6,#EC4899)','linear-gradient(135deg,#10B981,#3B82F6)','#1C1E21'] as $c)
                    <button @click="bgColor='{{ $c }}'"
                            :class="bgColor==='{{ $c }}'?'ring-2 ring-offset-1 ring-primary scale-110':''"
                            class="w-8 h-8 rounded-full transition-transform"
                            style="background:{{ $c }}"></button>
                    @endforeach
                </div>

                {{-- Photos : sélection de fichiers --}}
                <div x-show="tab==='photo'" x-cloak>
                    <input x-ref="photoInput" type="file" accept="image/*" multiple class="hidden" @change="onFileChange($event)">
                    <input x-ref="photoCapture" type="file" accept="image/*" capture="environment" class="hidden" @change="onFileChange($event)">

                    {{-- Premier cadre : enregistrement direct (appareil photo) ; second : parcourir la galerie --}}
                    <div x-show="!files.length" class="grid grid-cols-2 gap-2 mt-2">
                        <button type="button" @click="$refs.photoCapture.click()" data-photo-camera
                                class="rounded-xl border-2 border-dashed p-5 text-center hover:border-primary hover:bg-primary/5 transition"
                                style="border-color:var(--c-border)">
                            <x-icon name="camera" class="w-9 h-9 mx-auto mb-2 text-red-500" :stroke="1.5" />
                            <p class="font-semibold text-sm">{{ __('Enregistrement direct') }}</p>
                            <p class="text-xs text-muted mt-1">{{ __('Avec l\'appareil photo') }}</p>
                        </button>
                        <button type="button" @click="$refs.photoInput.click()" data-photo-galerie
                                @dragover.prevent @dragenter.prevent="$el.classList.add('border-primary')"
                                @dragleave="$el.classList.remove('border-primary')"
                                @drop.prevent="onFileChange({target:{files:$event.dataTransfer.files}})"
                                class="rounded-xl border-2 border-dashed p-5 text-center hover:border-primary hover:bg-primary/5 transition"
                                style="border-color:var(--c-border)">
                            <x-icon name="image" class="w-9 h-9 mx-auto mb-2 text-green-600" :stroke="1.5" />
                            <p class="font-semibold text-sm">{{ __('Parcourir') }}</p>
                            <p class="text-xs text-muted mt-1">{{ __('Galerie · jusqu\'à') }} {{ \App\Services\MediaService::limits()['files'] }} {{ __('fichiers') }}</p>
                        </button>
                    </div>
                    <div x-show="files.length && type==='photo'" class="mt-3 grid gap-2" :class="previews.length===1?'grid-cols-1':previews.length===2?'grid-cols-2':'grid-cols-3'" x-cloak>
                        <template x-for="(p,i) in previews" :key="i">
                            <div class="relative rounded-xl overflow-hidden" :class="previews.length===1?'aspect-16-9':'aspect-1-1'">
                                <img :src="p.url" x-show="p.url" class="w-full h-full object-cover" alt="">
                                <button @click.stop="removeFile(i)" class="absolute top-1 right-1 w-7 h-7 bg-black/60 text-white rounded-full flex items-center justify-center hover:bg-black/80 transition" aria-label="{{ __('Retirer') }}"><x-icon name="x" class="w-4 h-4" /></button>
                            </div>
                        </template>
                        <button x-show="previews.length < 10" @click="$refs.photoInput.click()"
                                class="aspect-1-1 border-2 border-dashed rounded-xl flex items-center justify-center text-3xl text-muted hover:border-primary hover:text-primary transition"
                                style="border-color:var(--c-border)" aria-label="{{ __('Ajouter une photo') }}">+</button>
                    </div>
                </div>

                {{-- Vidéo : enregistrer avec la caméra, ou choisir un fichier --}}
                <div x-show="tab==='video'" x-cloak class="mt-2">
                    <input x-ref="videoInput" type="file" accept="video/*" multiple class="hidden" @change="onFileChange($event)">

                    {{-- Choix : enregistrer / fichier --}}
                    <div x-show="rec.state==='idle' && !files.length" class="grid grid-cols-2 gap-2" data-video-choix>
                        <button type="button" @click="openRecorder('video')" class="rounded-xl border-2 border-dashed p-5 text-center hover:border-primary hover:bg-primary/5 transition" style="border-color:var(--c-border)">
                            <x-icon name="record" class="w-9 h-9 mx-auto mb-2 text-red-500" :stroke="1.5" />
                            <p class="font-semibold text-sm">{{ __('Enregistrement direct') }}</p>
                            <p class="text-xs text-muted mt-1">{{ __('Avec la caméra de cet appareil') }}</p>
                        </button>
                        <button type="button" @click="$refs.videoInput.click()" class="rounded-xl border-2 border-dashed p-5 text-center hover:border-primary hover:bg-primary/5 transition" style="border-color:var(--c-border)">
                            <x-icon name="upload" class="w-9 h-9 mx-auto mb-2 text-muted" :stroke="1.5" />
                            <p class="font-semibold text-sm">{{ __('Parcourir') }}</p>
                            <p class="text-xs text-muted mt-1">{{ __('Galerie · plusieurs vidéos possibles') }}</p>
                        </button>
                        <a href="{{ route('reels.create') }}" class="col-span-2 flex items-center gap-3 rounded-xl p-3 bg-hover hover:bg-primary/5 transition text-sm" data-open-studio>
                            <span class="w-10 h-10 rounded-full bg-primary/10 text-primary flex items-center justify-center shrink-0"><x-icon name="sliders" class="w-5 h-5" /></span>
                            <span class="min-w-0"><b class="block">{{ __('Studio de montage') }}</b><span class="text-xs text-muted">{{ __('Volume, filtres, vitesse, texte, autocollants, portrait ou paysage') }}</span></span>
                        </a>
                    </div>

                    {{-- Caméra --}}
                    <div x-show="rec.mode==='video' && ['ready','recording','paused','countdown'].includes(rec.state)" x-cloak>
                        <div class="relative rounded-xl overflow-hidden bg-black" :style="recFrameStyle()" data-rec-frame>
                            <video x-ref="recPreview" class="w-full h-full object-cover" :class="rec.facing==='user' ? '-scale-x-100' : ''" muted playsinline autoplay></video>
                            <div x-show="rec.grid" x-cloak class="absolute inset-0 pointer-events-none" style="background-image:linear-gradient(to right,transparent calc(33.33% - .5px),rgba(255,255,255,.55) calc(33.33% - .5px),rgba(255,255,255,.55) calc(33.33% + .5px),transparent calc(33.33% + .5px),transparent calc(66.66% - .5px),rgba(255,255,255,.55) calc(66.66% - .5px),rgba(255,255,255,.55) calc(66.66% + .5px),transparent calc(66.66% + .5px)),linear-gradient(to bottom,transparent calc(33.33% - .5px),rgba(255,255,255,.55) calc(33.33% - .5px),rgba(255,255,255,.55) calc(33.33% + .5px),transparent calc(33.33% + .5px),transparent calc(66.66% - .5px),rgba(255,255,255,.55) calc(66.66% - .5px),rgba(255,255,255,.55) calc(66.66% + .5px),transparent calc(66.66% + .5px))" data-rec-grid></div>
                            <div x-show="rec.state==='countdown'" x-cloak class="absolute inset-0 flex items-center justify-center bg-black/35"><span class="text-white font-bold" style="font-size:5rem" x-text="rec.count"></span></div>
                            <div x-show="rec.state==='recording' || rec.state==='paused'" class="absolute top-3 left-3 flex items-center gap-2 px-2.5 py-1 rounded-full bg-black/60 text-white text-xs font-semibold tabular-nums">
                                <span class="w-2 h-2 rounded-full" :class="rec.state==='paused' ? 'bg-yellow-400' : 'bg-red-500 animate-pulse'"></span><span x-text="(rec.state==='paused' ? 'Pause · ' : '') + recClock"></span>
                            </div>
                            <div class="absolute top-14 right-3 flex flex-col gap-2" data-rec-tools>
                                <button type="button" @click="rec.grid=!rec.grid" class="w-9 h-9 rounded-full text-white flex items-center justify-center" :class="rec.grid ? 'bg-primary' : 'bg-black/60'" aria-label="{{ __('Grille de cadrage') }}" title="{{ __('Grille de cadrage') }}" data-rec-tool-grid><x-icon name="grid" class="w-4 h-4" /></button>
                                <button type="button" x-show="rec.hasTorch" x-cloak @click="recTorch()" class="w-9 h-9 rounded-full flex items-center justify-center" :class="rec.torch ? 'bg-yellow-400 text-black' : 'bg-black/60 text-white'" aria-label="{{ __('Lampe torche') }}" title="{{ __('Lampe torche') }}" data-rec-tool-torch><x-icon name="bolt" class="w-4 h-4" /></button>
                            </div>
                            <div x-show="rec.zoomMax > rec.zoomMin" x-cloak class="absolute left-3 right-3 bottom-3 flex items-center gap-2 text-white text-xs" data-rec-zoom>
                                <span x-text="rec.zoom.toFixed(1) + '×'" style="min-width:2.2rem"></span>
                                <input type="range" class="flex-1" :min="rec.zoomMin" :max="rec.zoomMax" :step="rec.zoomStep" :value="rec.zoom" @input="recZoom($event.target.value)" aria-label="{{ __('Zoom') }}">
                            </div>
                            <button type="button" x-show="rec.state==='ready'" @click="flipCamera()" class="absolute top-3 right-3 w-9 h-9 rounded-full bg-black/60 text-white flex items-center justify-center" aria-label="{{ __('Changer de caméra') }}"><x-icon name="flip" class="w-5 h-5" /></button>
                            <div x-show="rec.state==='recording' || rec.state==='paused'" class="absolute bottom-0 left-0 h-1 bg-red-500" :style="`width:${(rec.secs/rec.max)*100}%`"></div>
                        </div>
                        <div x-show="rec.state==='ready'" class="mt-3" data-rec-orientation>
                            <p class="text-xs text-muted mb-1.5">{{ __('Format') }}</p>
                            <div class="flex gap-1.5">
                                <button type="button" @click="setRecOrient('portrait')" :class="rec.orient==='portrait' ? 'bg-primary text-white' : 'bg-hover text-muted'" class="px-3 py-1.5 rounded-full text-xs font-semibold transition inline-flex items-center gap-1.5" data-orient="portrait"><svg viewBox="0 0 24 24" class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2"><rect x="7" y="2.5" width="10" height="19" rx="2"/></svg> {{ __('Portrait') }}</button>
                                <button type="button" @click="setRecOrient('landscape')" :class="rec.orient==='landscape' ? 'bg-primary text-white' : 'bg-hover text-muted'" class="px-3 py-1.5 rounded-full text-xs font-semibold transition inline-flex items-center gap-1.5" data-orient="landscape"><svg viewBox="0 0 24 24" class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2"><rect x="2.5" y="7" width="19" height="10" rx="2"/></svg> {{ __('Paysage') }}</button>
                            </div>
                            <p class="text-xs mt-1.5" style="color:#b45309" x-show="recMismatch" x-cloak data-orient-hint x-text="rec.orient==='landscape' ? 'Votre caméra filme en portrait : tournez votre téléphone sur le côté pour filmer en paysage.' : 'Votre caméra filme en paysage : tenez votre téléphone droit pour filmer en portrait.'"></p>
                        </div>
                        <div x-show="rec.state==='ready'" class="mt-3" data-rec-timer>
                            <p class="text-xs text-muted mb-1.5">{{ __('Minuteur avant l\'enregistrement') }}</p>
                            <div class="flex gap-1.5 flex-wrap">
                                <template x-for="d in [[0,trad('Aucun')],[3,'3 s'],[5,'5 s'],[10,'10 s']]" :key="d[0]">
                                    <button type="button" @click="setRecDelay(d[0])" :class="rec.delay===d[0] ? 'bg-primary text-white' : 'bg-hover text-muted'" class="px-3 py-1.5 rounded-full text-xs font-semibold transition" x-text="d[1]"></button>
                                </template>
                            </div>
                        </div>
                        <div x-show="rec.state==='ready'" class="mt-3">
                            <p class="text-xs text-muted mb-1.5">{{ __('Durée maximale') }}</p>
                            <div class="flex gap-1.5 flex-wrap">
                                <template x-for="d in durations" :key="d.s">
                                    <button type="button" @click="rec.max=d.s" :class="rec.max===d.s ? 'bg-primary text-white' : 'bg-hover text-muted'" class="px-3 py-1.5 rounded-full text-xs font-semibold transition" x-text="d.l"></button>
                                </template>
                            </div>
                        </div>
                        <div class="flex items-center justify-center gap-3 mt-3">
                            <button type="button" x-show="rec.state==='ready'" @click="startRec()" class="btn btn-lg flex items-center gap-2 text-white" style="background:#EF4444"><x-icon name="record" class="w-5 h-5" /> {{ __('Démarrer') }}</button>
                            <button type="button" x-show="rec.state==='recording'" @click="pauseRec()" class="btn btn-lg flex items-center gap-2 btn-secondary" data-rec-pause><x-icon name="pause" class="w-5 h-5" /> {{ __('Pause') }}</button>
                            <button type="button" x-show="rec.state==='paused'" x-cloak @click="resumeRec()" class="btn btn-lg flex items-center gap-2 btn-secondary" data-rec-resume><x-icon name="play" class="w-5 h-5" /> {{ __('Reprendre') }}</button>
                            <button type="button" x-show="rec.state==='countdown'" x-cloak @click="stopRec()" class="btn btn-lg btn-secondary">{{ __('Annuler') }}</button>
                            <button type="button" x-show="rec.state==='recording' || rec.state==='paused'" @click="stopRec()" class="btn btn-lg flex items-center gap-2 text-white" style="background:#1C1E21"><x-icon name="stop" class="w-5 h-5" /> {{ __('Terminer') }}</button>
                        </div>
                    </div>

                    {{-- Erreur --}}
                    <div x-show="rec.state==='error' && rec.mode==='video'" x-cloak class="rounded-xl border p-4 text-sm" style="border-color:var(--c-danger);color:var(--c-danger)">
                        <p x-text="rec.error"></p>
                        <div class="flex gap-2 mt-3">
                            <button type="button" class="btn btn-sm btn-secondary" @click="openRecorder('video')">{{ __('Réessayer') }}</button>
                            <button type="button" class="btn btn-sm btn-secondary" @click="rec.state='idle'; $refs.videoInput.click()">{{ __('Choisir un fichier') }}</button>
                        </div>
                    </div>

                    {{-- Aperçu de la vidéo prête --}}
                    <div x-show="files.length && type==='video'" x-cloak>
                        <template x-for="(p,i) in previews" :key="'v'+i">
                            <div class="relative rounded-xl overflow-hidden bg-black" style="cursor:pointer" @click="trimToggle()">
                                <video :src="p.url" class="w-full" style="max-height:55vh" playsinline preload="metadata"
                                       @loadedmetadata="trimInit($el)" @timeupdate="trimTick($el)" @play="trim.playing=true" @pause="trim.playing=false" @ended="trim.playing=false"></video>
                                <span x-show="!trim.playing" class="absolute inset-0 flex items-center justify-center pointer-events-none">
                                    <span class="flex items-center justify-center rounded-full" style="width:3.6rem;height:3.6rem;background:rgba(0,0,0,.55);color:#fff"><x-icon name="play" class="w-7 h-7" /></span>
                                </span>
                            </div>
                        </template>
                        @include('partials.trim-bar')
                        <div class="flex gap-2 mt-2">
                            <button type="button" class="btn btn-sm btn-secondary flex items-center gap-1.5" x-show="rec.mode==='video'" @click="redoRec()"><x-icon name="flip" class="w-4 h-4" /> {{ __('Recommencer') }}</button>
                            <button type="button" class="btn btn-sm btn-secondary" @click="removeAllFiles(); rec.state='idle'; rec.mode=''">{{ __('Retirer') }}</button>
                        </div>
                    </div>
                </div>

                {{-- Audio : fichier (tous formats) ou enregistrement micro, avec pochette --}}
                <div x-show="tab==='audio'" x-cloak class="mt-2">
                    <input x-ref="audioInput" type="file" accept="audio/*,.mp3,.wav,.wave,.m4a,.aac,.ogg,.oga,.opus,.flac,.weba,.wma,.amr,.aif,.aiff,.mid,.midi,.3gp,.mka,.ac3,.caf" class="hidden" @change="onFileChange($event)">
                    <input x-ref="coverInput" type="file" accept="image/*" class="hidden" @change="onCoverChange($event)">

                    <div x-show="rec.state==='idle' && !files.length" class="grid grid-cols-2 gap-2">
                        <button type="button" @click="openRecorder('audio')" class="rounded-xl border-2 border-dashed p-5 text-center hover:border-primary hover:bg-primary/5 transition" style="border-color:var(--c-border)">
                            <x-icon name="mic" class="w-9 h-9 mx-auto mb-2 text-red-500" :stroke="1.5" />
                            <p class="font-semibold text-sm">{{ __('Enregistrement direct') }}</p>
                            <p class="text-xs text-muted mt-1">{{ __('Enregistrer ma voix avec le micro') }}</p>
                        </button>
                        <button type="button" @click="$refs.audioInput.click()" class="rounded-xl border-2 border-dashed p-5 text-center hover:border-primary hover:bg-primary/5 transition" style="border-color:var(--c-border)">
                            <x-icon name="music" class="w-9 h-9 mx-auto mb-2 text-purple-500" :stroke="1.5" />
                            <p class="font-semibold text-sm">{{ __('Parcourir') }}</p>
                            <p class="text-xs text-muted mt-1">{{ __('MP3 · WAV · M4A · AAC · OGG · FLAC…') }}</p>
                        </button>
                    </div>

                    {{-- Micro --}}
                    <div x-show="rec.mode==='audio' && (rec.state==='ready' || rec.state==='recording')" x-cloak class="rounded-xl border p-5 text-center" style="border-color:var(--c-border)">
                        <div class="w-16 h-16 mx-auto rounded-full flex items-center justify-center text-white" :class="rec.state==='recording' ? 'animate-pulse' : ''" style="background:#EF4444"><x-icon name="mic" class="w-8 h-8" /></div>
                        <p class="mt-2 text-sm font-semibold tabular-nums" x-text="rec.state==='recording' ? recClock : 'Prêt à enregistrer'"></p>
                        <div x-show="rec.state==='ready'" class="flex gap-1.5 flex-wrap justify-center mt-3">
                            <template x-for="d in durations" :key="'a'+d.s">
                                <button type="button" @click="rec.max=d.s" :class="rec.max===d.s ? 'bg-primary text-white' : 'bg-hover text-muted'" class="px-3 py-1.5 rounded-full text-xs font-semibold transition" x-text="d.l"></button>
                            </template>
                        </div>
                        <div class="mt-3">
                            <button type="button" x-show="rec.state==='ready'" @click="startRec()" class="btn btn-lg inline-flex items-center gap-2 text-white" style="background:#EF4444"><x-icon name="record" class="w-5 h-5" /> {{ __('Démarrer') }}</button>
                            <button type="button" x-show="rec.state==='recording'" @click="stopRec()" class="btn btn-lg inline-flex items-center gap-2 text-white" style="background:#1C1E21"><x-icon name="stop" class="w-5 h-5" /> {{ __('Terminer') }}</button>
                        </div>
                    </div>

                    <div x-show="rec.state==='error' && rec.mode==='audio'" x-cloak class="rounded-xl border p-4 text-sm" style="border-color:var(--c-danger);color:var(--c-danger)">
                        <p x-text="rec.error"></p>
                        <div class="flex gap-2 mt-3">
                            <button type="button" class="btn btn-sm btn-secondary" @click="openRecorder('audio')">{{ __('Réessayer') }}</button>
                            <button type="button" class="btn btn-sm btn-secondary" @click="rec.state='idle'; $refs.audioInput.click()">{{ __('Choisir un fichier') }}</button>
                        </div>
                    </div>

                    {{-- Fichier prêt + pochette --}}
                    <div x-show="files.length && type==='audio'" x-cloak>
                        <div class="flex items-center gap-3 p-3 rounded-xl border" style="border-color:var(--c-border)">
                            <button type="button" @click="$refs.coverInput.click()" class="relative w-20 h-20 rounded-xl overflow-hidden flex-shrink-0 flex flex-col items-center justify-center text-white text-[11px] font-semibold gap-1" style="background:linear-gradient(135deg,var(--c-primary,#F97316),#8B5CF6)" aria-label="{{ __('Choisir une pochette') }}">
                                <img x-show="coverUrl" :src="coverUrl" class="absolute inset-0 w-full h-full object-cover" alt="">
                                <template x-if="!coverUrl"><span class="flex flex-col items-center gap-1"><x-icon name="image" class="w-6 h-6" />{{ __('Pochette') }}</span></template>
                            </button>
                            <div class="flex-1 min-w-0">
                                <p class="text-sm font-semibold truncate" x-text="previews[0]?.name"></p>
                                <p class="text-xs text-muted" x-text="previews[0] ? (previews[0].size>=1048576 ? (previews[0].size/1048576).toFixed(1)+' Mo' : Math.max(1,Math.round(previews[0].size/1024))+' Ko') : ''"></p>
                                <audio :src="previews[0]?.url" controls class="w-full mt-1.5 h-9"></audio>
                            </div>
                        </div>
                        <div class="flex gap-2 mt-2 flex-wrap">
                            <button type="button" class="btn btn-sm btn-secondary" @click="$refs.coverInput.click()" x-text="coverUrl ? 'Changer la pochette' : 'Ajouter une pochette (miniature)'"></button>
                            <button type="button" class="btn btn-sm btn-secondary" x-show="coverUrl" @click="removeCover()">{{ __('Retirer la pochette') }}</button>
                            <button type="button" class="btn btn-sm btn-secondary" x-show="rec.mode==='audio'" @click="redoRec()">{{ __('Recommencer') }}</button>
                            <button type="button" class="btn btn-sm btn-secondary" @click="removeAllFiles(); rec.state='idle'; rec.mode=''">{{ __('Retirer') }}</button>
                        </div>
                    </div>
                </div>

                {{-- Humeur / Feeling --}}
                <div x-show="tab==='feeling'" class="mt-3" x-cloak>
                    <p class="text-sm font-medium text-muted mb-2">{{ __('Comment vous sentez-vous ?') }}</p>
                    <div class="grid grid-cols-4 gap-2">
                        @foreach([['😊','Heureux'],['😍','Amoureux'],['😂','Amusé'],['😎','Cool'],['🙏','Reconnaissant'],['💪','Motivé'],['😴','Fatigué'],['😢','Triste'],['😡','En colère'],['🤔','Pensif'],['🥳','Fêtard'],['😰','Stressé']] as [$emoji,$label])
                        <button @click="feeling='{{ $label }}';feelingEmoji='{{ $emoji }}';tab='text'"
                                class="flex flex-col items-center gap-1 p-2 rounded-xl hover:bg-hover transition text-center">
                            <span class="text-2xl">{{ $emoji }}</span>
                            <span class="text-xs text-muted">{{ __($label) }}</span>
                        </button>
                        @endforeach
                    </div>
                </div>

                {{-- Sondage --}}
                <div x-show="tab==='poll'" class="mt-3 space-y-2" x-cloak>
                    <template x-for="(opt,i) in pollOptions" :key="i">
                        <div class="flex items-center gap-2">
                            <span class="w-6 h-6 rounded-full bg-primary text-white text-xs font-bold flex items-center justify-center flex-shrink-0" x-text="i+1"></span>
                            <input type="text" x-model="pollOptions[i]" :placeholder="`Option ${i+1}…`" class="input flex-1">
                            <button x-show="pollOptions.length>2" @click="removePollOption(i)" class="text-muted hover:text-danger transition text-xl leading-none">×</button>
                        </div>
                    </template>
                    <button x-show="pollOptions.length<6" @click="addPollOption()" class="text-primary text-sm font-semibold hover:underline mt-1">{{ __('+ Ajouter une option') }}</button>
                    <div>
                        <label class="input-label">{{ __('Date limite (optionnel)') }}</label>
                        <input type="datetime-local" x-model="pollEndsAt" class="input">
                    </div>
                    <label class="flex items-center gap-2 text-sm"><input type="checkbox" x-model="pollMultiple"> {{ __('Autoriser plusieurs réponses') }}</label>
                </div>

                {{-- Checkin --}}
                <div x-show="tab==='checkin'" class="mt-3" x-cloak>
                    <label class="input-label">{{ __('Où êtes-vous ?') }}</label>
                    <input type="text" x-model="location" placeholder="{{ __('Ville, lieu, pays…') }}" class="input">
                    <p class="text-xs text-muted mt-1">{{ __('Votre localisation sera affichée avec la publication.') }}</p>
                </div>

                {{-- Humeur affichée --}}
                <div x-show="feeling" class="mt-2 text-sm font-medium text-muted" x-cloak>
                    {{ __('Se sent') }} <span class="font-bold" x-text="feelingEmoji+' '+feeling"></span>
                    <button @click="feeling='';feelingEmoji=''" class="ml-2 text-xs text-danger hover:underline">×</button>
                </div>

                {{-- Téléchargement : l'auteur décide si les autres peuvent télécharger son fichier (photo, vidéo, audio, enregistrement) --}}
                <label x-show="files.length && ['photo','video','audio'].includes(type)" x-cloak class="flex items-start gap-3 mt-4 p-3 rounded-xl cursor-pointer" style="background:var(--c-hover)" data-allow-download>
                    <input type="checkbox" x-model="allowDownload" class="mt-1">
                    <span class="text-sm"><b>{{ __('Autoriser le téléchargement') }}</b><br><span class="text-muted text-xs" x-text="allowDownload ? 'Les membres pourront télécharger ce fichier depuis la publication.' : 'Le bouton Télécharger sera retiré et le fichier ne pourra pas être enregistré depuis la plateforme.'"></span></span>
                </label>

                {{-- Qualité diffusée d'une vidéo : « Standard » reste le réglage habituel --}}
                <div x-show="aUneVideo" x-cloak class="mt-4" data-video-quality>
                    <p class="text-sm font-semibold mb-1.5">{{ __('Qualité de la vidéo diffusée') }}</p>
                    <div class="flex flex-wrap gap-1.5">
                        @foreach(['eco' => [__('Économique'), '360p'], 'standard' => [__('Standard'), '480p'], 'hd' => [__('HD'), '720p'], 'fhd' => [__('Full HD'), '1080p']] as $cle => [$nom, $points])
                        <button type="button" class="quick-ask" :class="{ 'is-on': videoQuality === '{{ $cle }}' }" :aria-pressed="videoQuality === '{{ $cle }}'"
                                @click="videoQuality = '{{ $cle }}'" data-quality-choice="{{ $cle }}">{{ $nom }} · {{ $points }}</button>
                        @endforeach
                    </div>
                    <p class="text-muted text-xs mt-1.5" x-text="videoQuality === 'eco' ? trad('Très légère : environ 4 Mo par minute au plus pour ceux qui regardent.') : videoQuality === 'hd' ? trad('Image nette : jusqu\'à 15 Mo par minute pour ceux qui regardent.') : videoQuality === 'fhd' ? trad('La plus nette : jusqu\'à 28 Mo par minute. L\'envoi et la préparation sont plus longs.') : trad('Recommandée : environ 5 Mo par minute au plus pour ceux qui regardent.')"></p>
                </div>

                {{-- Domaine d'intérêt de la publication : sert à la ranger (Sport, Musique, Business…) et à la montrer aux bonnes personnes.
                     La liste reste repliée ; on la touche pour choisir, puis on la referme sur son choix. --}}
                @php $sujets = collect(config('targeting.interests'))->map(fn ($s) => __($s[0])); @endphp
                <div class="mt-4" data-sujets>
                    <button type="button" class="flex items-center justify-between gap-3 w-full p-3 rounded-xl text-left" style="background:var(--c-hover)"
                            @click="sujetsOuverts = !sujetsOuverts" :aria-expanded="sujetsOuverts" data-sujets-toggle>
                        <span class="text-sm font-semibold">{{ __('Domaine d\'intérêt') }} <span class="text-muted font-normal text-xs" x-show="!category">{{ __('(facultatif)') }}</span></span>
                        <span class="flex items-center gap-2 text-sm">
                            <span class="font-semibold text-primary" x-show="category" x-text="({{ \Illuminate\Support\Js::from($sujets) }})[category] || ''" data-sujet-choisi></span>
                            <span class="text-muted" x-text="sujetsOuverts ? '▴' : '▾'"></span>
                        </span>
                    </button>
                    <div x-show="sujetsOuverts" x-cloak class="mt-2" data-sujets-liste>
                        <p class="text-muted text-xs mb-2">{{ __('Les personnes qui aiment ce sujet verront davantage votre publication, et elle apparaîtra dans le fil «') }} {{ \Illuminate\Support\Arr::first(config('targeting.interests'))[0] }} {{ __('» et les autres sujets.') }}</p>
                        <div class="flex flex-wrap gap-1.5">
                            @foreach(config('targeting.interests') as $cle => $sujet)
                            <button type="button" class="quick-ask" :class="{ 'is-on': category === '{{ $cle }}' }"
                                    @click="category = (category === '{{ $cle }}' ? '' : '{{ $cle }}')">{{ __($sujet[0]) }}</button>
                            @endforeach
                        </div>
                        <button type="button" class="text-primary text-sm font-semibold mt-2" @click="sujetsOuverts = false" data-sujets-ok>{{ __('Valider le choix') }}</button>
                    </div>
                </div>

                {{-- Programmer la parution : on écrit maintenant, ça paraît à l'heure choisie --}}
                <div class="mt-4">
                    <label class="flex items-start gap-2 cursor-pointer">
                        <input type="checkbox" x-model="programmer" class="mt-1">
                        <span class="text-sm"><b>{{ __('Programmer la parution') }}</b><br>
                            <span class="text-muted text-xs">{{ __('Écrivez maintenant, la publication paraîtra à la date et à l\'heure que vous choisissez.') }}</span>
                        </span>
                    </label>
                    <div x-show="programmer" x-cloak class="mt-2">
                        <input type="datetime-local" x-model="scheduledAt" class="input-field" aria-label="{{ __('Date et heure de parution') }}"
                               min="{{ now()->addMinutes(5)->format('Y-m-d\TH:i') }}">
                        <p class="text-muted text-xs mt-1">{{ __('Jusque-là, vous seul la voyez. Vos abonnés sont prévenus à l\'heure dite.') }}</p>
                    </div>
                </div>

                {{-- Contenu réservé aux adultes : l'auteur le déclare ; la publication ne sortira jamais publiquement --}}
                <label class="flex items-start gap-3 mt-3 p-3 rounded-xl cursor-pointer" style="background:var(--c-hover)" data-adulte>
                    <input type="checkbox" x-model="isSensitive" class="mt-1">
                    <span class="text-sm"><b>{{ __('Contenu réservé aux adultes') }}</b><br>
                        <span class="text-muted text-xs">{{ __('Cette publication n\'apparaîtra ni dans le fil public, ni dans la recherche, ni dans les hashtags. Seuls les membres majeurs qui ont activé ce centre d\'intérêt la verront, ainsi que les personnes à qui vous enverrez son lien.') }}</span>
                    </span>
                </label>

                {{-- Taguer des amis, localisation rapide --}}
                <div class="flex items-center gap-3 mt-4 pt-3 border-t flex-wrap" style="border-color:var(--c-border)">
                    <button class="flex items-center gap-1.5 text-sm font-semibold text-muted hover:text-primary transition">
                        <x-icon name="users" class="w-5 h-5" /> {{ __('Taguer') }}
                    </button>
                    <button @click="tab='checkin'" class="flex items-center gap-1.5 text-sm font-semibold text-muted hover:text-primary transition">
                        <x-icon name="map-pin" class="w-5 h-5" /> {{ __('Lieu') }}
                    </button>
                    <button @click="tab='feeling'" class="flex items-center gap-1.5 text-sm font-semibold text-muted hover:text-primary transition">
                        <x-icon name="smile" class="w-5 h-5" /> {{ __('Humeur') }}
                    </button>
                    <button @click="tab='gif'" class="flex items-center gap-1.5 text-sm font-semibold text-muted hover:text-primary transition">
                        <x-icon name="gif" class="w-5 h-5" /> {{ __('GIF') }}
                    </button>
                </div>
            </div>

            {{-- Footer --}}
            <div class="modal-footer" style="flex-direction:column;gap:0">
                <x-barre-envoi etat="barre" />
                <button @click="submit()" :disabled="!canSubmit"
                        class="btn btn-primary btn-full btn-lg"
                        :class="loading?'opacity-75':''">
                    <template x-if="loading">
                        <div class="spinner spinner-sm" style="border-top-color:white;border-color:rgba(255,255,255,.3)"></div>
                    </template>
                    <template x-if="!loading">
                        <span>{{ __('feed.publish') }}</span>
                    </template>
                </button>
            </div>

        </div>
    </div>
</div>
