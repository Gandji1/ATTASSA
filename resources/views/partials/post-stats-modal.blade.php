{{-- Panneau « Statistiques » d'une publication (ouvert par le bouton 📊 sous la publication) --}}
<div x-data="postStats()" x-cloak @open-post-stats.window="open($event.detail.id)">
    <div x-show="show" x-transition.opacity class="modal-backdrop" style="z-index:9990" role="dialog" aria-modal="true" aria-labelledby="post-stats-title" data-post-stats-modal @keydown.escape.window="show=false">
        <div class="modal" style="max-width:36rem;width:100%" @click.outside="show=false">
            <div class="modal-header flex items-center justify-between">
                <h2 id="post-stats-title" class="font-bold text-lg flex items-center gap-2"><x-icon name="chart" class="w-5 h-5" /> Statistiques de la publication</h2>
                <button class="btn btn-icon btn-ghost" @click="show=false" aria-label="Fermer">✕</button>
            </div>
            <div class="modal-body space-y-4" style="max-height:75vh;overflow:auto">
                <div x-show="loading" class="text-center text-muted py-8">Chargement…</div>
                <div x-show="error" class="alert alert-danger text-sm" x-text="error"></div>
                <template x-if="d">
                    <div class="space-y-4">
                        {{-- Portée --}}
                        <section>
                            <div class="text-xs font-semibold text-muted uppercase tracking-wide mb-1">Portée</div>
                            <div class="grid grid-cols-3 gap-2 text-center">
                                <div class="card card-body py-3"><div class="text-2xl font-black" x-text="n(d.reach.total)"></div><div class="text-[11px] text-muted">personnes atteintes</div></div>
                                <div class="card card-body py-3"><div class="text-2xl font-black text-primary" x-text="n(d.reach.organic)"></div><div class="text-[11px] text-muted">organique 🌱</div></div>
                                <div class="card card-body py-3"><div class="text-2xl font-black" style="color:#9333ea" x-text="n(d.reach.boosted)"></div><div class="text-[11px] text-muted">boostée 🚀</div></div>
                            </div>
                            <div x-show="d.reach.organic_share !== null" class="mt-2">
                                <div class="h-2 rounded-full overflow-hidden flex" style="background:#e5e7eb">
                                    <div class="h-full" style="background:var(--c-primary,#f97316)" :style="'width:'+(d.reach.organic_share||0)+'%'"></div>
                                    <div class="h-full" style="background:#9333ea" :style="'width:'+(100-(d.reach.organic_share||0))+'%'"></div>
                                </div>
                                <div class="text-[11px] text-muted mt-1"><span x-text="d.reach.organic_share"></span> % de la portée est organique (gratuite), le reste vient du boost.</div>
                            </div>
                            <div class="grid grid-cols-2 gap-2 mt-2 text-sm">
                                <div class="flex justify-between border rounded-lg px-3 py-1.5" style="border-color:var(--c-border)"><span class="text-muted">Impressions</span><b x-text="n(d.reach.impressions_total)"></b></div>
                                <div class="flex justify-between border rounded-lg px-3 py-1.5" style="border-color:var(--c-border)"><span class="text-muted">Vues vidéo</span><b x-text="n(d.reach.video_views)"></b></div>
                                <div class="flex justify-between border rounded-lg px-3 py-1.5" style="border-color:var(--c-border)"><span class="text-muted">Dans votre réseau</span><b x-text="n(d.reach.network.inside)"></b></div>
                                <div class="flex justify-between border rounded-lg px-3 py-1.5" style="border-color:var(--c-border)"><span class="text-muted">Hors réseau</span><b x-text="n(d.reach.network.outside)"></b></div>
                            </div>
                        </section>

                        {{-- Boost --}}
                        <section x-show="d.boost.count > 0">
                            <div class="text-xs font-semibold text-muted uppercase tracking-wide mb-1">Boost 🚀 <span x-show="d.boost.active > 0" class="badge badge-success ml-1">en cours</span></div>
                            <div class="grid grid-cols-4 gap-2 text-center text-sm">
                                <div class="border rounded-lg py-2" style="border-color:var(--c-border)"><div class="font-bold" x-text="n(d.boost.impressions)"></div><div class="text-[10px] text-muted">impressions</div></div>
                                <div class="border rounded-lg py-2" style="border-color:var(--c-border)"><div class="font-bold" x-text="n(d.boost.clicks)"></div><div class="text-[10px] text-muted">clics<span x-show="d.boost.ctr!==null"> (<span x-text="d.boost.ctr"></span> %)</span></div></div>
                                <div class="border rounded-lg py-2" style="border-color:var(--c-border)"><div class="font-bold" x-text="n(d.boost.spent)+' XOF'"></div><div class="text-[10px] text-muted">dépensé</div></div>
                                <div class="border rounded-lg py-2" style="border-color:var(--c-border)"><div class="font-bold" x-text="d.boost.cpm===null?'—':n(d.boost.cpm)"></div><div class="text-[10px] text-muted">pour 1 000 vues</div></div>
                            </div>
                        </section>

                        {{-- Interactions --}}
                        <section>
                            <div class="text-xs font-semibold text-muted uppercase tracking-wide mb-1">Interactions <span x-show="d.interactions.rate!==null" class="normal-case font-normal">· taux d'engagement <b x-text="d.interactions.rate+' %'"></b></span></div>
                            <div class="grid grid-cols-4 gap-2 text-center text-sm">
                                <div class="border rounded-lg py-2" style="border-color:var(--c-border)"><div class="font-bold" x-text="n(d.interactions.reactions_total)"></div><div class="text-[10px] text-muted">réactions</div></div>
                                <div class="border rounded-lg py-2" style="border-color:var(--c-border)"><div class="font-bold" x-text="n(d.interactions.comments)"></div><div class="text-[10px] text-muted">commentaires</div></div>
                                <div class="border rounded-lg py-2" style="border-color:var(--c-border)"><div class="font-bold" x-text="n(d.interactions.shares)"></div><div class="text-[10px] text-muted">partages</div></div>
                                <div class="border rounded-lg py-2" style="border-color:var(--c-border)"><div class="font-bold" x-text="n(d.interactions.saves)"></div><div class="text-[10px] text-muted">favoris</div></div>
                            </div>
                            <div class="flex flex-wrap gap-2 mt-2 text-sm" x-show="d.interactions.reactions_total > 0">
                                <template x-for="r in reactionList()" :key="r.type"><span class="badge badge-muted"><span x-text="r.emoji"></span> <b x-text="r.count"></b></span></template>
                            </div>
                        </section>

                        {{-- Évolution --}}
                        <section>
                            <div class="flex items-center justify-between mb-1">
                                <div class="text-xs font-semibold text-muted uppercase tracking-wide">Évolution</div>
                                <div class="flex gap-1 text-xs">
                                    <template x-for="p in [7,14,30]" :key="p"><button class="px-2 py-0.5 rounded-full border" :class="days===p?'bg-primary text-white':''" style="border-color:var(--c-border)" @click="load(p)" x-text="p+' j'"></button></template>
                                </div>
                            </div>
                            <div class="flex gap-1 text-xs mb-2">
                                <template x-for="m in metrics" :key="m.key"><button class="px-2 py-0.5 rounded-full" :class="metric===m.key?'bg-ink text-card':'bg-hover'" @click="metric=m.key" x-text="m.label"></button></template>
                            </div>
                            <div class="flex items-end gap-[3px] h-28 border-b" style="border-color:var(--c-border)">
                                <template x-for="t in d.timeline" :key="t.date">
                                    <div class="flex-1 flex flex-col justify-end items-center h-full" :title="t.label+' : '+t[metric]">
                                        <div class="w-full rounded-t" style="background:var(--c-primary,#f97316);min-height:2px" :style="'height:'+bar(t[metric])+'%;opacity:'+(t[metric]?1:.25)"></div>
                                    </div>
                                </template>
                            </div>
                            <div class="flex justify-between text-[10px] text-muted mt-1"><span x-text="d.timeline[0]?.label"></span><span x-text="d.timeline[d.timeline.length-1]?.label"></span></div>
                            <div class="text-xs text-muted mt-1">Total sur la période : <b x-text="n(sum())"></b></div>
                        </section>
                        <p class="text-[11px] text-muted">La portée organique compte chaque membre une fois par jour. Les statistiques d'affichage démarrent à la mise en service de cette fonction.</p>
                    </div>
                </template>
            </div>
        </div>
    </div>
</div>
