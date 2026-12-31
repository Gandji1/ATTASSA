/**
 * Messagerie entre membres : liste des discussions, conversation, panneau d'informations.
 * Les accusés (envoyé, distribué, lu), l'envoi qui survit aux coupures de réseau, les réponses, réactions,
 * transferts, vocaux, sondages… sont regroupés ici.
 */
import { PALETTE } from './expressions.js';

const jeton = () => document.querySelector('meta[name=csrf-token]')?.content || window.csrfToken;

async function api(url, methode = 'GET', corps) {
    // Sans réseau, la messagerie a sa propre file d'attente : pas de message « action impossible » par-dessus
    if (methode !== 'GET' && !navigator.onLine) throw Object.assign(new Error(trad('Réseau indisponible')), { statut: 0 });
    const h = { Accept: 'application/json', 'X-CSRF-TOKEN': jeton() };
    const socket = window.Echo?.socketId?.();
    if (socket) h['X-Socket-ID'] = socket;
    let body = corps;
    if (corps && !(corps instanceof FormData)) { h['Content-Type'] = 'application/json'; body = JSON.stringify(corps); }
    let r;
    try { r = await fetch(url, { method: methode, headers: h, body }); } catch { throw Object.assign(new Error(trad('Réseau indisponible')), { statut: 0 }); }
    const d = await r.json().catch(() => ({}));
    if (!r.ok) throw Object.assign(new Error(d.errors ? Object.values(d.errors)[0][0] : (d.message || trad('Action impossible.'))), { statut: r.status });
    return d;
}
const dire = (texte, type = 'error') => window.toast?.(texte, type);
/* File d'envoi commune (public/file-messages.js) : survit à la fermeture, part depuis n'importe quelle page */
const champsDe = (extras) => Object.entries(extras || {}).flatMap(([k, v]) => (Array.isArray(v) ? v.map((x) => [k, x]) : [[k, v]]));
const enAttenteDe = async (moi) => (await window.AttasaFile?.tous() ?? []).filter((i) => String(i.moi) === String(moi));
let dernierOrdre = 0;
const prochainOrdre = () => (dernierOrdre = Math.max(Date.now(), dernierOrdre + 1));     // deux envois coup sur coup gardent leur ordre
const annoncerEnvoi = (info) => window.dispatchEvent(new CustomEvent('message-file', { detail: info }));
/** Sans réseau : on demande au système de prévenir le service worker au retour de la connexion (Android, ordinateur). */
const relancerPlusTard = () => navigator.serviceWorker?.ready.then((r) => r.sync?.register('attasa-messages')).catch(() => {});
async function envoyerEnAttente() {
    if (!window.AttasaFile) return;
    try {
        const etat = await window.AttasaFile.envoyer(annoncerEnvoi, window.Echo?.socketId?.());
        if (etat === 'reseau' || etat === 'plus-tard') relancerPlusTard();
    } catch { /* prochaine occasion */ }
}
function registerEnvoiEnAttente() {
    if (!document.querySelector('meta[name="auth-user-id"]')) return;
    window.addEventListener('online', envoyerEnAttente);
    document.addEventListener('visibilitychange', () => { if (!document.hidden) envoyerEnAttente(); });
    window.addEventListener('load', envoyerEnAttente);
    setInterval(() => { if (!document.hidden) envoyerEnAttente(); }, 15000);
    navigator.serviceWorker?.addEventListener('message', (e) => { if (e.data?.type === 'message-file') annoncerEnvoi(e.data.info); });
    window.addEventListener('message-file', (e) => { if (e.detail?.message) window.dispatchEvent(new Event('discussions-changees')); });
}
const tenter = async (fn) => { try { return await fn(); } catch (e) { dire(e.message); return null; } };
const echapper = (s) => String(s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
const langue = () => document.documentElement.lang || 'fr';
const heure = (iso) => iso ? new Date(iso).toLocaleTimeString(langue(), { hour: '2-digit', minute: '2-digit' }) : '';
const jour = (iso) => {
    if (!iso) return '';
    const d = new Date(iso), auj = new Date();
    const ecart = Math.round((new Date(auj.toDateString()) - new Date(d.toDateString())) / 86400000);
    if (ecart === 0) return trad("Aujourd'hui");
    if (ecart === 1) return trad('Hier');
    if (ecart > 1 && ecart < 7) return d.toLocaleDateString(langue(), { weekday: 'long' });
    return d.toLocaleDateString(langue(), { day: 'numeric', month: 'long', year: 'numeric' });
};
const quand = (iso) => iso ? `${jour(iso)} ${heure(iso)}` : '';
const duree = (s) => s ? `${Math.floor(s / 60)}:${String(Math.floor(s % 60)).padStart(2, '0')}` : '';
const COULEURS = ['#0ea5e9', '#8b5cf6', '#f97316', '#10b981', '#ec4899', '#eab308', '#ef4444', '#6366f1'];

function discussions(cfg) {
    return {
        cfg, q: '', resultats: [], filtre: 'tout', menu: null,
        modal: false, groupe: false, nomGroupe: '', cq: '', contacts: [], choisis: [], chargement: false, occupe: false, erreur: '',
        _appui: null, _consomme: false, _minuterie: null,

        init() {
            window.addEventListener('message-alert', () => this.bientot());
            window.addEventListener('discussions-changees', () => this.bientot());
            window.addEventListener('message-file', () => this.$nextTick(() => this.brouillons()));
            navigator.serviceWorker?.addEventListener('message', (e) => { if (e.data?.type === 'fraiche' && e.data.url.includes('/messages/liste')) this.bientot(); });
            window.addEventListener('nouvelle-conversation', () => this.ouvrirNouvelle());
            document.addEventListener('visibilitychange', () => { if (!document.hidden) this.bientot(); });
            window.addEventListener('pageshow', (e) => { if (e.persisted) this.bientot(); });
            setInterval(() => { if (!document.hidden && this.$el.offsetParent) this.rafraichir(); }, window.attasaEconomie?.() ? 90000 : 30000);
            this.$nextTick(() => { this.brouillons(); this.ecouterSaisie(); });
        },

        bientot() { clearTimeout(this._minuterie); this._minuterie = setTimeout(() => this.rafraichir(), 600); },

        async rafraichir() {
            try {
                const r = await fetch(`/messages/liste?archived=${this.cfg.archivees ? 1 : 0}&actif=${this.cfg.active || ''}`, { headers: { Accept: 'text/html' } });
                if (!r.ok) return;
                this.$refs.lignes.innerHTML = await r.text();
                this.$nextTick(() => this.brouillons());
            } catch { /* hors ligne : la liste reste telle quelle */ }
        },

        /** Un message commencé et pas envoyé se voit dans la liste, ainsi qu'un message qui attend le réseau. */
        brouillons() {
            enAttenteDe(this.cfg.moi).then((items) => items.forEach((i) => {
                const apercu = this.$refs.lignes.querySelector(`.wa-ligne[data-id="${i.convId}"] [data-apercu]`);
                if (apercu) apercu.innerHTML = `<b class="text-primary">🕓 ${echapper(trad('En attente d\'envoi'))} :</b> ${echapper((i.content || trad('Fichier')).slice(0, 80))}`;
            })).catch(() => {});
            this.$refs.lignes.querySelectorAll('.wa-ligne').forEach((l) => {
                if (Number(l.dataset.id) === this.cfg.active) return;
                const b = localStorage.getItem(`brouillon:${this.cfg.moi}:${l.dataset.id}`);
                if (b) l.querySelector('[data-apercu]').innerHTML = `<b class="text-primary">${echapper(trad('Brouillon'))} :</b> ${echapper(b.slice(0, 80))}`;
            });
        },

        /** « écrit… » directement dans la liste, pour les discussions du haut. */
        ecouterSaisie() {
            if (!window.Echo) return;
            [...this.$refs.lignes.querySelectorAll('.wa-ligne')].slice(0, 12).forEach((l) => {
                const id = l.dataset.id;
                let fin;
                window.Echo.private(`conversation.${id}`).listenForWhisper('typing', (e) => {
                    const ligne = this.$refs.lignes.querySelector(`.wa-ligne[data-id="${id}"]`);
                    if (!ligne) return;
                    const apercu = ligne.querySelector('[data-apercu]'), ecrit = ligne.querySelector('[data-ecrit]');
                    ecrit.textContent = (ligne.dataset.group === '1' && e.name ? e.name + ' ' : '') + trad('écrit…');
                    apercu.hidden = true; ecrit.hidden = false;
                    clearTimeout(fin);
                    fin = setTimeout(() => { apercu.hidden = false; ecrit.hidden = true; }, 2500);
                });
            });
        },

        visible(ligne) {
            const d = ligne.dataset;
            if (this.q && !d.name.includes(this.q.toLowerCase())) return false;
            if (this.filtre === 'nonlues') return d.unread === '1';
            if (this.filtre === 'favoris') return d.fav === '1';
            if (this.filtre === 'groupes') return d.group === '1';
            return true;
        },

        async chercher() {
            if (this.q.trim().length < 2) { this.resultats = []; return; }
            try { this.resultats = await api('/messages/search?q=' + encodeURIComponent(this.q.trim())); } catch { this.resultats = []; }
        },

        ligneDe(e) { return e.target.closest?.('.wa-ligne'); },
        ouvrirMenu(l) {
            const d = l.dataset;
            this.menu = { id: Number(d.id), nom: l.querySelector('.wa-nom').textContent, epinglee: d.pinned === '1', nonLue: d.unread === '1', favori: d.fav === '1', muette: d.muted === '1', archivee: d.archived === '1' };
        },
        clic(e) {
            const bouton = e.target.closest('[data-menu]');
            if (bouton || this._consomme) {
                e.preventDefault(); e.stopPropagation();
                if (bouton) this.ouvrirMenu(this.ligneDe(e));
                this._consomme = false;
            }
        },
        menuContextuel(e) { const l = this.ligneDe(e); if (l) { e.preventDefault(); this.ouvrirMenu(l); } },
        appuiDebut(e) {
            const l = this.ligneDe(e);
            this._consomme = false;
            if (!l || e.pointerType === 'mouse') return;
            this._appui = { x: e.clientX, y: e.clientY, t: setTimeout(() => { this._consomme = true; this.ouvrirMenu(l); navigator.vibrate?.(15); }, 500) };
        },
        appuiBouge(e) { if (this._appui && Math.hypot(e.clientX - this._appui.x, e.clientY - this._appui.y) > 10) this.appuiFin(); },
        appuiFin() { if (this._appui) clearTimeout(this._appui.t); this._appui = null; },

        async agir(action, valeur) {
            const { id, archivee, nonLue } = this.menu;
            if (action === 'delete' && !confirm(trad('Supprimer cette discussion de votre liste ? Vos correspondants gardent leurs messages.'))) return;
            this.menu = null;
            const base = `/conversations/${id}`;
            const ok = await tenter(() => ({
                pin: () => api(`${base}/pin`, 'POST'),
                favorite: () => api(`${base}/favorite`, 'POST'),
                unread: () => api(`${base}/unread`, 'POST', { unread: !nonLue }),
                mute: () => api(`${base}/mute`, 'POST', { duration: valeur }),
                archive: () => api(`${base}/archive`, 'POST', { archived: !archivee }),
                delete: () => api(`${base}/clear`, 'POST', { delete: true }),
            }[action])());
            if (!ok) return;
            if (id === this.cfg.active && ['archive', 'delete', 'unread'].includes(action)) { window.location = '/messages'; return; }
            await this.rafraichir();
            window.Alpine.store('messages').fetchCount();
        },

        async ouvrirNouvelle() {
            if (!this.$el.offsetParent && window.innerWidth < 768) return;
            this.modal = true; this.erreur = ''; this.cq = ''; this.choisis = []; this.groupe = false; this.nomGroupe = '';
            await this.contactsCharger();
        },
        async contactsCharger() {
            this.chargement = true;
            try { this.contacts = await api('/conversations/contacts?q=' + encodeURIComponent(this.cq.trim())); } catch (e) { this.contacts = []; this.erreur = e.message; }
            this.chargement = false;
        },
        estChoisi(u) { return this.choisis.some((p) => p.id === u.id); },
        basculer(u) { this.choisis = this.estChoisi(u) ? this.choisis.filter((p) => p.id !== u.id) : [...this.choisis, u]; },
        async choisir(u) {
            if (this.groupe) return this.basculer(u);
            this.erreur = '';
            try { const d = await api('/conversations/private', 'POST', { user_id: u.id }); window.location = '/messages/' + d.conversation_id; } catch (e) { this.erreur = e.message; }
        },
        async creerGroupe() {
            this.occupe = true; this.erreur = '';
            try { const d = await api('/conversations/group', 'POST', { name: this.nomGroupe.trim(), member_ids: this.choisis.map((p) => p.id) }); window.location = '/messages/' + d.conversation_id; } catch (e) { this.erreur = e.message; this.occupe = false; }
        },
    };
}

function messenger(cfg) {
    const convId = cfg.id, moi = cfg.me;
    const cleBrouillon = `brouillon:${moi}:${convId}`, cleFile = `file:${moi}:${convId}`;
    return {
        cfg, messages: [], loading: true, hasMore: false, hasNewer: false,
        newMessage: '', reponse: null, modification: null,
        menu: null, plusReactions: false, selection: [], suppression: [], reactionsVoir: null, infos: null,
        transfert: { ouvert: false, liste: [], choisis: [], q: '', msgs: [], envoi: false },
        contact: { ouvert: false, q: '', liste: [] },
        sondage: { ouvert: false, question: '', options: ['', ''], multiple: false },
        envoi: [], envoiRang: 0, legende: '', vueUnique: false, vue: null, vueX: 0,
        emojisOuverts: false, joindreOuvert: false, mentionsProposees: [], mentionsChoisies: {},
        recherche: { ouverte: false, q: '', resultats: [], rang: 0 },
        epingles: [], epingleRang: 0, enBas: true, nouveaux: 0, premierNonLu: null, nbNonLus: 0, vise: null,
        presence: { online: false, last_seen: null, online_count: 0 }, activite: '',
        voc: { on: false, secondes: 0, verrou: false, pause: false },
        lecture: { id: null, pause: true, part: 0, temps: 0, vitesse: 1 },
        emojis: ['👍', '❤️', '😂', '😮', '😢', '🙏'], palette: PALETTE,
        _audio: null, _mr: null, _flux: null, _bouts: [], _tic: null, _touche: null,

        async init() {
            this.newMessage = localStorage.getItem(cleBrouillon) || '';
            // Le panneau emojis / stickers / GIF prend la place du clavier, comme sur WhatsApp
            this.$watch('emojisOuverts', (ouvert) => {
                const place = this.$refs.expressions;
                if (!ouvert) return window.attasaExpressions.fermer(place);
                this.$refs.input?.blur();
                window.attasaExpressions.ouvrir(place);
                if (this.enBas) setTimeout(() => this.toutEnBas(), 120);
            });
            await this.charger();
            this.reperNonLus();
            this.reprendreFile();
            this.ecouter();
            this.markRead();
            this.chargerInfos();
            this.relevePresence();
            this.$nextTick(() => {
                this.ajusterSaisie();
                if (cfg.jump) this.allerA(cfg.jump);
                else if (this.premierNonLu) this.viser(this.premierNonLu, false);
                else this.toutEnBas();
            });
            document.addEventListener('visibilitychange', () => { if (!document.hidden) { this.markRead(); this.rattraper(); } });
            window.addEventListener('focus', () => this.markRead());
            window.addEventListener('online', () => { this.traiter(); this.rattraper(); });
            window.addEventListener('message-file', (e) => this.envoiTermine(e.detail));
            // Réseau lent : la discussion s'est ouverte avec la copie gardée, la version à jour vient d'arriver
            navigator.serviceWorker?.addEventListener('message', (e) => { if (e.data?.type === 'fraiche' && e.data.url.includes(`/messages/${convId}/messages`)) this.rattraper(); });
            window.addEventListener('pins-changed', () => this.chargerInfos());
            setInterval(() => { if (!document.hidden) this.relevePresence(); }, 25000);
            setInterval(() => {
                const t = Date.now();
                this.messages = this.messages.filter((m) => !(m.is_ephemeral && m.expires_at && new Date(m.expires_at) <= t));
                // Sans temps réel (réseau capricieux), la discussion se met à jour toute seule
                if (!document.hidden && window.Echo?.connector?.pusher?.connection?.state !== 'connected') this.rattraper();
            }, 10000);
            if (cfg.call) { history.replaceState(null, '', location.pathname); setTimeout(() => this.appeler(cfg.call), 600); }
        },

        /* ── Chargement ── */
        async charger() {
            this.loading = true;
            try {
                const d = await api(`/messages/${convId}/messages?page=1`);
                this.messages = (d.data || []).reverse();
                this.hasMore = d.current_page < d.last_page;
                this.hasNewer = false;
            } catch (e) { dire(e.message); } finally { this.loading = false; }
        },
        async loadMore() {
            const premier = this.messages.find((m) => !m.etat);
            if (!this.hasMore || this.loading || !premier) return;
            this.loading = true;
            const el = this.$refs.chatBody, avant = el.scrollHeight;
            try {
                const d = await api(`/messages/${convId}/messages?before=${premier.id}`);
                this.messages = [...d.data.reverse(), ...this.messages];
                this.hasMore = d.has_more;
                this.$nextTick(() => { el.scrollTop += el.scrollHeight - avant; });
            } catch (e) { dire(e.message); } finally { this.loading = false; }
        },
        async rattraper() {
            if (this.hasNewer || this.loading) return;
            try {
                const d = await api(`/messages/${convId}/messages?page=1`);
                let neuf = false;
                (d.data || []).reverse().forEach((m) => { if (this.ajouter(m)) neuf = true; });
                if (neuf) { if (this.enBas) this.$nextTick(() => this.toutEnBas()); this.markRead(); }
            } catch { /* prochaine fois */ }
        },
        /** Ajoute ou met à jour un message ; vrai s'il est nouveau et vient de quelqu'un d'autre. */
        ajouter(m) {
            const i = this.messages.findIndex((x) => x.id === m.id || (m.client_id && x.client_id === m.client_id && x.sender_id === m.sender_id));
            if (i >= 0) { this.messages[i] = { ...this.messages[i], ...m, etat: null, client_key: this.messages[i].client_key }; return false; }
            if (this.hasNewer) return false;
            const attente = this.messages.findIndex((x) => x.etat);
            if (attente >= 0) this.messages.splice(attente, 0, m); else this.messages.push(m);
            return m.sender_id !== moi;
        },
        reperNonLus() {
            let reste = cfg.unread;
            for (let i = this.messages.length - 1; i >= 0 && reste > 0; i--) {
                const m = this.messages[i];
                if (m.sender_id !== moi && !['system', 'call_log'].includes(m.type)) { reste--; this.premierNonLu = m.id; }
            }
            this.nbNonLus = cfg.unread;
        },

        /* ── Défilement ── */
        defile() {
            const el = this.$refs.chatBody;
            this.enBas = el.scrollHeight - el.scrollTop - el.clientHeight < 90;
            if (this.enBas) this.nouveaux = 0;
            if (el.scrollTop < 60) this.loadMore();
        },
        async toutEnBas() {
            if (this.hasNewer) await this.charger();
            this.$nextTick(() => { const el = this.$refs.chatBody; el.scrollTop = el.scrollHeight; this.enBas = true; this.nouveaux = 0; });
        },
        viser(id, briller = true) {
            const el = this.$refs.chatBody.querySelector(`[data-msg="${id}"]`);
            if (!el) return;
            el.scrollIntoView({ block: 'center' });
            if (briller) { this.vise = id; setTimeout(() => { this.vise = null; }, 1800); }
        },
        async allerA(id) {
            if (!id) return;
            if (!this.messages.some((m) => m.id === id)) {
                const d = await tenter(() => api(`/messages/${convId}/messages?around=${id}`));
                if (!d) return;
                this.messages = d.data.reverse();
                this.hasMore = d.has_more; this.hasNewer = d.has_newer; this.enBas = false;
            }
            this.$nextTick(() => this.viser(id));
        },

        /* ── Affichage ── */
        mien(m) { return m.sender_id === moi; },
        heure, jour, duree, quand,
        nouveauJour(i) { return i === 0 || new Date(this.messages[i - 1].created_at).toDateString() !== new Date(this.messages[i].created_at).toDateString(); },
        suite(i) {
            const a = this.messages[i - 1], b = this.messages[i];
            return !!a && a.sender_id === b.sender_id && a.type !== 'system' && !this.nouveauJour(i) && new Date(b.created_at) - new Date(a.created_at) < 300000;
        },
        membre(id) { return (cfg.members || []).find((u) => u.id === id); },
        nomDe(id, expediteur) { return id === moi ? trad('Vous') : (this.membre(id)?.first_name || expediteur?.first_name || trad('Membre')); },
        couleur(id) { return COULEURS[id % COULEURS.length]; },
        poids(o) { if (!o) return ''; return o > 1048576 ? (o / 1048576).toFixed(1) + ' Mo' : Math.max(1, Math.round(o / 1024)) + ' ko'; },
        apercu(m) {
            if (!m) return '';
            if (m.is_deleted_for_all) return trad('Message supprimé');
            const k = m.meta?.kind;
            if (k === 'unique') return '👁 ' + trad('Vue unique');
            if (k === 'poll') return '📊 ' + m.meta.question;
            if (k === 'location') return '📍 ' + trad('Position');
            if (k === 'contact') return '👤 ' + m.meta.name;
            if (m.content) return m.content.slice(0, 120);
            return { image: '📷 ' + trad('Photo'), video: '🎬 ' + trad('Vidéo'), audio: '🎤 ' + trad('Message vocal'), gif: 'GIF', sticker: '💟 ' + trad('Sticker'), file: '📎 ' + (m.attachment_name || trad('Fichier')) }[m.type] || '';
        },
        seulEmoji(m) {
            const t = m.content;
            return m.type === 'text' && !m.meta?.kind && !m.reply_to && !!t && t.length <= 14 && /\p{Extended_Pictographic}/u.test(t) && /^(?:\p{Extended_Pictographic}|\p{Emoji_Modifier}|\u200d|\ufe0f|\s)+$/u.test(t);
        },
        /** Texte du message : d'abord neutralisé, puis *gras*, _italique_, ~barré~, ```code```, liens et mentions. */
        mise(m) {
            if (!m.content) return '';
            const mentions = (m.meta?.mentions || []).map((id) => this.membre(id)?.first_name).filter(Boolean);
            const style = (brut) => {
                let s = echapper(brut);
                for (const [signe, balise] of [['\\*', 'b'], ['_', 'i'], ['~', 's']]) {
                    s = s.replace(new RegExp(`(^|[\\s(])${signe}(?!\\s)([^${signe}\\n]+?)${signe}(?=$|[\\s).,!?:;])`, 'g'), `$1<${balise}>$2</${balise}>`);
                }
                mentions.forEach((nom) => { s = s.split('@' + echapper(nom)).join(`<span class="wa-mention">@${echapper(nom)}</span>`); });
                return s;
            };
            return m.content.split(/(```[\s\S]+?```)/).map((bloc) => {
                if (bloc.startsWith('```') && bloc.endsWith('```') && bloc.length > 6) return `<code>${echapper(bloc.slice(3, -3))}</code>`;
                return bloc.split(/(https?:\/\/[^\s<>"']+)/).map((p, i) => (i % 2 ? `<a href="${echapper(p)}" target="_blank" rel="noopener nofollow">${echapper(p)}</a>` : style(p))).join('');
            }).join('');
        },

        /* ── Accusés : une coche (envoyé), deux grises (distribué), deux bleues (lu) ── */
        destinataires(m) { return (cfg.members || []).filter((u) => u.id !== m.sender_id && (!u.joined_at || new Date(u.joined_at) - 60000 <= new Date(m.created_at))); },
        statut(m) {
            if (m.etat) return m.etat;
            const dest = this.destinataires(m);
            if (!dest.length) return 'sent';
            const lus = new Set((m.reads || []).map((r) => r.user_id));
            if (dest.every((u) => lus.has(u.id))) return 'read';
            const recus = new Set([...lus, ...(m.deliveries || []).map((d) => d.user_id)]);
            return dest.every((u) => recus.has(u.id)) ? 'delivered' : 'sent';
        },
        libelleStatut(m) {
            const s = this.statut(m);
            const lus = (m.reads || []).filter((r) => r.user_id !== moi).length;
            if (cfg.group && lus && s !== 'read') return `${trad('Lu par')} ${lus}`;
            return { attente: trad('En attente du réseau'), echec: trad('Message non envoyé'), sent: trad('Envoyé'), delivered: trad('Distribué'), read: trad('Lu') }[s];
        },
        markRead() {
            if (document.hidden) return;
            api(`/messages/${convId}/read`, 'POST').then(() => { window.Alpine.store('messages').fetchCount(); window.dispatchEvent(new Event('discussions-changees')); }).catch(() => {});
        },

        /* ── Temps réel ── */
        ecouter() {
            if (!window.Echo) return;
            const noter = (ids, champ, valeur) => this.messages.forEach((m) => {
                if (ids.includes(m.id) && !(m[champ] || []).some((r) => r.user_id === valeur.user_id)) m[champ] = [...(m[champ] || []), valeur];
            });
            window.Echo.private(`conversation.${convId}`)
                .listen('.MessageSent', (e) => {
                    if (!e.message) return;
                    this.activite = '';
                    const neuf = this.ajouter(e.message);
                    if (this.enBas) this.$nextTick(() => this.toutEnBas()); else if (neuf) this.nouveaux++;
                    if (neuf) this.markRead();
                    if (e.message.type === 'system') this.chargerInfos();
                })
                .listen('.MessagesRead', (e) => { if (cfg.receipts) noter(e.message_ids, 'reads', { user_id: e.user_id, read_at: e.read_at }); })
                .listen('.MessagesDelivered', (e) => noter(e.message_ids, 'deliveries', { user_id: e.user_id, delivered_at: e.delivered_at }))
                .listen('.MessageReactionChanged', (e) => { const m = this.messages.find((x) => x.id === e.message_id); if (m) m.reactions = e.reactions; })
                .listen('.MessageDeleted', (e) => this.marquerSupprime(e.message_id))
                .listen('.MessageUpdated', (e) => this.appliquer(e.message_id, e.patch))
                .listenForWhisper('typing', (e) => this.signalerActivite(e, trad('écrit…')))
                .listenForWhisper('recording', (e) => this.signalerActivite(e, trad('enregistre un audio…')));
        },
        signalerActivite(e, texte) {
            this.activite = (cfg.group && e?.name ? e.name + ' ' : '') + texte;
            clearTimeout(this._finActivite);
            this._finActivite = setTimeout(() => { this.activite = ''; }, 2800);
        },
        chuchoter(quoi) { window.Echo?.private(`conversation.${convId}`).whisper(quoi, { name: this.membre(moi)?.first_name || '' }); },
        appliquer(id, patch) {
            const m = this.messages.find((x) => x.id === id);
            if (!m) return;
            const { played_by, opened_by, ...reste } = patch;
            Object.assign(m, reste);
            if (played_by || opened_by) {
                const u = played_by || opened_by, champ = played_by ? 'played_at' : 'opened_at';
                const d = (m.deliveries || []).find((x) => x.user_id === u);
                if (d) d[champ] = new Date().toISOString(); else m.deliveries = [...(m.deliveries || []), { user_id: u, [champ]: new Date().toISOString() }];
            }
        },
        marquerSupprime(id) {
            const m = this.messages.find((x) => x.id === id);
            if (m) Object.assign(m, { is_deleted_for_all: true, content: null, meta: null, attachment_url: null, gif_url: null, sticker_url: null, reactions: [], reply_to: null, type: 'text' });
        },

        /* ── Présence ── */
        async relevePresence() { try { this.presence = await api(`/conversations/${convId}/presence`); } catch { /* sans réseau */ } },
        sousTitre() {
            if (this.activite) return this.activite;
            if (cfg.group) {
                const noms = (cfg.members || []).filter((u) => u.id !== moi).map((u) => u.first_name);
                return [...noms.slice(0, 6), trad('vous')].join(', ');
            }
            if (this.presence.online) return trad('En ligne');
            const vu = this.presence.last_seen;
            return vu ? `${trad('vu')} ${jour(vu).toLowerCase()} ${trad('à')} ${heure(vu)}` : '';
        },
        async chargerInfos() {
            try {
                const d = await api(`/conversations/${convId}/info`);
                this.epingles = d.pinned;
                cfg.admin = d.my_role === 'admin'; cfg.adminsOnly = d.admins_only; cfg.blocked = !!d.other?.blocked;
                cfg.members = d.members.map((u) => ({ ...u, first_name: this.membre(u.id)?.first_name || u.name.split(' ')[0] }));
            } catch { /* la discussion reste utilisable */ }
        },
        epingleSuivante() {
            const p = this.epingles[this.epingleRang % this.epingles.length];
            this.epingleRang++;
            if (p) this.allerA(p.message_id);
        },
        estEpingle(m) { return !!m && this.epingles.some((p) => p.message_id === m.id); },

        /* ── Saisie ── */
        saisie() {
            this.ajusterSaisie();
            if (!this.modification) { if (this.newMessage) localStorage.setItem(cleBrouillon, this.newMessage); else localStorage.removeItem(cleBrouillon); }
            if (cfg.group) {
                const m = this.newMessage.slice(0, this.$refs.input.selectionStart).match(/(?:^|\s)@([\p{L}\p{N}_-]*)$/u);
                this.mentionsProposees = m ? (cfg.members || []).filter((u) => u.id !== moi && u.name.toLowerCase().includes(m[1].toLowerCase())).slice(0, 6) : [];
            }
            if (Date.now() - (this._dernierChuchot || 0) > 1500) { this._dernierChuchot = Date.now(); this.chuchoter('typing'); }
        },
        ajusterSaisie() {
            const t = this.$refs.input;
            if (!t) return;
            t.style.height = 'auto';
            t.style.height = Math.min(t.scrollHeight || 24, 128) + 'px';
        },
        touche(e) { if (e.key === 'Enter' && !e.shiftKey && !e.isComposing) { e.preventDefault(); this.send(); } },
        inserer(emoji) {
            const t = this.$refs.input, a = t.selectionStart ?? this.newMessage.length, b = t.selectionEnd ?? a;
            this.newMessage = this.newMessage.slice(0, a) + emoji + this.newMessage.slice(b);
            this.$nextTick(() => { t.setSelectionRange(a + emoji.length, a + emoji.length); this.saisie(); });
        },
        mentionner(u) {
            const t = this.$refs.input, a = t.selectionStart;
            const avant = this.newMessage.slice(0, a).replace(/@([\p{L}\p{N}_-]*)$/u, '@' + u.first_name + ' ');
            this.newMessage = avant + this.newMessage.slice(a);
            this.mentionsChoisies[u.id] = u.first_name;
            this.mentionsProposees = [];
            this.$nextTick(() => { t.focus(); t.setSelectionRange(avant.length, avant.length); });
        },
        annulerContexte() { if (this.modification) this.newMessage = ''; this.reponse = null; this.modification = null; this.$nextTick(() => this.ajusterSaisie()); },
        echappe() {
            if (this.vue) return this.vueFermer();
            if (this.envoi.length) return this.envoiAnnuler();
            this.menu = null; this.infos = null; this.reactionsVoir = null; this.suppression = []; this.selection = [];
            this.transfert.ouvert = false; this.contact.ouvert = false; this.sondage.ouvert = false;
            this.emojisOuverts = false; this.joindreOuvert = false;
        },

        /* ── Envoi : le message apparaît tout de suite (horloge), et part dès que le réseau le permet ── */
        async send() {
            const texte = this.newMessage.trim();
            if (!texte) return;
            if (this.modification) {
                const m = this.modification;
                const d = await tenter(() => api(`/message/${m.id}`, 'PUT', { content: texte }));
                if (d) { this.appliquer(m.id, d); this.annulerContexte(); }
                return;
            }
            const extras = {};
            if (this.reponse) extras.reply_to_id = this.reponse.id;
            const mentions = Object.entries(this.mentionsChoisies).filter(([, nom]) => texte.includes('@' + nom)).map(([id]) => id);
            if (mentions.length) extras['mentions[]'] = mentions;
            this.envoyer({ content: texte, extras });
            this.newMessage = ''; this.reponse = null; this.mentionsChoisies = {}; this.mentionsProposees = []; this.emojisOuverts = false;
            localStorage.removeItem(cleBrouillon);
            this.$nextTick(() => { this.ajusterSaisie(); this.toutEnBas(); });
        },
        envoyerTexte(t) { this.newMessage = t; this.send(); },
        /** Un sticker ou un GIF part tout seul : le texte en cours d'écriture reste dans le champ. */
        envoyerSticker(s) {
            const extras = { sticker_id: s.id };
            if (this.reponse) extras.reply_to_id = this.reponse.id;
            this.envoyer({ extras, local: s.kind === 'gif' ? { type: 'gif', gif_url: s.url } : { type: 'sticker', sticker_url: s.url } });
            this.reponse = null;
            this.$nextTick(() => this.toutEnBas());
        },
        async mettreDeCote(m) {
            this.menu = null;
            const d = await tenter(() => api('/stickers/garder', 'POST', { url: m.sticker_url || m.gif_url }));
            if (d) dire(trad('Ajouté à vos favoris'), 'success');
        },
        envoyer({ content = '', file = null, extras = {}, local = {} }) {
            const cid = Date.now().toString(36) + Math.random().toString(36).slice(2, 10);
            const bulle = {
                id: 'tmp-' + cid, client_key: cid, client_id: cid, sender_id: moi, type: 'text', content, created_at: new Date().toISOString(),
                etat: 'attente', reactions: [], reads: [], deliveries: [], poll_votes: [],
                reply_to: this.reponse, reply_to_id: this.reponse?.id, ...local,
            };
            this.messages.push(bulle);
            const copie = JSON.parse(JSON.stringify(bulle));
            if (copie.attachment_url?.startsWith('blob:')) delete copie.attachment_url;     // lien valable seulement tant que la page est ouverte
            const item = { cid, moi, convId, content, champs: champsDe(extras), fichier: file, nom: file?.name || null, bulle: copie, ordre: prochainOrdre() };
            this.garder(item);
        },
        /** Gardé dans l'appareil AVANT de partir : ni une coupure ni une fermeture ne le font perdre. */
        async garder(item) {
            try { await window.AttasaFile.mettre(item); } catch {
                const m = this.messages.find((x) => x.client_key === item.cid);
                if (m) m.etat = 'echec';
                return dire(trad('Espace insuffisant sur l\'appareil : ce message n\'a pas pu être gardé.'));
            }
            this.traiter();
        },
        traiter() { envoyerEnAttente(); },
        envoiTermine(info) {
            if (!info || info.convId !== convId) return;
            if (info.message) { this.ajouter(info.message); return; }
            const m = this.messages.find((x) => x.client_key === info.cid);
            if (m) { m.etat = 'echec'; dire(info.erreur); }
        },
        async reprendreFile() {
            if (!window.AttasaFile) return;
            // Messages restés en attente sous l'ancienne version
            try {
                for (const i of JSON.parse(localStorage.getItem(cleFile) || '[]')) {
                    await window.AttasaFile.mettre({ cid: i.cid, moi, convId, content: i.content, champs: champsDe(i.extras), fichier: null, nom: null, ordre: prochainOrdre(),
                        bulle: { id: 'tmp-' + i.cid, client_key: i.cid, client_id: i.cid, sender_id: moi, type: 'text', content: i.content, created_at: new Date().toISOString(), reactions: [] } });
                }
                localStorage.removeItem(cleFile);
            } catch { localStorage.removeItem(cleFile); }
            const items = (await enAttenteDe(moi)).filter((i) => i.convId === convId);
            items.filter((i) => !this.messages.some((m) => m.client_id === i.cid)).forEach((i) => {
                const bulle = { ...i.bulle, etat: i.echec ? 'echec' : 'attente' };
                if (i.fichier && bulle.meta?.kind !== 'unique') bulle.attachment_url = URL.createObjectURL(i.fichier);
                this.messages.push(bulle);
            });
            if (items.length) this.$nextTick(() => this.toutEnBas());
            this.traiter();
        },
        async reessayer(m) {
            const item = (await enAttenteDe(moi)).find((i) => i.cid === m.client_key);
            if (!item) return;
            delete item.echec;
            m.etat = 'attente';
            await window.AttasaFile.mettre(item);
            this.traiter();
        },

        /* ── Pièces jointes ── */
        choisirFichiers(e, document_ = false) { const f = [...e.target.files]; e.target.value = ''; this.preparer(f, document_); },
        deposer(e) { if (e.dataTransfer?.files?.length) this.preparer([...e.dataTransfer.files]); },
        coller(e) { const f = [...(e.clipboardData?.files || [])]; if (f.length) { e.preventDefault(); this.preparer(f); } },
        preparer(fichiers, enDocument = false) {
            if (!fichiers.length) return;
            this.envoi = fichiers.slice(0, 10).map((file) => {
                const type = enDocument ? 'file' : file.type.startsWith('image/') ? 'image' : file.type.startsWith('video/') ? 'video' : file.type.startsWith('audio/') ? 'audio' : 'file';
                const visuel = type === 'image' || type === 'video';
                return { file, type, visuel, url: URL.createObjectURL(file) };
            });
            this.envoiRang = 0; this.vueUnique = false; this.joindreOuvert = false;
            this.legende = this.newMessage.trim();
        },
        envoiAnnuler() { this.envoi.forEach((f) => URL.revokeObjectURL(f.url)); this.envoi = []; },
        envoiConfirmer() {
            const unique = this.vueUnique && this.envoi.length === 1 && this.envoi[0].visuel;
            this.envoi.forEach((f, i) => {
                const extras = {};
                if (i === 0 && this.reponse) extras.reply_to_id = this.reponse.id;
                if (unique) extras.view_once = 1;
                const local = unique
                    ? { type: f.type, meta: { kind: 'unique', media: f.type } }
                    : { type: f.type, attachment_url: f.url, attachment_name: f.file.name, attachment_size: f.file.size };
                this.envoyer({ content: i === 0 && !unique ? this.legende.trim() : '', file: f.file, extras, local });
            });
            this.envoi = []; this.reponse = null; this.newMessage = ''; this.legende = '';
            localStorage.removeItem(cleBrouillon);
            this.$nextTick(() => { this.ajusterSaisie(); this.toutEnBas(); });
        },
        envoyerPosition() {
            this.joindreOuvert = false;
            if (!navigator.geolocation) return dire(trad('La position n\'est pas disponible sur cet appareil.'));
            dire(trad('Recherche de votre position…'), 'info');
            navigator.geolocation.getCurrentPosition(({ coords }) => {
                const lat = +coords.latitude.toFixed(6), lng = +coords.longitude.toFixed(6);
                this.envoyer({ extras: { kind: 'location', lat, lng }, local: { meta: { kind: 'location', lat, lng } } });
                this.$nextTick(() => this.toutEnBas());
            }, () => dire(trad('Autorisez l\'accès à la position pour la partager.')), { enableHighAccuracy: true, timeout: 15000 });
        },
        contactOuvrir() { this.joindreOuvert = false; this.contact = { ouvert: true, q: '', liste: [] }; this.contactsCharger(); },
        async contactsCharger() { try { this.contact.liste = await api('/conversations/contacts?q=' + encodeURIComponent(this.contact.q.trim())); } catch { this.contact.liste = []; } },
        contactEnvoyer(u) {
            this.contact.ouvert = false;
            this.envoyer({ extras: { kind: 'contact', contact_id: u.id }, local: { meta: { kind: 'contact', user_id: u.id, name: u.name, username: u.username, avatar: u.avatar_url } } });
            this.$nextTick(() => this.toutEnBas());
        },
        sondageOuvrir() { this.joindreOuvert = false; this.sondage = { ouvert: true, question: '', options: ['', ''], multiple: false }; },
        sondageAjuster() { const o = this.sondage.options; if (o.length < 12 && o.every((x) => x.trim())) o.push(''); },
        sondageEnvoyer() {
            const question = this.sondage.question.trim(), options = [...new Set(this.sondage.options.map((o) => o.trim()).filter(Boolean))];
            if (!question || options.length < 2) return dire(trad('Écrivez une question et au moins deux options différentes.'));
            const multiple = this.sondage.multiple;
            this.envoyer({ extras: { kind: 'poll', poll_question: question, 'poll_options[]': options, poll_multiple: multiple ? 1 : 0 }, local: { meta: { kind: 'poll', question, options, multiple } } });
            this.sondage.ouvert = false;
            this.$nextTick(() => this.toutEnBas());
        },
        votants(m, n) { return (m.poll_votes || []).filter((v) => v.option === n).map((v) => v.user_id); },
        aVote(m, n) { return this.votants(m, n).includes(moi); },
        part(m, n) { const total = new Set((m.poll_votes || []).map((v) => v.user_id)).size; return total ? Math.round(this.votants(m, n).length / total * 100) : 0; },
        async voter(m, n) {
            if (m.etat) return;
            const miens = (m.poll_votes || []).filter((v) => v.user_id === moi).map((v) => v.option);
            const options = miens.includes(n) ? miens.filter((x) => x !== n) : (m.meta.multiple ? [...miens, n] : [n]);
            const d = await tenter(() => api(`/message/${m.id}/vote`, 'POST', { options }));
            if (d) m.poll_votes = d.poll_votes;
        },
        async ecrireA(id) { const d = await tenter(() => api('/conversations/private', 'POST', { user_id: id })); if (d) window.location = '/messages/' + d.conversation_id; },

        /* ── Appels ── */
        appeler(type) { this.$dispatch('start-call', { conversation_id: convId, type }); },
        titreAppel(m) {
            const nom = m.meta?.call_type === 'video' ? trad('Appel vidéo') : trad('Appel vocal');
            if (this.mien(m)) return `${nom} ${trad('sortant')}`;
            return m.meta?.status === 'ended' ? `${nom} ${trad('entrant')}` : `${nom} ${trad('manqué')}`;
        },

        /* ── Menu d'un message, glisser pour répondre, sélection ── */
        menuOuvrir(m) {
            if (m.type === 'system' || this.selection.length) return;
            if (m.etat) { this.suppression = [m]; return; }
            this.plusReactions = false; this.menu = m;
        },
        rangClic(m, e) {
            if (!this.selection.length || m.etat) return;
            e.preventDefault(); e.stopPropagation();
            this.selection = this.selection.includes(m.id) ? this.selection.filter((x) => x !== m.id) : [...this.selection, m.id];
        },
        toucheDebut(m, e) {
            const t = e.touches[0];
            this._touche = { x: t.clientX, y: t.clientY, dx: 0, el: e.currentTarget, long: setTimeout(() => { if (this._touche) this._touche.consomme = true; this.menuOuvrir(m); navigator.vibrate?.(15); }, 450) };
        },
        toucheBouge(m, e) {
            const g = this._touche;
            if (!g) return;
            const t = e.touches[0], dx = t.clientX - g.x, dy = t.clientY - g.y;
            if (Math.abs(dx) > 10 || Math.abs(dy) > 10) clearTimeout(g.long);
            if (!this.selection.length && dx > 14 && Math.abs(dx) > Math.abs(dy) * 1.5) { g.dx = dx; g.el.classList.add('glisse'); g.el.style.transform = `translateX(${Math.min(dx, 72)}px)`; }
        },
        toucheFin(m, e) {
            const g = this._touche;
            if (!g) return;
            clearTimeout(g.long);
            g.el.style.transform = '';
            g.el.classList.remove('glisse');
            if (g.consomme) e.preventDefault();
            else if (g.dx > 60 && !m.etat && !m.is_deleted_for_all) this.repondre(m);
            this._touche = null;
        },
        toucheAnnule() { if (this._touche) { clearTimeout(this._touche.long); this._touche.el.style.transform = ''; this._touche.el.classList.remove('glisse'); } this._touche = null; },
        repondre(m) { this.reponse = m; this.modification = null; this.menu = null; this.$nextTick(() => this.$refs.input?.focus()); },
        transferable(m) { return !!m && !m.etat && !m.is_deleted_for_all && m.meta?.kind !== 'unique' && !['call_log', 'system'].includes(m.type); },
        modifiable(m) { return !!m && this.mien(m) && !m.etat && !m.is_deleted_for_all && !m.meta?.kind && !!m.content && !['call_log', 'gif', 'sticker'].includes(m.type) && Date.now() - new Date(m.created_at) < 15 * 60000; },
        modifier(m) { this.modification = m; this.reponse = null; this.newMessage = m.content; this.menu = null; this.$nextTick(() => { this.ajusterSaisie(); this.$refs.input.focus(); }); },
        async copier(msgs) {
            const texte = msgs.length === 1 ? (msgs[0].content || '') : msgs.map((m) => `[${quand(m.created_at)}] ${this.nomDe(m.sender_id, m.sender)} : ${this.apercu(m)}`).join('\n');
            try { await navigator.clipboard.writeText(texte); dire(trad('Copié'), 'success'); } catch { dire(trad('Copie impossible sur cet appareil.')); }
            this.menu = null;
        },
        async important(m) { this.menu = null; const d = await tenter(() => api(`/message/${m.id}/star`, 'POST')); if (d) m.starred = d.starred; },
        async epingler(m) {
            const deja = this.estEpingle(m);
            this.menu = null;
            const d = await tenter(() => api(`/message/${m.id}/pin`, deja ? 'DELETE' : 'POST'));
            if (d) { dire(deja ? trad('Message désépinglé') : trad('Message épinglé'), 'success'); this.chargerInfos(); this.rattraper(); }
        },
        async infosMessage(m) { this.menu = null; this.infos = await tenter(() => api(`/message/${m.id}/info`)); },
        signaler(m) { this.menu = null; window.reportContent('App\\Models\\Message', m.id); },
        reactions(m) {
            const g = {};
            (m.reactions || []).forEach((r) => { (g[r.emoji] ||= { emoji: r.emoji, count: 0, mine: false }).count++; if (r.user_id === moi) g[r.emoji].mine = true; });
            return Object.values(g);
        },
        maReaction(m) { return (m?.reactions || []).find((r) => r.user_id === moi)?.emoji; },
        async react(m, emoji) {
            this.menu = null; this.reactionsVoir = null;
            const d = await tenter(() => api(`/message/${m.id}/react`, 'POST', { emoji }));
            if (d) m.reactions = d.reactions;
        },

        /* ── Suppression ── */
        supprimerDemander(msgs) { this.menu = null; this.suppression = msgs; },
        suppressionPourTous() { return this.suppression.every((m) => !m.etat && !m.is_deleted_for_all && m.type !== 'call_log' && (this.mien(m) || (cfg.group && cfg.admin))); },
        async supprimer(pourTous) {
            const liste = this.suppression;
            this.suppression = []; this.selection = [];
            for (const m of liste) {
                if (m.etat) {
                    await window.AttasaFile?.retirer(m.client_key);
                } else if (!await tenter(() => api(`/message/${m.id}?for_all=${pourTous ? 1 : 0}`, 'DELETE'))) continue;
                if (pourTous) this.marquerSupprime(m.id); else this.messages = this.messages.filter((x) => x.id !== m.id);
            }
            window.dispatchEvent(new Event('discussions-changees'));
        },
        selectionMessages() { return this.messages.filter((m) => this.selection.includes(m.id)); },
        async selectionImportant() { for (const m of this.selectionMessages().filter((x) => !x.starred && !x.is_deleted_for_all)) await this.important(m); this.selection = []; },
        selectionCopier() { this.copier(this.selectionMessages()); this.selection = []; },

        /* ── Transfert ── */
        async transfererOuvrir(msgs) {
            const possibles = msgs.filter((m) => this.transferable(m));
            this.menu = null;
            if (!possibles.length) return dire(trad('Ces messages ne peuvent pas être transférés.'));
            this.transfert = { ouvert: true, liste: [], choisis: [], q: '', msgs: possibles, envoi: false };
            const d = await tenter(() => api('/messages/liste'));
            if (d) this.transfert.liste = d;
        },
        transfererCocher(id) {
            const c = this.transfert.choisis;
            if (c.includes(id)) this.transfert.choisis = c.filter((x) => x !== id);
            else if (c.length >= 5) dire(trad('Cinq discussions au maximum.'));
            else this.transfert.choisis = [...c, id];
        },
        async transferer() {
            this.transfert.envoi = true;
            const { msgs, choisis } = this.transfert;
            for (const m of msgs) if (!await tenter(() => api(`/message/${m.id}/forward`, 'POST', { conversation_ids: choisis }))) break;
            this.transfert.ouvert = false; this.selection = [];
            dire(trad('Transféré'), 'success');
            if (choisis.includes(convId)) await this.rattraper();
            window.dispatchEvent(new Event('discussions-changees'));
        },

        /* ── Recherche dans la discussion ── */
        rechercheOuvrir() { this.recherche = { ouverte: true, q: '', resultats: [], rang: 0 }; this.$nextTick(() => this.$refs.rechercheChamp.focus()); },
        async rechercheLancer() {
            const q = this.recherche.q.trim();
            if (q.length < 2) { this.recherche.resultats = []; return; }
            const d = await tenter(() => api(`/conversations/${convId}/search?q=${encodeURIComponent(q)}`));
            this.recherche.resultats = d || []; this.recherche.rang = 0;
            if (this.recherche.resultats.length) this.allerA(this.recherche.resultats[0].id);
        },
        rechercheAller(sens) {
            const n = this.recherche.resultats.length;
            if (!n) return;
            this.recherche.rang = (this.recherche.rang + sens + n) % n;
            this.allerA(this.recherche.resultats[this.recherche.rang].id);
        },

        /* ── Photos et vidéos ── */
        voir(m) {
            if (this.selection.length || this._touche?.consomme) return;
            this.vue = { id: m.id, url: m.attachment_url, type: m.type, nom: this.nomDe(m.sender_id, m.sender), date: m.created_at, legende: m.content || '' };
        },
        vueGlisse(e) {
            if (!this.vue || this.vue.unique) return;
            const dx = e.changedTouches[0].clientX - this.vueX;
            if (Math.abs(dx) < 60) return;
            const images = this.messages.filter((m) => ['image', 'video'].includes(m.type) && !m.meta?.kind && !m.is_deleted_for_all);
            const i = images.findIndex((m) => m.id === this.vue.id), suivant = images[i + (dx < 0 ? 1 : -1)];
            if (suivant) this.voir(suivant);
        },
        vueFermer() { if (this.vue?.unique) URL.revokeObjectURL(this.vue.url); this.vue = null; },
        ouverte(m) { return (m.deliveries || []).some((d) => d.opened_at && (this.mien(m) ? d.user_id !== moi : d.user_id === moi)); },
        etatUnique(m) {
            if (this.mien(m)) return this.ouverte(m) ? trad('Ouverte') : trad('Pas encore ouverte');
            return this.ouverte(m) ? trad('Ouverte') : trad('Toucher pour ouvrir (une seule fois)');
        },
        async ouvrirUnique(m) {
            if (this.mien(m) || m.etat || this.selection.length) return;
            if (this.ouverte(m)) return dire(trad('Cette vue unique a déjà été ouverte.'), 'info');
            const r = await fetch(`/message/${m.id}/vue-unique`, { method: 'POST', headers: { 'X-CSRF-TOKEN': jeton(), Accept: 'application/json' } }).catch(() => null);
            if (!r?.ok) return dire(r?.status === 410 ? trad('Cette vue unique a déjà été ouverte.') : trad('Réseau indisponible'));
            const blob = await r.blob();
            this.appliquer(m.id, { opened_by: moi });
            this.vue = { id: m.id, url: URL.createObjectURL(blob), type: m.meta.media, unique: true, nom: this.nomDe(m.sender_id, m.sender), date: m.created_at };
        },

        /* ── Messages vocaux : lecture ── */
        onde(id) { let x = (Number(id) || 7) * 9301 + 49297; return Array.from({ length: 32 }, () => { x = (x * 9301 + 49297) % 233280; return 20 + Math.round(x / 233280 * 80); }); },
        jouer(m) {
            if (!this._audio) {
                this._audio = new Audio();
                this._audio.addEventListener('timeupdate', () => {
                    const enCours = this.messages.find((x) => x.id === this.lecture.id);
                    const total = Number.isFinite(this._audio.duration) && this._audio.duration ? this._audio.duration : enCours?.duration;
                    this.lecture.temps = this._audio.currentTime;
                    this.lecture.part = total ? this._audio.currentTime / total : 0;
                });
                this._audio.addEventListener('ended', () => {
                    const i = this.messages.findIndex((x) => x.id === this.lecture.id), fini = this.messages[i], suivant = this.messages[i + 1];
                    this.lecture = { ...this.lecture, pause: true, part: 0, temps: 0 };
                    // Comme d'habitude : les vocaux qui se suivent s'enchaînent
                    if (fini && suivant?.type === 'audio' && suivant.sender_id === fini.sender_id) this.jouer(suivant);
                });
            }
            if (this.lecture.id === m.id) {
                if (this.lecture.pause) this._audio.play().catch(() => {}); else this._audio.pause();
                this.lecture.pause = !this.lecture.pause;
                return;
            }
            this._audio.src = m.attachment_url;
            this._audio.playbackRate = this.lecture.vitesse;
            this.lecture = { id: m.id, pause: false, part: 0, temps: 0, vitesse: this.lecture.vitesse };
            this._audio.play().catch(() => { this.lecture.pause = true; });
            if (!this.mien(m) && !m.etat && !this.ecoute(m)) {
                api(`/message/${m.id}/played`, 'POST').then(() => this.appliquer(m.id, { played_by: moi })).catch(() => {});
            }
        },
        avancer(m, e) {
            const rect = e.currentTarget.getBoundingClientRect(), part = (e.clientX - rect.left) / rect.width;
            if (this.lecture.id !== m.id) this.jouer(m);
            const total = Number.isFinite(this._audio.duration) && this._audio.duration ? this._audio.duration : m.duration;
            if (total) this._audio.currentTime = part * total;
        },
        changerVitesse() { this.lecture.vitesse = this.lecture.vitesse === 1 ? 1.5 : (this.lecture.vitesse === 1.5 ? 2 : 1); this._audio.playbackRate = this.lecture.vitesse; },
        ecoute(m) {
            if (this.mien(m)) { const d = this.destinataires(m); return d.length > 0 && d.every((u) => (m.deliveries || []).some((x) => x.user_id === u.id && x.played_at)); }
            return (m.deliveries || []).some((x) => x.user_id === moi && x.played_at);
        },

        /* ── Messages vocaux : enregistrement ──
         * Maintenir le micro et relâcher envoie ; glisser à gauche annule ; glisser vers le haut verrouille.
         * Un simple toucher enregistre aussi (mode verrouillé), jusqu'à « Envoyer ».
         */
        vocAppui(e) {
            if (e.button > 0 || this.voc.on) return;
            const depart = { t: Date.now(), x: e.clientX, y: e.clientY };
            this._dernierAppui = depart.t;
            this.vocLancer();
            const fin = () => { window.removeEventListener('pointermove', bouge); window.removeEventListener('pointerup', lache); window.removeEventListener('pointercancel', annule); };
            const bouge = (ev) => {
                if (depart.x - ev.clientX > 90) { this.vocAnnuler(); fin(); } else if (depart.y - ev.clientY > 70) { this.voc.verrou = true; fin(); }
            };
            const lache = () => { this._dernierAppui = Date.now(); if (Date.now() - depart.t > 600 && this._mr?.state === 'recording') this.vocEnvoyer(); else this.voc.verrou = true; fin(); };
            const annule = () => { this.voc.verrou = true; fin(); };
            window.addEventListener('pointermove', bouge);
            window.addEventListener('pointerup', lache);
            window.addEventListener('pointercancel', annule);
        },
        vocDemarrer() {
            if (Date.now() - (this._dernierAppui || 0) < 700) return;   // déjà pris en charge par l'appui
            if (this.voc.on) return this.vocEnvoyer();
            this.vocLancer(true);
        },
        async vocLancer(verrou = false) {
            if (this.voc.on) return;
            this.voc = { on: true, secondes: 0, verrou, pause: false };
            this._mr = null; this._bouts = [];
            try {
                this._flux = await navigator.mediaDevices.getUserMedia({ audio: true });
            } catch {
                this.voc.on = false;
                return dire(trad("Micro indisponible : autorisez l'accès au micro dans votre navigateur."));
            }
            if (!this.voc.on) { this._flux.getTracks().forEach((t) => t.stop()); return; }
            const type = ['audio/webm;codecs=opus', 'audio/webm', 'audio/mp4', 'audio/ogg'].find((t) => window.MediaRecorder?.isTypeSupported?.(t)) || '';
            this._mr = new MediaRecorder(this._flux, type ? { mimeType: type } : undefined);
            this._mr.ondataavailable = (ev) => { if (ev.data?.size) this._bouts.push(ev.data); };
            this._mr.start();
            this._tic = setInterval(() => {
                if (this.voc.pause) return;
                this.voc.secondes++;
                if (this.voc.secondes % 2 === 0) this.chuchoter('recording');
                if (this.voc.secondes >= 300) this.vocEnvoyer();   // 5 minutes au plus
            }, 1000);
        },
        vocFermer() {
            clearInterval(this._tic); this._tic = null;
            this._flux?.getTracks().forEach((t) => t.stop());
            this._flux = null; this.voc.on = false;
        },
        vocPause() {
            if (!this._mr) return;
            if (this.voc.pause) this._mr.resume(); else this._mr.pause();
            this.voc.pause = !this.voc.pause;
        },
        vocAnnuler() {
            if (!this.voc.on) return;
            if (this._mr) { try { this._mr.onstop = null; this._mr.stop(); } catch { /* déjà arrêté */ } }
            this._bouts = []; this.vocFermer();
        },
        vocEnvoyer() {
            if (!this.voc.on || !this._mr) return;
            const secondes = this.voc.secondes, mr = this._mr;
            mr.onstop = () => {
                const type = mr.mimeType || 'audio/webm';
                const ext = type.includes('mp4') ? 'm4a' : (type.includes('ogg') ? 'ogg' : 'webm');
                const blob = new Blob(this._bouts, { type });
                this._bouts = [];
                if (!blob.size || secondes < 1) return dire(trad('Message vocal trop court.'));
                const file = new File([blob], `vocal-${Date.now()}.${ext}`, { type });
                const extras = { duration: secondes, type: 'audio' };
                if (this.reponse) extras.reply_to_id = this.reponse.id;
                this.envoyer({ file, extras, local: { type: 'audio', duration: secondes, attachment_url: URL.createObjectURL(blob) } });
                this.reponse = null;
                this.$nextTick(() => this.toutEnBas());
            };
            try { mr.stop(); } catch { /* rien à envoyer */ }
            this.vocFermer();
        },

        async debloquer() {
            if (await tenter(() => api(`/users/${cfg.otherId}/unblock`, 'POST'))) cfg.blocked = false;
        },
    };
}

function convPanel(id, isGroup) {
    const base = `/conversations/${id}`;
    return {
        isGroup, open: false, info: { members: [], pinned: [] }, form: { name: '', description: '' }, cq: '', contacts: [], err: '',
        choixSourdine: false, medias: { ouvert: false, onglet: 'medias', liste: [], charge: false },
        async load() {
            try { this.info = await api(`${base}/info`); this.form = { name: this.info.name || '', description: this.info.description || '' }; } catch (e) { this.err = e.message; }
        },
        async run(fn) {
            this.err = '';
            try { await fn(); await this.load(); window.dispatchEvent(new Event('discussions-changees')); } catch (e) { this.err = e.message; }
        },
        async ouvrirMedias(onglet) {
            const fermer = this.medias.ouvert && this.medias.onglet === onglet && !this.medias.charge && onglet === 'medias';
            this.medias = { ouvert: !fermer, onglet, liste: [], charge: true };
            if (fermer) return;
            const d = await tenter(() => api(`${base}/media?tab=${onglet}`));
            this.medias.liste = d || []; this.medias.charge = false;
        },
        toggleMute() {
            if (this.info.is_muted) return this.run(() => api(`${base}/mute`, 'POST', { duration: 'off' }));
            this.choixSourdine = !this.choixSourdine;
        },
        sourdine(duration) { this.choixSourdine = false; return this.run(() => api(`${base}/mute`, 'POST', { duration })); },
        toggle(quoi) { return this.run(() => api(`${base}/${quoi}`, 'POST')); },
        reglage(corps) { return this.run(async () => { await api(`${base}/settings`, 'POST', corps); window.dispatchEvent(new Event('pins-changed')); }); },
        toggleArchive() { return this.run(async () => { await api(`${base}/archive`, 'POST', { archived: !this.info.is_archived }); if (!this.info.is_archived) window.location = '/messages'; }); },
        effacer(supprimer) {
            if (!confirm(supprimer ? trad('Supprimer cette discussion de votre liste ? Vos correspondants gardent leurs messages.') : trad('Effacer tous les messages pour vous ? Vos correspondants les gardent.'))) return;
            return this.run(async () => { await api(`${base}/clear`, 'POST', { delete: supprimer }); window.location = supprimer ? '/messages' : location.pathname; });
        },
        bloquer() {
            const bloque = this.info.other?.blocked;
            if (!bloque && !confirm(trad('Bloquer ce contact ? Il ne pourra plus vous écrire ni vous appeler.'))) return;
            return this.run(async () => { await api(`/users/${this.info.other.id}/${bloque ? 'unblock' : 'block'}`, 'POST'); window.dispatchEvent(new Event('pins-changed')); });
        },
        save() {
            return this.run(async () => {
                const f = new FormData();
                f.append('name', this.form.name); f.append('description', this.form.description || '');
                const a = this.$refs.avatar.files[0];
                if (a) f.append('avatar', a);
                await api(`${base}/update`, 'POST', f);
                dire(trad('Groupe mis à jour'), 'success');
            });
        },
        resetLink() { return this.run(() => api(`${base}/link/reset`, 'POST')); },
        async loadContacts() {
            try {
                const ex = (this.info.members || []).map((m) => 'exclude[]=' + m.id).join('&');
                this.contacts = await api('/conversations/contacts?q=' + encodeURIComponent(this.cq.trim()) + '&' + ex);
            } catch { this.contacts = []; }
        },
        addMember(u) { return this.run(async () => { await api(`${base}/members`, 'POST', { member_ids: [u.id] }); dire(`${u.name} ${trad('ajouté')}`, 'success'); await this.loadContacts(); }); },
        removeMember(m) { return this.run(() => api(`${base}/members/${m.id}`, 'DELETE')); },
        setRole(m, role) { return this.run(() => api(`${base}/members/${m.id}/role`, 'POST', { role })); },
        leave() { return this.run(async () => { await api(`${base}/leave`, 'POST'); window.location = '/messages'; }); },
    };
}

export function registerMessagerie(Alpine) {
    registerEnvoiEnAttente();
    Alpine.data('discussions', discussions);
    Alpine.data('messenger', messenger);
    Alpine.data('convPanel', convPanel);
}
