@extends('layouts.app')
@section('no_back', true)
@section('title','Créer une story')
@section('content')
{{-- Créer une story : toucher Photo ou Vidéo ouvre directement la galerie de l'appareil,
     et plusieurs fichiers peuvent être choisis d'un coup (une story par fichier). --}}
<div class="max-w-md mx-auto px-4 py-6" x-data="storyCreate()">
    <h1 class="text-2xl font-bold mb-1">{{ __('Créer une story') }}</h1>
    <p class="text-muted text-sm mb-5">{{ __('Visible 24 h, puis conservée dans votre archive.') }}</p>

    <div class="flex gap-2 mb-4">
        <button type="button" class="btn-ghost flex-1" :class="type==='photo'&&'ring-2 ring-primary'" data-story-tab="photo" @click="choisir('photo')"><x-icon name="camera" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Photo') }}</button>
        <button type="button" class="btn-ghost flex-1" :class="type==='video'&&'ring-2 ring-primary'" data-story-tab="video" @click="choisir('video')"><x-icon name="clapper" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Vidéo') }}</button>
        <button type="button" class="btn-ghost flex-1" :class="type==='text'&&'ring-2 ring-primary'" data-story-tab="text" @click="choisir('text')"><x-icon name="pencil" class="inline-block w-[1.1em] h-[1.1em] align-[-0.2em]" /> {{ __('Texte') }}</button>
    </div>

    {{-- Les deux sélecteurs : ouverts par le bouton, jamais affichés tels quels --}}
    <input x-ref="photoInput" type="file" accept="image/*" multiple class="hidden" @change="ajouter($event)" aria-label="{{ __('Choisir des photos dans la galerie') }}">
    <input x-ref="videoInput" type="file" accept="video/mp4,video/webm,video/quicktime" multiple class="hidden" @change="ajouter($event)" aria-label="{{ __('Choisir des vidéos dans la galerie') }}">
    <input x-ref="photoCapture" type="file" accept="image/*" capture="environment" class="hidden" @change="ajouter($event)" aria-label="{{ __('Prendre une photo') }}">
    <input x-ref="videoCapture" type="file" accept="video/*" capture="environment" class="hidden" @change="ajouter($event)" aria-label="{{ __('Filmer une vidéo') }}">

    <form class="space-y-3" @submit.prevent="publier()">
        <div x-show="type!=='text'">
            {{-- Rien de choisi : enregistrement direct d'abord, puis la galerie --}}
            <div x-show="!items.length" class="grid grid-cols-2 gap-2">
                <button type="button" @click="enregistrerDirect()" data-story-direct
                        class="border-2 border-dashed rounded-xl p-5 text-center hover:border-primary transition" style="border-color:var(--c-border)">
                    <x-icon name="record" class="w-9 h-9 mx-auto mb-2 text-red-500" :stroke="1.5" />
                    <span class="block font-semibold text-sm">{{ __('Enregistrement direct') }}</span>
                    <span class="block text-xs text-muted mt-1" x-text="type==='video' ? 'Filmer avec la caméra' : trad('Prendre une photo')"></span>
                </button>
                <button type="button" @click="ouvrirGalerie()" data-story-galerie
                        class="border-2 border-dashed rounded-xl p-5 text-center hover:border-primary transition" style="border-color:var(--c-border)">
                    <x-icon name="image" class="w-9 h-9 mx-auto mb-2 text-green-600" :stroke="1.5" />
                    <span class="block font-semibold text-sm">{{ __('Parcourir') }}</span>
                    <span class="block text-xs text-muted mt-1" x-text="type==='video' ? 'Une ou plusieurs vidéos' : 'Une ou plusieurs photos'"></span>
                </button>
            </div>

            {{-- Aperçus : une story sera publiée par fichier --}}
            <div x-show="items.length" class="grid grid-cols-3 gap-2" x-cloak>
                <template x-for="(it,i) in items" :key="it.cle">
                    <div class="relative rounded-xl overflow-hidden aspect-1-1 bg-hover">
                        <template x-if="it.kind==='photo'"><img :src="it.url" class="w-full h-full object-cover" alt=""></template>
                        <template x-if="it.kind==='video'"><video :src="it.url" class="w-full h-full object-cover" muted playsinline preload="metadata"></video></template>
                        <button type="button" @click="retirer(i)" class="absolute top-1 right-1 w-7 h-7 rounded-full bg-black/60 text-white flex items-center justify-center" :aria-label="`Retirer le fichier ${i+1}`">
                            <x-icon name="x" class="w-4 h-4" />
                        </button>
                    </div>
                </template>
                <button type="button" @click="ouvrirGalerie()" class="aspect-1-1 border-2 border-dashed rounded-xl flex items-center justify-center text-3xl text-muted hover:border-primary hover:text-primary transition" style="border-color:var(--c-border)" aria-label="{{ __('Ajouter depuis la galerie') }}">+</button>
            </div>
            <p class="text-xs text-muted mt-2" x-show="items.length>1" x-text="items.length+' stories seront publiées, une par fichier.'"></p>
        </div>

        <div x-show="type==='text'" class="rounded-2xl p-6 min-h-[16rem] flex items-center justify-center" :style="`background:${bg}`">
            <textarea x-model="text" maxlength="500" rows="4" placeholder="{{ __('Écrivez quelque chose…') }}" class="w-full bg-transparent text-center text-xl font-semibold border-0 focus:ring-0 resize-none" :style="`color:${fg}`"></textarea>
        </div>
        <div x-show="type==='text'" class="flex items-center gap-3 text-sm">
            <label>{{ __('Fond') }} <input type="color" x-model="bg"></label>
            <label>{{ __('Texte') }} <input type="color" x-model="fg"></label>
        </div>

        <textarea x-show="type!=='text'" x-model="legende" maxlength="500" rows="2" placeholder="{{ __('Légende (optionnelle)') }}" class="input-field"></textarea>
        <select x-model="privacy" class="input-field" aria-label="{{ __('Qui peut voir cette story') }}">
            <option value="public">{{ __('Public (tout le monde)') }}</option><option value="friends">{{ __('Mes amis') }}</option><option value="only_me">{{ __('Moi uniquement') }}</option>
        </select>
        <label class="flex items-center gap-2 text-sm cursor-pointer" x-show="privacy==='public'" data-story-repartage>
            <input type="checkbox" x-model="repartage">
            <span>{{ __('Autoriser les autres à repartager ce statut') }}</span>
        </label>
        <p class="text-sm text-red-600" x-show="err" x-text="err"></p>
        <x-barre-envoi etat="barre" />
        <button class="btn-primary w-full py-3" :disabled="busy" x-text="busy ? (items.length>1 ? `Publication… ${faits}/${items.length}` : 'Publication…') : (items.length>1 ? `Publier mes ${items.length} stories` : 'Publier ma story')"></button>
    </form>
</div>

<script>
function storyCreate() {
    return {
        type: 'photo', bg: '#e8590c', fg: '#ffffff', text: '', legende: '', privacy: 'public', repartage: true,
        items: [], busy: false, faits: 0, err: '', _n: 0,
        barre: null, _envois: new Map(),

        /* Les vidéos s'allègent et partent dès qu'elles sont choisies. */
        envoiDe(f) {
            const outil = window.attasaEnvoi;
            let h = this._envois.get(f);
            if (h && h.etat().etape !== 'echec') return h;
            h = outil.preparer(f, { genre: 'story' });
            this._envois.set(f, h);
            h.suivre(() => this.majBarre());
            return h;
        },
        majBarre() {
            const etats = this.items.map(i => this._envois.get(Alpine.raw(i.file))?.etat()).filter(Boolean);
            if (!etats.length) { this.barre = null; return; }
            const pct = Math.round(etats.reduce((s, e) => s + e.pct, 0) / etats.length);
            const etape = ['preparation', 'envoi'].find(e => etats.some(x => x.etape === e)) || (this.busy ? 'publication' : 'pret');
            this.barre = { etape, pct };
        },

        /* Le clic sur Photo ou Vidéo ouvre la galerie tout de suite : c'est le geste que
           le navigateur attend, donc l'appel doit rester dans le gestionnaire de clic. */
        choisir(t) {
            if (this.type !== t && t !== 'text') this.vider();   // on ne mélange pas photos et vidéos
            this.type = t;
            if (t !== 'text') this.ouvrirGalerie();
        },
        enregistrerDirect() {
            (this.type === 'video' ? this.$refs.videoCapture : this.$refs.photoCapture)?.click();
        },
        ouvrirGalerie() {
            (this.type === 'video' ? this.$refs.videoInput : this.$refs.photoInput)?.click();
        },
        ajouter(e) {
            const max = 10;
            for (const f of Array.from(e.target.files || [])) {
                if (this.items.length >= max) { this.err = `10 fichiers au maximum à la fois.`; break; }
                const kind = f.type.startsWith('video') ? 'video' : 'photo';
                this.items.push({ cle: ++this._n, file: f, kind, url: URL.createObjectURL(f) });
                if (navigator.onLine && window.attasaEnvoi?.aPreparer(f)) this.envoiDe(f);
            }
            e.target.value = '';
        },
        vider() { [...this.items.keys()].reverse().forEach(i => this.retirer(i)); },
        retirer(i) {
            const f = this.items[i] && Alpine.raw(this.items[i].file);
            this._envois.get(f)?.annuler(); this._envois.delete(f);
            URL.revokeObjectURL(this.items[i]?.url); this.items.splice(i, 1); this.majBarre();
        },

        async publier() {
            if (this.busy) return;
            this.err = ''; this.faits = 0;
            if (this.type === 'text') {
                if (!this.text.trim()) { this.err = 'Écrivez un texte.'; return; }
            } else if (!this.items.length) { this.err = 'Choisissez au moins une photo ou une vidéo.'; return; }
            this.busy = true;

            const lacher = window.attasaEnvoi.retenirLaPage();
            const envoyer = async (fd) => {
                const r = await window.attasaEnvoi.publier('{{ route('stories.store') }}', fd, (v) => { if (!this._envois.size) this.barre = { etape: v < 1 ? 'envoi' : 'publication', pct: Math.min(99, Math.round(v * 100)) }; });
                if (r.status === 410) this._envois.clear();
                if (!r.ok) throw new Error(r.data.message || (r.data.errors ? Object.values(r.data.errors)[0][0] : 'Erreur'));
            };

            try {
                if (this.type === 'text') {
                    const fd = new FormData();
                    fd.set('type', 'text'); fd.set('text_content', this.text);
                    fd.set('background_color', this.bg); fd.set('text_color', this.fg); fd.set('privacy', this.privacy);
                    fd.set('allow_reshare', this.repartage ? '1' : '0');
                    await envoyer(fd);
                } else {
                    // Une story par fichier : la légende est portée par la première
                    for (const [i, it] of this.items.entries()) {
                        const fd = new FormData();
                        fd.set('type', it.kind); fd.set('privacy', this.privacy);
                        const f = Alpine.raw(it.file);
                        if (window.attasaEnvoi.aPreparer(f)) {
                            const envoi = this.envoiDe(f);
                            try { fd.set('_televersements[media]', (await envoi.promesse).id); }
                            catch { fd.set('media', envoi.allege() || f); }
                        } else fd.set('media', f);
                        fd.set('allow_reshare', this.repartage ? '1' : '0');
                        if (i === 0 && this.legende.trim()) fd.set('text_content', this.legende);
                        await envoyer(fd);
                        this.faits = i + 1;
                    }
                }
                lacher();
                location = '{{ route('feed.index') }}';
            } catch (e) {
                lacher();
                this.err = (this.faits ? `${this.faits} story(s) publiée(s), puis : ` : '') + (e.message || 'Réseau indisponible');
                this.busy = false;
            }
        },
    };
}
</script>
@endsection
