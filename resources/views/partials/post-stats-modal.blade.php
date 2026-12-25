{{-- Panneau « Statistiques » d'une publication (ouvert par le bouton 📊 sous la publication) --}}
<div x-data="postStats()" x-cloak @open-post-stats.window="open($event.detail.id)">
    <div x-show="show" x-transition.opacity class="modal-backdrop" style="z-index:9990" role="dialog" aria-modal="true" aria-labelledby="post-stats-title" data-post-stats-modal @keydown.escape.window="show=false">
        <div class="modal" style="max-width:40rem;width:100%" @click.outside="show=false">
            <div class="modal-header flex items-center justify-between">
                <h2 id="post-stats-title" class="font-bold text-lg flex items-center gap-2"><x-icon name="chart" class="w-5 h-5" /> {{ __('Statistiques de la publication') }}</h2>
                <button class="btn btn-icon btn-ghost" @click="show=false" aria-label="{{ __('Fermer') }}">✕</button>
            </div>
            <div class="modal-body space-y-4" style="max-height:75vh;overflow:auto">
                <div x-show="loading" class="text-center text-muted py-8">{{ __('Chargement…') }}</div>
                <div x-show="error" class="alert alert-danger text-sm" x-text="error"></div>
                <template x-if="d">
                    <div class="space-y-4">
                        {{-- Portée --}}
                        <section>
                            <div class="text-xs font-semibold text-muted uppercase tracking-wide mb-1">{{ __('Portée') }}</div>
                            <div class="grid grid-cols-3 gap-2 text-center">
                                <div class="card card-body py-3"><div class="text-2xl font-black" x-text="n(d.reach.total)"></div><div class="text-[11px] text-muted">{{ __('personnes atteintes') }}</div></div>
                                <div class="card card-body py-3"><div class="text-2xl font-black text-primary" x-text="n(d.reach.organic)"></div><div class="text-[11px] text-muted">{{ __('organique') }}</div></div>
                                <div class="card card-body py-3"><div class="text-2xl font-black" style="color:#9333ea" x-text="n(d.reach.boosted)"></div><div class="text-[11px] text-muted">{{ __('boostée') }}</div></div>
                            </div>
                            <div x-show="d.reach.organic_share !== null" class="mt-2">
                                <div class="h-2 rounded-full overflow-hidden flex" style="background:#e5e7eb">
                                    <div class="h-full" style="background:var(--c-primary,#f97316)" :style="{width:(d.reach.organic_share||0)+'%'}"></div>
                                    <div class="h-full" style="background:#9333ea" :style="{width:(100-(d.reach.organic_share||0))+'%'}"></div>
                                </div>
                                <div class="text-[11px] text-muted mt-1"><span x-text="d.reach.organic_share"></span> {{ __('% de la portée est organique (gratuite), le reste vient du boost.') }}</div>
                            </div>
                            <div class="grid grid-cols-2 gap-2 mt-2 text-sm">
                                <div class="flex justify-between border rounded-lg px-3 py-1.5" style="border-color:var(--c-border)"><span class="text-muted">{{ __('Impressions') }}</span><b x-text="n(d.reach.impressions_total)"></b></div>
                                <div class="flex justify-between border rounded-lg px-3 py-1.5" style="border-color:var(--c-border)"><span class="text-muted">{{ __('Vues') }}</span><b x-text="n(d.reach.video_views)"></b></div>
                                <div class="flex justify-between border rounded-lg px-3 py-1.5" style="border-color:var(--c-border)"><span class="text-muted">{{ __('Dans votre réseau') }}</span><b x-text="n(d.reach.network.inside)"></b></div>
                                <div class="flex justify-between border rounded-lg px-3 py-1.5" style="border-color:var(--c-border)"><span class="text-muted">{{ __('Hors réseau') }}</span><b x-text="n(d.reach.network.outside)"></b></div>
                            </div>
                            {{-- Membres et visiteurs sans compte : les deux comptent dans la portée --}}
                            <div class="grid grid-cols-2 gap-2 mt-2 text-sm">
                                <div class="flex justify-between border rounded-lg px-3 py-1.5" style="border-color:var(--c-border)"><span class="text-muted">{{ __('Membres connectés') }}</span><b x-text="n(d.reach.members)"></b></div>
                                <div class="flex justify-between border rounded-lg px-3 py-1.5" style="border-color:var(--c-border)"><span class="text-muted">{{ __('Sans compte') }}</span><b x-text="n(d.reach.guests)"></b></div>
                            </div>
                            <div class="text-[11px] text-muted mt-1" x-show="d.reach.video_views_guests > 0">
                                {{ __('Sur') }} <span x-text="n(d.reach.video_views)"></span> {{ __('vues,') }} <b x-text="n(d.reach.video_views_guests)"></b> {{ __('viennent de personnes sans compte.
                                Seules les vues des membres entrent dans les gains de créateur.') }}
                            </div>
                        </section>

                        {{-- Temps de visionnage / d'écoute : la durée réellement jouée, pas le simple passage devant --}}
                        <section x-show="d.media_kind" x-cloak data-stats-watch>
                            <div class="text-xs font-semibold text-muted uppercase tracking-wide mb-1" x-text="d.media_kind === 'audio' ? @js(__('Durée d\'écoute (audio)')) : @js(__('Durée de visionnage (vidéo)'))"></div>
                            <div class="grid grid-cols-3 gap-2 text-center">
                                <div class="card card-body py-3"><div class="text-2xl font-black" x-text="d.watch_time.lisible"></div><div class="text-[11px] text-muted" x-text="d.media_kind === 'audio' ? @js(__('temps total écouté')) : @js(__('temps total regardé'))">{{ __('temps total regardé') }}</div></div>
                                <div class="card card-body py-3"><div class="text-2xl font-black" x-text="n(d.watch_time.minutes)"></div><div class="text-[11px] text-muted">{{ __('minutes') }}</div></div>
                                <div class="card card-body py-3"><div class="text-2xl font-black" x-text="d.watch_time.moyenne_lisible"></div><div class="text-[11px] text-muted">{{ __('par lecture') }}</div></div>
                            </div>
                            <div class="grid grid-cols-2 gap-2 mt-2 text-sm">
                                <div class="flex justify-between border rounded-lg px-3 py-1.5" style="border-color:var(--c-border)"><span class="text-muted" x-text="d.media_kind === 'audio' ? @js(__('Écoutes')) : @js(__('Lectures'))">{{ __('Lectures') }}</span><b x-text="n(d.watch_time.plays)"></b></div>
                                <div class="flex justify-between border rounded-lg px-3 py-1.5" style="border-color:var(--c-border)"><span class="text-muted">{{ __('Minutes des membres') }}</span><b x-text="n(Math.round(d.watch_time.member_seconds/60))"></b></div>
                            </div>
                            <div class="text-[11px] text-muted mt-1">{{ __('Seules les minutes des membres connectés comptent pour la rémunération.') }}</div>
                        </section>

                        {{-- Total de tous ses contenus : réservé à l'auteur --}}
                        <section x-show="d.global" x-cloak data-stats-global>
                            <div class="text-xs font-semibold text-muted uppercase tracking-wide mb-1">{{ __('Total de tous vos contenus') }}</div>
                            <template x-if="d.global">
                                <div class="grid grid-cols-2 gap-2 text-center">
                                    <div class="card card-body py-3"><div class="text-2xl font-black" x-text="n(d.global.video_minutes)"></div><div class="text-[11px] text-muted">{{ __('minutes de vidéos') }}</div></div>
                                    <div class="card card-body py-3"><div class="text-2xl font-black" x-text="n(d.global.video_views)"></div><div class="text-[11px] text-muted">{{ __('vues de vidéos') }}</div></div>
                                    <div class="card card-body py-3"><div class="text-2xl font-black" x-text="n(d.global.audio_minutes)"></div><div class="text-[11px] text-muted">{{ __('minutes d\'audios') }}</div></div>
                                    <div class="card card-body py-3"><div class="text-2xl font-black" x-text="n(d.global.audio_plays)"></div><div class="text-[11px] text-muted">{{ __('écoutes') }}</div></div>
                                </div>
                            </template>
                        </section>

                        {{-- Audience : abonnés / non-abonnés --}}
                        <section x-show="d.audience">
                            <div class="text-xs font-semibold text-muted uppercase tracking-wide mb-1">{{ __('Qui voit votre publication ?') }}</div>
                            <div class="card card-body py-3">
                                <div class="flex items-center gap-4">
                                    <svg viewBox="0 0 42 42" class="w-24 h-24 flex-shrink-0" role="img" aria-label="{{ __('Répartition de la portée organique') }}">
                                        <circle cx="21" cy="21" r="15.915" fill="none" stroke="#cbd5e1" stroke-width="6"></circle>
                                        <circle cx="21" cy="21" r="15.915" fill="none" stroke="#f97316" stroke-width="6" :stroke-dasharray="donut(d.audience.reach)+' '+(100-donut(d.audience.reach))" stroke-dashoffset="25"></circle>
                                        <text x="21" y="22.5" text-anchor="middle" font-size="7" font-weight="800" fill="currentColor" x-text="donut(d.audience.reach)+' %'"></text>
                                    </svg>
                                    <div class="flex-1 space-y-1.5 text-sm">
                                        <div class="flex items-center justify-between"><span class="flex items-center gap-2"><i class="inline-block w-3 h-3 rounded-full" style="background:#f97316"></i><span x-text="'Vu par des '+d.audience.label"></span></span><b x-text="n(d.audience.reach.followers)"></b></div>
                                        <div class="flex items-center justify-between"><span class="flex items-center gap-2"><i class="inline-block w-3 h-3 rounded-full" style="background:#cbd5e1"></i>{{ __('Vu par des non-abonnés') }}</span><b x-text="n(d.audience.reach.others)"></b></div>
                                        <div class="text-[11px] text-muted pt-1" x-show="d.audience.reached_pct !== null"><b x-text="d.audience.reached_pct+' %'"></b> {{ __('de vos') }} <span x-text="n(d.audience.base)"></span> <span x-text="d.audience.label"></span> {{ __('ont vu cette publication.') }}</div>
                                        <div class="text-[11px] text-muted pt-1" x-show="d.audience.reached_pct === null">{{ __('Vous n\'avez pas encore d\'') }}<span x-text="d.audience.label"></span> {{ __(': tout le trafic vient de personnes extérieures.') }}</div>
                                    </div>
                                </div>
                                <div class="mt-3 space-y-2">
                                    <template x-for="r in audRows()" :key="r.label">
                                        <div>
                                            <div class="flex justify-between text-xs mb-0.5"><span x-text="r.label"></span><span class="text-muted"><b x-text="n(r.f)"></b> {{ __('abonnés ·') }} <b x-text="n(r.o)"></b> {{ __('autres') }}</span></div>
                                            <div class="h-2 rounded-full overflow-hidden flex" style="background:#e5e7eb"><div class="h-full" style="background:#f97316" :style="{width:pct(r.f, r.f+r.o)+'%'}"></div><div class="h-full" style="background:#94a3b8" :style="{width:pct(r.o, r.f+r.o)+'%'}"></div></div>
                                        </div>
                                    </template>
                                </div>
                            </div>
                        </section>

                        {{-- Boost --}}
                        <section x-show="d.boost.count > 0">
                            <div class="text-xs font-semibold text-muted uppercase tracking-wide mb-1">{{ __('Boost') }} <span x-show="d.boost.active > 0" class="badge badge-success ml-1">{{ __('en cours') }}</span></div>
                            <div class="grid grid-cols-4 gap-2 text-center text-sm">
                                <div class="border rounded-lg py-2" style="border-color:var(--c-border)"><div class="font-bold" x-text="n(d.boost.impressions)"></div><div class="text-[10px] text-muted">{{ __('impressions') }}</div></div>
                                <div class="border rounded-lg py-2" style="border-color:var(--c-border)"><div class="font-bold" x-text="n(d.boost.clicks)"></div><div class="text-[10px] text-muted">{{ __('clics') }}<span x-show="d.boost.ctr!==null"> (<span x-text="d.boost.ctr"></span> %)</span></div></div>
                                <div class="border rounded-lg py-2" style="border-color:var(--c-border)"><div class="font-bold" x-text="n(d.boost.spent)+' XOF'"></div><div class="text-[10px] text-muted">{{ __('dépensé') }}</div></div>
                                <div class="border rounded-lg py-2" style="border-color:var(--c-border)"><div class="font-bold" x-text="d.boost.cpm===null?'—':n(d.boost.cpm)"></div><div class="text-[10px] text-muted">{{ __('pour 1 000 vues') }}</div></div>
                            </div>
                        </section>

                        {{-- Interactions --}}
                        <section>
                            <div class="text-xs font-semibold text-muted uppercase tracking-wide mb-1">{{ __('Interactions') }} <span x-show="d.interactions.rate!==null" class="normal-case font-normal">{{ __('· taux d\'engagement') }} <b x-text="d.interactions.rate+' %'"></b></span></div>
                            <div class="grid grid-cols-4 gap-2 text-center text-sm">
                                <div class="border rounded-lg py-2" style="border-color:var(--c-border)"><div class="font-bold" x-text="n(d.interactions.reactions_total)"></div><div class="text-[10px] text-muted">{{ __('réactions') }}</div></div>
                                <div class="border rounded-lg py-2" style="border-color:var(--c-border)"><div class="font-bold" x-text="n(d.interactions.comments)"></div><div class="text-[10px] text-muted">{{ __('commentaires') }}</div></div>
                                <div class="border rounded-lg py-2" style="border-color:var(--c-border)"><div class="font-bold" x-text="n(d.interactions.shares)"></div><div class="text-[10px] text-muted">{{ __('partages') }}</div></div>
                                <div class="border rounded-lg py-2" style="border-color:var(--c-border)"><div class="font-bold" x-text="n(d.interactions.saves)"></div><div class="text-[10px] text-muted">{{ __('favoris') }}</div></div>
                            </div>
                            <div class="flex flex-wrap gap-2 mt-2 text-sm" x-show="d.interactions.reactions_total > 0">
                                <template x-for="r in reactionList()" :key="r.type"><span class="badge badge-muted"><span x-text="r.emoji"></span> <b x-text="r.count"></b></span></template>
                            </div>
                        </section>

                        {{-- Courbes du trafic organique --}}
                        <section>
                            <div class="flex items-center justify-between mb-1 gap-2 flex-wrap">
                                <div class="text-xs font-semibold text-muted uppercase tracking-wide">{{ __('Trafic organique') }}</div>
                                <div class="flex gap-1 text-xs">
                                    <button class="px-2 py-0.5 rounded-full border" :class="view==='hours'?'bg-primary text-white':''" style="border-color:var(--c-border)" @click="view='hours'">{{ __('48 heures') }}</button>
                                    <template x-for="p in [7,14,30]" :key="p"><button class="px-2 py-0.5 rounded-full border" :class="view==='days'&&days===p?'bg-primary text-white':''" style="border-color:var(--c-border)" @click="view='days'; load(p)" x-text="p+' j'"></button></template>
                                </div>
                            </div>
                            <div class="flex gap-1 text-xs mb-2 flex-wrap" x-show="view==='days'">
                                <template x-for="m in metrics" :key="m.key"><button class="px-2 py-0.5 rounded-full" :class="metric===m.key?'bg-ink text-card':'bg-hover'" @click="metric=m.key" x-text="m.label"></button></template>
                            </div>
                            <div class="flex gap-1 text-xs mb-2" x-show="view==='hours'">
                                <button class="px-2 py-0.5 rounded-full" :class="!cumul?'bg-ink text-card':'bg-hover'" @click="cumul=false">{{ __('Par heure') }}</button>
                                <button class="px-2 py-0.5 rounded-full" :class="cumul?'bg-ink text-card':'bg-hover'" @click="cumul=true">{{ __('Cumulé') }}</button>
                            </div>
                            <div class="card card-body p-2" @mouseleave="hover=null" @touchend="">
                                <svg :viewBox="'0 0 '+G.w+' '+G.h" class="w-full" style="height:11rem;touch-action:pan-y" role="img" aria-label="{{ __('Courbe du trafic organique') }}" @mousemove="move($event)" @touchstart.passive="move($event)" @touchmove.passive="move($event)">
                                    <g x-html="gridSvg()"></g>
                                    <path :d="area('others')" fill="#94a3b8" fill-opacity=".18"></path>
                                    <path :d="area('followers')" fill="#f97316" fill-opacity=".20"></path>
                                    <path :d="line('others')" fill="none" stroke="#94a3b8" stroke-width="1.8" stroke-linejoin="round" stroke-linecap="round"></path>
                                    <path :d="line('followers')" fill="none" stroke="#f97316" stroke-width="1.8" stroke-linejoin="round" stroke-linecap="round"></path>
                                    <path :d="line('total')" fill="none" stroke="currentColor" stroke-opacity=".75" stroke-width="1.2" stroke-dasharray="3 2.5"></path>
                                    <g x-html="hoverSvg()"></g>
                                </svg>
                                <div class="flex justify-between text-[10px] text-muted px-1"><span x-text="rows()[0]?.label"></span><span x-text="rows()[Math.floor(rows().length/2)]?.label"></span><span x-text="rows()[rows().length-1]?.label"></span></div>
                                <div class="text-xs mt-2 px-1 min-h-[1.25rem]" x-show="hover!==null && rows()[hover]">
                                    <b x-text="rows()[hover]?.label"></b> ·
                                    <span style="color:#f97316">{{ __('abonnés') }} <b x-text="n(val(rows()[hover],'followers'))"></b></span> ·
                                    <span style="color:#64748b">{{ __('autres') }} <b x-text="n(val(rows()[hover],'others'))"></b></span> {{ __('·
                                    total') }} <b x-text="n(val(rows()[hover],'total'))"></b>
                                </div>
                                <div class="flex flex-wrap gap-x-4 gap-y-1 text-[11px] mt-2 px-1">
                                    <span class="flex items-center gap-1"><i class="inline-block w-3 h-[3px]" style="background:#f97316"></i>{{ __('Abonnés') }} <b x-text="n(sumOf('followers'))"></b></span>
                                    <span class="flex items-center gap-1"><i class="inline-block w-3 h-[3px]" style="background:#94a3b8"></i>{{ __('Non-abonnés') }} <b x-text="n(sumOf('others'))"></b></span>
                                    <span class="flex items-center gap-1 text-muted"><i class="inline-block w-3 border-t border-dashed" style="border-color:currentColor"></i>{{ __('Total') }} <b x-text="n(sumOf('total'))"></b></span>
                                </div>
                            </div>
                            <p class="text-[11px] text-muted mt-1" x-show="view==='hours'">{{ __('Chaque point = nouveaux spectateurs de la publication pendant l\'heure (première vue du jour). Idéal pour voir le pic juste après la publication.') }}</p>
                        </section>
                        <p class="text-[11px] text-muted">{{ __('La portée organique compte chaque personne une fois par jour : les membres connectés et les visiteurs sans compte (repérés par leur appareil, sans conserver d\'adresse). Les statistiques d\'affichage démarrent à la mise en service de cette fonction.') }}</p>
                    </div>
                </template>
            </div>
        </div>
    </div>
</div>
