{{-- Panneau « Emojis, stickers, GIF » : un seul modèle par page, recopié à l'endroit où on l'ouvre (js/expressions.js) --}}
<template id="expr-modele">
    <div class="expr" x-data="expressions" @click.stop>
        <div class="expr-onglets" role="tablist">
            <button type="button" role="tab" :class="onglet==='emojis' && 'est-choisi'" @click="ouvrirOnglet('emojis')">{{ __('Emojis') }}</button>
            <button type="button" role="tab" :class="onglet==='stickers' && 'est-choisi'" @click="ouvrirOnglet('stickers')">{{ __('Stickers') }}</button>
            <button type="button" role="tab" :class="onglet==='gif' && 'est-choisi'" @click="ouvrirOnglet('gif')">GIF</button>
        </div>

        <div class="expr-groupes" x-show="onglet!=='emojis'">
            <template x-for="g in groupes()" :key="g.cle">
                <button type="button" class="wa-filtre" :class="groupe===g.cle && 'est-choisi'" @click="groupe=g.cle"><span x-text="g.nom"></span><span x-show="g.prix" x-text="' · ' + g.prix + ' F'"></span></button>
            </template>
        </div>

        <div class="expr-corps">
            <template x-if="onglet==='emojis'">
                <div>
                    <div class="expr-emojis" x-show="emojisRecents.length" style="border-bottom:1px solid var(--c-border)">
                        <template x-for="e in emojisRecents" :key="'r'+e"><button type="button" @click="emoji(e)" x-text="e"></button></template>
                    </div>
                    <div class="expr-emojis">
                        <template x-for="e in palette" :key="e"><button type="button" @click="emoji(e)" x-text="e"></button></template>
                    </div>
                </div>
            </template>
            <template x-if="onglet!=='emojis'">
                <div>
                    <p class="text-sm text-muted text-center py-4" x-show="echec">{{ __('Indisponible sans connexion pour le moment.') }}</p>
                    <p class="text-sm text-muted text-center py-4" x-show="!cat && !echec">{{ __('Chargement…') }}</p>
                    <template x-if="verrou()">
                        <div class="expr-achat">
                            <span class="text-sm"><strong x-text="pack().name"></strong> · <span x-text="pack().items.length"></span> <span x-text="onglet==='gif' ? 'GIF' : '{{ __('stickers') }}'"></span></span>
                            <button type="button" class="btn-primary text-xs px-3" :disabled="occupe" @click="acheter(pack())"><span>{{ __('Acheter') }}</span> <span x-text="pack().price + ' F'"></span></button>
                        </div>
                    </template>
                    <div class="expr-grille" :class="{ 'est-gif': onglet==='gif', 'est-verrou': verrou() }">
                        <label class="expr-case expr-creer" x-show="groupe==='miens' || groupe==='tous'" x-cloak>
                            <input type="file" class="hidden" :accept="onglet==='gif' ? 'image/gif' : 'image/png,image/jpeg,image/webp'" @change="creer($event)">
                            <x-icon name="plus" class="w-6 h-6" /><span x-text="occupe ? '…' : '{{ __('Créer') }}'"></span>
                        </label>
                        <template x-for="i in items()" :key="i.id">
                            <span class="expr-case">
                                <button type="button" @click="choisir(i)" @contextmenu.prevent="favori(i)" :aria-label="i.label || 'Sticker'" :title="i.label || ''"><img :src="i.url" alt="" loading="lazy" draggable="false"></button>
                                <button type="button" class="expr-retirer" x-show="groupe==='miens'" @click.stop="supprimer(i)" aria-label="{{ __('Supprimer') }}">×</button>
                            </span>
                        </template>
                    </div>
                    <p class="text-xs text-muted text-center py-2" x-show="cat && !items().length && groupe==='recents'">{{ __('Ceux que vous envoyez apparaîtront ici.') }}</p>
                    <p class="text-xs text-muted text-center py-2" x-show="cat && !items().length && groupe==='favoris'">{{ __('Appui long sur un sticker, ou sur un message reçu, pour le garder ici.') }}</p>
                </div>
            </template>
        </div>
    </div>
</template>
