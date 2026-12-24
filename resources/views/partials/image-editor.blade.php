{{-- Fenêtre « Modifier la photo » (profil ou couverture), partagée par les pages et les groupes.
     On l'ouvre avec : window.dispatchEvent(new CustomEvent('edit-image', { detail: { kind: 'cover'|'avatar', url, removeUrl, hasImage } })) --}}
<div x-data="imageEditor()" x-on:edit-image.window="show($event.detail)" x-on:keydown.escape.window="open && close()" x-on:resize.window="open && img && (measure(), center())"
     x-show="open" x-cloak class="fixed inset-0 flex items-end sm:items-center justify-center p-0 sm:p-4" style="z-index:120;background:rgba(0,0,0,.6)" data-image-editor>
    <div class="bg-white w-full sm:max-w-xl rounded-t-2xl sm:rounded-2xl overflow-hidden" style="background:var(--c-card,#fff)" x-on:click.outside="close()">
        <div class="flex items-center justify-between px-4 py-3 border-b" style="border-color:var(--c-border)">
            <h3 class="font-bold" x-text="title"></h3>
            <button type="button" class="w-8 h-8 rounded-full hover:bg-hover" x-on:click="close()" aria-label="{{ __('Fermer') }}">✕</button>
        </div>
        <div class="p-4 space-y-3">
            <div x-ref="frame" class="relative overflow-hidden bg-gray-200 mx-auto" :style="isCover ? `aspect-ratio:${aspect.toFixed(4)}` : 'aspect-ratio:1;width:min(100%,16rem)'"
                 x-on:pointerdown="down($event)" x-on:pointermove="move($event)" x-on:pointerup="up()" x-on:pointercancel="up()" :class="(isCover ? 'rounded-lg w-full' : 'rounded-full') + (img ? ' cursor-move' : '')">
                <img :src="img ? img.src : url" alt="" class="w-full h-full object-cover" x-show="!img" data-editor-current>
                <img x-show="img" :src="img ? img.src : ''" :style="imgStyle()" alt="" draggable="false" data-editor-preview>
            </div>
            <p class="text-xs text-muted text-center" x-show="img" x-cloak>{{ __('Faites glisser la photo pour la repositionner, puis zoomez si besoin.') }}</p>
            <div class="flex items-center gap-2" x-show="img" x-cloak>
                <span class="text-xs text-muted">{{ __('Zoom') }}</span>
                <input type="range" min="1" max="3" step="0.01" :value="zoom" x-on:input="setZoom($event.target.value)" class="flex-1" aria-label="{{ __('Zoom') }}" data-editor-zoom>
            </div>
            <p class="text-sm text-red-600" x-show="err" x-cloak x-text="err"></p>
            <div class="flex flex-wrap items-center gap-2 justify-between">
                <div class="flex gap-2">
                    <label class="btn-ghost cursor-pointer inline-flex items-center gap-1.5"><x-icon name="camera" class="w-4 h-4" /> <span x-text="img ? 'Choisir une autre photo' : 'Choisir une photo'"></span>
                        <input type="file" accept="image/jpeg,image/png,image/webp" class="hidden" x-on:change="pick($event)" data-editor-file>
                    </label>
                    <button type="button" class="btn-ghost text-red-600" x-show="hasImage && removeUrl && !img" x-cloak x-on:click="remove()" :disabled="busy" data-editor-remove>{{ __('Supprimer') }}</button>
                </div>
                <button type="button" class="btn-primary" x-show="img" x-cloak :disabled="busy" x-on:click="save()" data-editor-save><span x-text="busy ? trad('Envoi…') : trad('Enregistrer')"></span></button>
            </div>
        </div>
    </div>
</div>
