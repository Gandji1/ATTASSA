{{-- Barre de découpe d'une vidéo (façon TikTok). À placer dans un composant Alpine qui utilise withTrim() : composeur de publication, « Créer un reel ». --}}
{{-- Barre de découpe : on voit où l'on en est dans la vidéo et on retire le début ou la fin qu'on ne veut pas publier --}}
<div x-show="trim.dur > 0" x-cloak class="mt-3 select-none" data-trim-panel>
    <div class="flex items-center justify-between text-xs mb-1.5">
        <span>{{ __('Début') }} <b x-text="trimFmt(trim.start)"></b></span>
        <span class="text-muted"><span x-text="trimmed ? 'Partie gardée : ' : 'Durée : '"></span><b x-text="trimFmt(trim.end - trim.start)"></b><span x-show="trimmed"> {{ __('sur') }} <span x-text="trimFmt(trim.dur)"></span></span></span>
        <span>{{ __('Fin') }} <b x-text="trimFmt(trim.end)"></b></span>
    </div>
    <div data-trimbar class="relative rounded-lg" style="margin:0 16px;height:3.4rem;background:#111;touch-action:none;cursor:pointer" @pointerdown="trimDown($event,'head')">
        <div class="absolute inset-0 flex overflow-hidden rounded-lg">
            <template x-for="(f,i) in trim.frames" :key="'f'+i"><img :src="f" alt="" class="h-full min-w-0 object-cover" style="flex:1 1 0" draggable="false"></template>
        </div>
        <div class="absolute top-0 bottom-0 left-0 rounded-l-lg" :style="{width:pct(trim.start)+'%',background:'rgba(0,0,0,.68)'}"></div>
        <div class="absolute top-0 bottom-0 right-0 rounded-r-lg" :style="{width:(100-pct(trim.end))+'%',background:'rgba(0,0,0,.68)'}"></div>
        <div class="absolute pointer-events-none" :style="{top:'-2px',bottom:'-2px',left:pct(trim.start)+'%',width:(pct(trim.end)-pct(trim.start))+'%',borderTop:'3px solid var(--c-primary)',borderBottom:'3px solid var(--c-primary)'}"></div>
        {{-- Progression de la lecture --}}
        <div class="absolute pointer-events-none" :style="{top:'-4px',bottom:'-4px',left:'calc('+pct(trim.cur)+'% - 1px)',width:'3px',background:'#fff',borderRadius:'2px',boxShadow:'0 0 3px rgba(0,0,0,.7)'}"></div>
        {{-- Poignées --}}
        <div class="absolute flex items-center justify-center" role="slider" aria-label="{{ __('Début de la vidéo') }}" :aria-valuenow="Math.round(trim.start)" tabindex="0"
             :style="{top:'-2px',bottom:'-2px',left:'calc('+pct(trim.start)+'% - 14px)',width:'16px',background:'var(--c-primary)',borderRadius:'8px 0 0 8px',cursor:'ew-resize',touchAction:'none'}" @pointerdown="trimDown($event,'start')"><i style="width:2px;height:40%;background:#fff;border-radius:1px"></i></div>
        <div class="absolute flex items-center justify-center" role="slider" aria-label="{{ __('Fin de la vidéo') }}" :aria-valuenow="Math.round(trim.end)" tabindex="0"
             :style="{top:'-2px',bottom:'-2px',left:'calc('+pct(trim.end)+'% - 2px)',width:'16px',background:'var(--c-primary)',borderRadius:'0 8px 8px 0',cursor:'ew-resize',touchAction:'none'}" @pointerdown="trimDown($event,'end')"><i style="width:2px;height:40%;background:#fff;border-radius:1px"></i></div>
    </div>
    <div class="flex items-center justify-between mt-1.5 text-xs text-muted">
        <span x-text="trimFmt(trim.cur)+' / '+trimFmt(trim.dur)"></span>
        <span x-show="!trimmed">{{ __('Faites glisser les bords orange pour couper le début ou la fin.') }}</span>
        <button type="button" x-show="trimmed" class="text-primary font-semibold" @click="trimAll()">{{ __('Tout garder') }}</button>
    </div>
</div>
