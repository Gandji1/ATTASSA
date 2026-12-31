/* ── Emojis, stickers et GIF : un seul panneau pour la messagerie, les commentaires et les réponses ────────
 *
 * Le modèle HTML est dans partials/expressions.blade.php (une fois par page) ; on le recopie à l'endroit voulu
 * quand le membre l'ouvre. Ses choix remontent sous forme d'événements :
 *   expr-emoji (le caractère) et expr-sticker ({ id, url, kind }).
 */
export const PALETTE = ('😀 😃 😄 😁 😆 😅 🤣 😂 🙂 😉 😊 😇 🥰 😍 🤩 😘 😋 😛 😜 🤪 🤗 🤭 🤫 🤔 🤐 😐 😏 🙄 😬 😴 🤒 🤢 🥵 🥶 😵 🤯 🥳 😎 🤓 🧐 😕 😟 🙁 😮 😲 😳 🥺 😢 😭 😱 😤 😡 🤬 😈 💀 💩 🤡 '
    + '👋 🤚 ✋ 👌 🤌 🤏 ✌️ 🤞 🤟 🤘 🤙 👈 👉 👆 👇 👍 👎 ✊ 👊 👏 🙌 👐 🤲 🤝 🙏 💪 '
    + '❤️ 🧡 💛 💚 💙 💜 🖤 🤍 💔 💕 💞 💯 💢 💥 💫 ✨ ⭐ 🔥 🎉 🎊 🎁 🎂 🏆 ⚽ 🏀 🎮 🎵 🎤 📷 📞 💻 💡 💰 💵 ⏰ ✅ ❌ ❓ ❗ ➡️ 🌍 🌞 🌙 🌧️ 🍚 🍗 🍌 🥑 ☕ 🍺 🚗 🏠 🕌 ⛪').split(' ');

const trad = (s) => window.trad?.(s) ?? s;
const moi = () => document.querySelector('meta[name="auth-user-id"]')?.content || '0';
const lire = (cle, defaut) => { try { return JSON.parse(localStorage.getItem(cle)) ?? defaut; } catch { return defaut; } };
const noter = (cle, v) => { try { localStorage.setItem(cle, JSON.stringify(v)); } catch { /* mémoire pleine */ } };

let catalogue = null;   // partagé par tous les panneaux de la page

export function registerExpressions(Alpine) {
    window.attasaExpressions = {
        ouvrir(slot) {
            const modele = document.getElementById('expr-modele');
            if (!slot || !modele || slot.firstElementChild) return;
            slot.appendChild(modele.content.cloneNode(true));
            setTimeout(() => slot.scrollIntoView?.({ block: 'nearest', behavior: 'smooth' }), 80);
        },
        fermer(slot) { slot?.replaceChildren(); },
    };

    Alpine.data('expressions', () => ({
        onglet: 'emojis', groupe: 'recents', cat: catalogue, echec: false, occupe: false,
        palette: PALETTE, emojisRecents: lire('expr-emojis-' + moi(), []), recents: lire('expr-recents-' + moi(), []),

        init() {
            this.onglet = lire('expr-onglet', 'emojis');
            if (this.onglet !== 'emojis') this.ouvrirOnglet(this.onglet);
        },

        async charger() {
            if (catalogue) { this.cat = catalogue; }
            try {
                const r = await fetch('/stickers', { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
                if (!r.ok) throw new Error(r.status);
                this.cat = catalogue = await r.json();
                this.echec = false;
            } catch { this.echec = !this.cat; }
        },

        ouvrirOnglet(o) {
            this.onglet = o; noter('expr-onglet', o);
            if (o === 'emojis') return;
            this.groupe = this.recents.some((r) => this.genre(r) === o) ? 'recents' : 'tous';
            this.charger();
        },

        genre(i) { return i.kind === 'gif' ? 'gif' : 'stickers'; },
        packs() { return (this.cat?.packs || []).filter((p) => (p.kind === 'gif' ? 'gif' : 'stickers') === this.onglet); },
        pack() { return this.packs().find((p) => p.id === this.groupe) || null; },
        verrou() { const p = this.pack(); return !!p && !p.owned; },
        groupes() {
            return [
                { cle: 'tous', nom: trad('Tous') },
                { cle: 'recents', nom: trad('Récents') },
                { cle: 'favoris', nom: trad('Favoris') },
                { cle: 'miens', nom: trad('Les miens') },
                ...this.packs().map((p) => ({ cle: p.id, nom: p.name, prix: p.owned ? 0 : p.price })),
            ];
        },
        items() {
            const bon = (i) => this.genre(i) === this.onglet;
            if (this.groupe === 'recents') return this.recents.filter(bon);
            if (this.groupe === 'favoris') return (this.cat?.favorites || []).filter(bon);
            if (this.groupe === 'miens') return (this.cat?.mine || []).filter(bon);
            if (this.groupe === 'tous') return this.packs().filter((p) => p.owned).flatMap((p) => p.items);
            return this.pack()?.items || [];
        },

        emoji(e) {
            this.emojisRecents = [e, ...this.emojisRecents.filter((x) => x !== e)].slice(0, 16);
            noter('expr-emojis-' + moi(), this.emojisRecents);
            this.$dispatch('expr-emoji', e);
        },
        choisir(i) {
            if (this.verrou()) return window.toast?.(trad('Achetez ce pack pour envoyer ses stickers.'), 'info');
            const choix = { id: i.id, url: i.url, kind: i.kind };
            this.recents = [choix, ...this.recents.filter((r) => r.id !== i.id)].slice(0, 24);
            noter('expr-recents-' + moi(), this.recents);
            this.$dispatch('expr-sticker', choix);
        },

        estFavori(i) { return (this.cat?.favorites || []).some((f) => f.id === i.id); },
        /** Appui long (ou clic droit) : mettre de côté, ou retirer des favoris. */
        async favori(i) {
            if (this.verrou()) return;
            const d = await window.act('/stickers/garder', 'POST', { id: i.id });
            if (this.cat) this.cat.favorites = d.favorite ? [i, ...this.cat.favorites.filter((f) => f.id !== i.id)] : this.cat.favorites.filter((f) => f.id !== i.id);
            window.toast?.(d.favorite ? trad('Ajouté à vos favoris') : trad('Retiré de vos favoris'), 'success');
        },

        async acheter(p) {
            if (this.occupe) return;
            if (!navigator.onLine) return window.toast?.(trad('Il faut une connexion pour acheter.'), 'info');
            if (!confirm(trad('Acheter ce pack avec votre portefeuille ? Il restera à vous.') + `\n${p.name} : ${p.price} XOF`)) return;
            this.occupe = true;
            try {
                this.cat = catalogue = await window.act(`/stickers/packs/${p.id}/acheter`, 'POST');
                window.toast?.(trad('Pack ajouté. Bon usage !'), 'success');
            } catch { /* le message d'erreur (solde insuffisant…) est déjà affiché */ } finally { this.occupe = false; }
        },

        async creer(event) {
            const fichier = event.target.files?.[0];
            event.target.value = '';
            if (!fichier || this.occupe) return;
            this.occupe = true;
            try {
                const corps = new FormData();
                corps.append('file', fichier);
                const r = await fetch('/stickers', { method: 'POST', headers: { 'X-CSRF-TOKEN': window.csrfToken, Accept: 'application/json' }, body: corps });
                const d = await r.json().catch(() => ({}));
                if (!r.ok) return window.toast?.(d.message || trad('Action impossible'), 'error');
                if (this.cat) this.cat.mine.unshift(d);
                this.ouvrirOnglet(this.genre(d)); this.groupe = 'miens';
            } catch { window.toast?.(trad('Il faut une connexion pour ajouter une image.'), 'info'); } finally { this.occupe = false; }
        },

        async supprimer(i) {
            if (!confirm(trad('Supprimer cette création ?'))) return;
            await window.act(`/stickers/${i.id}`, 'DELETE');
            if (this.cat) { this.cat.mine = this.cat.mine.filter((x) => x.id !== i.id); this.cat.favorites = this.cat.favorites.filter((x) => x.id !== i.id); }
            this.recents = this.recents.filter((x) => x.id !== i.id);
            noter('expr-recents-' + moi(), this.recents);
        },
    }));
}
