{{-- Qui a regardé ma publication : colonne à droite, ouverte et refermée par l'œil --}}
<aside class="vu-par" x-data="{ id: null, vus: [], invites: 0, charge: false, erreur: false, place: '',
        async basculer(id, oeil) {
            if (this.id === id) { this.id = null; return; }
            // Au-dessus de l'œil (ou en dessous s'il est en haut de l'écran) : il reste libre pour refermer
            const r = oeil.getBoundingClientRect(), h = window.innerHeight;
            const taille = (libre) => `height:min(22rem, ${Math.max(160, libre)}px);`;
            this.place = r.top > 260 ? `bottom:${h - r.top + 8}px;` + taille(r.top - 80) : `top:${r.bottom + 8}px;` + taille(h - r.bottom - 90);
            this.id = id; this.vus = []; this.invites = 0; this.erreur = false; this.charge = true;
            try {
                const d = await window.act(`/posts/${id}/viewers`, 'GET');
                if (this.id === id) { this.vus = d.viewers; this.invites = d.guests; }
            } catch (e) { this.erreur = true; } finally { this.charge = false; }
        } }"
    @qui-a-vu.window="basculer($event.detail.id, $event.detail.oeil)" :style="place" @keydown.escape.window="id = null" x-show="id" x-cloak x-transition.opacity data-post-viewers>
    <header><b>{{ __('Qui a regardé') }}</b><button type="button" @click="id = null" aria-label="{{ __('Fermer') }}">✕</button></header>
    <div class="vu-par-liste">
        <p x-show="charge" class="vu-par-note">{{ __('Chargement…') }}</p>
        <p x-show="erreur" class="vu-par-note">{{ __('Liste indisponible.') }}</p>
        <template x-for="v in vus" :key="v.id">
            <a class="vu-par-ligne" :href="v.url"><img :src="v.avatar" alt=""><span x-text="v.name"></span></a>
        </template>
        <p x-show="! charge && ! erreur && ! vus.length" class="vu-par-note">{{ __('Personne pour le moment') }}</p>
        <p x-show="invites > 0" class="vu-par-note">+ <span x-text="invites"></span> {{ __('sans compte') }}</p>
    </div>
</aside>
