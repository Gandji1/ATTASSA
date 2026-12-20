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
            @foreach([['tab'=>'photo','icon'=>'🖼️','label'=>'Photo','color'=>'text-green-600'],['tab'=>'video','icon'=>'🎬','label'=>'Vidéo','color'=>'text-red-500'],['tab'=>'feeling','icon'=>'😊','label'=>'Humeur','color'=>'text-yellow-500'],['tab'=>'checkin','icon'=>'📍','label'=>'Lieu','color'=>'text-blue-500']] as $a)
            <button @click="open_modal();tab='{{ $a['tab'] }}'" class="flex items-center gap-1.5 flex-1 justify-center py-2 rounded-lg hover:bg-hover transition text-sm font-semibold {{ $a['color'] }}">
                <span>{{ $a['icon'] }}</span>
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
                <button @click="close()" class="btn-close" aria-label="Fermer">✕</button>
            </div>

            {{-- Auteur + confidentialité --}}
            <div class="flex items-center gap-3 px-4 pt-4">
                <img src="{{ auth()->user()->avatar_url }}" class="avatar avatar-lg">
                <div>
                    <p class="font-bold">{{ auth()->user()->full_name }}</p>
                    <select x-model="privacy" class="select text-xs mt-1 w-auto py-1 px-2 h-auto" style="border-radius:.5rem">
                        <option value="public">🌍 {{ __('app.public') }}</option>
                        <option value="friends">👥 {{ __('app.friends') }}</option>
                        <option value="only_me">🔒 {{ __('app.only_me') }}</option>
                    </select>
                </div>
            </div>

            {{-- Onglets de type --}}
            <div class="flex gap-1 px-4 pt-3 border-b pb-3 overflow-x-auto no-scroll" style="border-color:var(--c-border)">
                @foreach([['t'=>'text','icon'=>'📝','label'=>'Texte'],['t'=>'photo','icon'=>'🖼️','label'=>'Photo'],['t'=>'video','icon'=>'🎬','label'=>'Vidéo'],['t'=>'feeling','icon'=>'😊','label'=>'Humeur'],['t'=>'poll','icon'=>'📊','label'=>'Sondage'],['t'=>'checkin','icon'=>'📍','label'=>'Lieu'],['t'=>'gif','icon'=>'🎞️','label'=>'GIF']] as $t)
                <button @click="tab='{{ $t['t'] }}'"
                        :class="tab==='{{ $t['t'] }}' ? 'bg-primary text-white' : 'bg-hover text-muted hover:bg-border'"
                        class="flex items-center gap-1 px-3 py-1.5 rounded-full text-xs font-semibold whitespace-nowrap transition flex-shrink-0">
                    <span>{{ $t['icon'] }}</span> {{ $t['label'] }}
                </button>
                @endforeach
            </div>

            {{-- Corps du modal --}}
            <div class="px-4 py-3">
                {{-- Zone texte --}}
                <div :class="bgColor ? 'rounded-xl p-4 text-white text-center text-lg font-bold min-h-24' : ''"
                     :style="bgColor ? `background:${bgColor}` : ''">
                    <textarea x-ref="textarea" x-model="content"
                              :placeholder="tab==='poll' ? 'Question du sondage…' : '{{ __('feed.post_placeholder') }}'"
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
                                <template x-if="it.group"><span class="w-8 h-8 rounded-full bg-primary/15 text-primary flex items-center justify-center shrink-0" x-text="it.word==='amis' ? '👥' : it.word==='public' ? '📢' : '🔔'"></span></template>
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

                {{-- Upload photos/vidéos --}}
                <div x-show="tab==='photo'||tab==='video'" x-cloak>
                    <div x-show="!files.length"
                         @click="$refs.fileInput.click()"
                         @dragover.prevent @dragenter.prevent="$el.classList.add('border-primary')"
                         @dragleave="$el.classList.remove('border-primary')"
                         @drop.prevent="onFileChange({target:{files:$event.dataTransfer.files}})"
                         class="border-2 border-dashed rounded-xl p-8 text-center cursor-pointer hover:border-primary hover:bg-primary/5 transition-all mt-2"
                         style="border-color:var(--c-border)">
                        <span class="text-4xl block mb-2" x-text="tab==='video'?'🎬':'🖼️'"></span>
                        <p class="font-semibold text-sm">Glissez ou cliquez pour ajouter</p>
                        <p class="text-xs text-muted mt-1" x-text="tab==='video'?'MP4 · WebM · max 500 Mo':'JPG · PNG · GIF · max 10 Mo · jusqu\'à 10 fichiers'"></p>
                    </div>
                    <input x-ref="fileInput" type="file" :accept="tab==='video'?'video/*':'image/*'" :multiple="tab!=='video'" class="hidden" @change="onFileChange($event)">

                    {{-- Prévisualisations --}}
                    <div x-show="files.length" class="mt-3 grid gap-2" :class="previews.length===1?'grid-cols-1':previews.length===2?'grid-cols-2':'grid-cols-3'" x-cloak>
                        <template x-for="(p,i) in previews" :key="i">
                            <div class="relative rounded-xl overflow-hidden" :class="previews.length===1?'aspect-16-9':'aspect-1-1'">
                                <template x-if="p.type.startsWith('video')">
                                    <video :src="p.url" class="w-full h-full object-cover"></video>
                                </template>
                                <template x-if="!p.type.startsWith('video')">
                                    <img :src="p.url" class="w-full h-full object-cover">
                                </template>
                                <button @click.stop="removeFile(i)"
                                        class="absolute top-1 right-1 w-7 h-7 bg-black/60 text-white rounded-full text-xs font-bold hover:bg-black/80 transition">✕</button>
                            </div>
                        </template>
                        <button x-show="previews.length < 10 && tab==='photo'"
                                @click="$refs.fileInput.click()"
                                class="aspect-1-1 border-2 border-dashed rounded-xl flex items-center justify-center text-3xl text-muted hover:border-primary hover:text-primary transition"
                                style="border-color:var(--c-border)">+</button>
                    </div>
                </div>

                {{-- Humeur / Feeling --}}
                <div x-show="tab==='feeling'" class="mt-3" x-cloak>
                    <p class="text-sm font-medium text-muted mb-2">Comment vous sentez-vous ?</p>
                    <div class="grid grid-cols-4 gap-2">
                        @foreach([['😊','Heureux'],['😍','Amoureux'],['😂','Amusé'],['😎','Cool'],['🙏','Reconnaissant'],['💪','Motivé'],['😴','Fatigué'],['😢','Triste'],['😡','En colère'],['🤔','Pensif'],['🥳','Fêtard'],['😰','Stressé']] as [$emoji,$label])
                        <button @click="feeling='{{ $label }}';feelingEmoji='{{ $emoji }}';tab='text'"
                                class="flex flex-col items-center gap-1 p-2 rounded-xl hover:bg-hover transition text-center">
                            <span class="text-2xl">{{ $emoji }}</span>
                            <span class="text-xs text-muted">{{ $label }}</span>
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
                    <button x-show="pollOptions.length<6" @click="addPollOption()" class="text-primary text-sm font-semibold hover:underline mt-1">+ Ajouter une option</button>
                    <div>
                        <label class="input-label">Date limite (optionnel)</label>
                        <input type="datetime-local" x-model="pollEndsAt" class="input">
                    </div>
                    <label class="flex items-center gap-2 text-sm"><input type="checkbox" x-model="pollMultiple"> Autoriser plusieurs réponses</label>
                </div>

                {{-- Checkin --}}
                <div x-show="tab==='checkin'" class="mt-3" x-cloak>
                    <label class="input-label">Où êtes-vous ?</label>
                    <input type="text" x-model="location" placeholder="Ville, lieu, pays…" class="input">
                    <p class="text-xs text-muted mt-1">Votre localisation sera affichée avec la publication.</p>
                </div>

                {{-- Humeur affichée --}}
                <div x-show="feeling" class="mt-2 text-sm font-medium text-muted" x-cloak>
                    Se sent <span class="font-bold" x-text="feelingEmoji+' '+feeling"></span>
                    <button @click="feeling='';feelingEmoji=''" class="ml-2 text-xs text-danger hover:underline">×</button>
                </div>

                {{-- Taguer des amis, localisation rapide --}}
                <div class="flex items-center gap-3 mt-4 pt-3 border-t flex-wrap" style="border-color:var(--c-border)">
                    <button class="flex items-center gap-1.5 text-sm font-semibold text-muted hover:text-primary transition">
                        <span class="text-lg">👥</span> Taguer
                    </button>
                    <button @click="tab='checkin'" class="flex items-center gap-1.5 text-sm font-semibold text-muted hover:text-primary transition">
                        <span class="text-lg">📍</span> Lieu
                    </button>
                    <button @click="tab='feeling'" class="flex items-center gap-1.5 text-sm font-semibold text-muted hover:text-primary transition">
                        <span class="text-lg">😊</span> Humeur
                    </button>
                    <button @click="tab='gif'" class="flex items-center gap-1.5 text-sm font-semibold text-muted hover:text-primary transition">
                        <span class="text-lg">🎞️</span> GIF
                    </button>
                </div>
            </div>

            {{-- Footer --}}
            <div class="modal-footer">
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
