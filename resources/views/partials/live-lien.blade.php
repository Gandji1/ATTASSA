{{-- Lien diffusé par l'animateur (voir resources/js/live-lien.js). Le lecteur n'est jamais recouvert : ses commandes sont dessous. --}}
<div class="lv-lien" x-show="lien && !lienMasque" x-cloak data-no-tap data-no-swipe data-lien @click.stop>
    <div class="lv-lien-ecran" x-ref="lien"></div>
    <div class="lv-lien-barre">
        <span class="lv-lien-titre" x-text="lienErreur || lien?.title || lien?.provider" :class="{ 'lv-lien-erreur': lienErreur }"></span>
        @if($isHost)
        <button type="button" class="lv-chip on" x-show="lienBloque" @click.stop="lienLancer()"><svg class="lv-i lv-i-sm"><use href="#i-play"/></svg> {{ __('Lancer') }}</button>
        <button type="button" class="lv-chip" x-show="lienSynchrone() && !lienBloque" @click.stop="lienBascule()" data-lien-lecture><svg class="lv-i lv-i-sm"><use :href="lienJoue ? '#i-pause' : '#i-play'"/></svg> <span x-text="lienJoue ? trad('Pause') : trad('Lecture')"></span></button>
        <button type="button" class="lv-chip" x-show="lienSynchrone()" :class="{ on: !lienSon }" @click.stop="lienCouper()" :title="lienSon ? trad('Couper le son chez moi') : trad('Remettre le son chez moi')" data-lien-son><svg class="lv-i lv-i-sm"><use :href="lienSon ? '#i-volume' : '#i-volume-x'"/></svg></button>
        <button type="button" class="lv-chip" @click.stop="lienRetirer()" data-lien-retirer><svg class="lv-i lv-i-sm"><use href="#i-x"/></svg> {{ __('Retirer') }}</button>
        @else
        <button type="button" class="lv-chip on" x-show="lienBloque" @click.stop="lienLancer()" data-lien-lancer><svg class="lv-i lv-i-sm"><use href="#i-play"/></svg> {{ __('Lancer') }}</button>
        <button type="button" class="lv-chip on" x-show="!lienSon && !lienBloque" @click.stop="lienLancer()" data-lien-activer><svg class="lv-i lv-i-sm"><use href="#i-volume"/></svg> {{ __('Activer le son') }}</button>
        <a class="lv-chip" :href="lien?.url" target="_blank" rel="noopener noreferrer">{{ __('Ouvrir') }}</a>
        <button type="button" class="lv-chip" @click.stop="lienMasquer()" data-lien-masquer>{{ __('Masquer') }}</button>
        @endif
    </div>
</div>
<button type="button" class="lv-chip lv-lien-revoir" x-show="lien && lienMasque" x-cloak data-no-tap @click.stop="lienRevoir()"><svg class="lv-i lv-i-sm"><use href="#i-link"/></svg> {{ __('Voir le lien diffusé') }}</button>
