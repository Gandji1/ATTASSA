/**
 * ATTASA BOOK — app.js v3.0
 * Alpine.js stores + composants + Echo WebSocket + PWA
 */

// Application restée ouverte pendant une mise à jour : un morceau de code chargé à la demande (nom haché) n'existe plus sur le serveur.
// On recharge la page une seule fois pour récupérer la nouvelle version au lieu de laisser une fonction cassée.
window.addEventListener('vite:preloadError', (e) => {
    e.preventDefault();
    if (sessionStorage.getItem('attasa_reloaded_for_update') === '1') return;
    sessionStorage.setItem('attasa_reloaded_for_update', '1');
    window.location.reload();
});
window.addEventListener('load', () => setTimeout(() => sessionStorage.removeItem('attasa_reloaded_for_update'), 15000));

import './bootstrap.js';
import { registerLive } from './live.js';
import { registerLiveFeed } from './live-feed.js';
import { registerDirect } from './direct.js';
import { registerVideoFeed } from './video-feed.js';
import { registerLivePreview } from './live-preview.js';
import { registerWatchTime } from './watch-time.js';
import { registerClavier } from './clavier.js';
import { registerBoostModal } from './boost-modal.js';
import { registerPwa } from './pwa.js';
import './profile-images.js';
import { aPreparer, preparer, publier, retenirLaPage, libelleEtape } from './televersement.js';
import { registerMessagerie } from './messagerie.js';
import { registerExpressions } from './expressions.js';
import { registerAppel } from './appel.js';
import Alpine from 'alpinejs';
import persist  from '@alpinejs/persist';
import collapse from '@alpinejs/collapse';
import focus    from '@alpinejs/focus';
import intersect from '@alpinejs/intersect';

/* Nombre compact (1,2 k · 3 M) : défini avant le démarrage d'Alpine, qui l'utilise dans les modèles */
window.compactNumber = (n) => {
    n = Number(n) || 0;
    if (n >= 1e6) return (n / 1e6).toFixed(n >= 1e7 ? 0 : 1).replace('.0', '') + ' M';
    if (n >= 1e4) return (n / 1e3).toFixed(n >= 1e5 ? 0 : 1).replace('.0', '') + ' k';
    return n.toLocaleString('fr-FR');
};

import morph    from '@alpinejs/morph';

Alpine.plugin(persist);
Alpine.plugin(collapse);
Alpine.plugin(focus);
Alpine.plugin(intersect);
Alpine.plugin(morph);

/* ─────────────────────────────────────────────────────────────
   STORE : THÈME DUAL
───────────────────────────────────────────────────────────── */
// Couleur de la barre du navigateur par thème — à garder synchrone avec config/themes.php
// et les blocs [data-theme] de resources/css/app.css (vérifié par tests/Feature/ThemesTest.php).
const THEME_COLORS = {
    orange: '#F97316', blue: '#1877F2', green: '#16A34A', purple: '#7C3AED', rose: '#E11D48', teal: '#0D9488',
    dark: '#242526', 'dark-blue': '#242526', 'dark-green': '#242526', 'dark-purple': '#242526', 'dark-rose': '#242526', 'dark-teal': '#242526',
};

Alpine.store('theme', {
    current: Alpine.$persist('orange').as('attasa_theme'),

    init() {
        this.apply(this.current);
        // Sync depuis la BDD si connecté
        const metaUserId = document.querySelector('meta[name="auth-user-id"]');
        if (metaUserId) {
            fetch('/settings/theme-get').then(r => r.json()).then(d => {
                if (d.theme && d.theme !== this.current) {
                    this.apply(d.theme);
                }
            }).catch(() => {});
        }
    },

    apply(theme) {
        if (!THEME_COLORS[theme]) theme = 'orange';
        this.current = theme;
        document.documentElement.setAttribute('data-theme', theme);
        // Barre du téléphone (meta theme-color) : neutre, blanche en clair et noire en sombre
        let meta = document.querySelector('meta[name="theme-color"]');
        if (!meta) { meta = document.createElement('meta'); meta.name='theme-color'; document.head.appendChild(meta); }
        meta.content = theme.startsWith('dark') ? '#000000' : '#FFFFFF';
    },

    isDark() { return this.current.startsWith('dark'); },

    toggle(t) {
        this.apply(t);
        fetch('/settings/theme', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': window.csrfToken },
            body: JSON.stringify({ theme: t }),
        }).catch(() => {});
    },

    /** Bascule clair ⇄ sombre en gardant la couleur choisie. */
    toggleDark() {
        const c = this.current;
        const t = c.startsWith('dark') ? (c === 'dark' ? 'orange' : c.slice(5))
                                       : (c === 'orange' ? 'dark' : 'dark-' + c);
        this.toggle(t);
    },
});

/* Menu complet (mobile / tablette) */
Alpine.store('menu', { open: false });

/* Visiteur sans compte : toute action (réagir, commenter, enregistrer, suivre…) ouvre l'invitation à se connecter */
window.isGuest = !document.querySelector('meta[name="auth-user-id"]');
Alpine.store('login', {
    open: false,
    action: '',
    ask(action = '') { this.action = action; this.open = true; },
    get next() { return encodeURIComponent(location.pathname + location.search); },
});
if (window.isGuest) {
    // Filet de sécurité : une requête d'action refusée (401) pour un visiteur ouvre l'invitation, sans message d'erreur
    const nativeFetch = window.fetch.bind(window);
    window.fetch = async (input, init = {}) => {
        const r = await nativeFetch(input, init);
        if (r.status === 401 && String(init.method || 'GET').toUpperCase() !== 'GET') Alpine.store('login').ask();
        return r;
    };
}

/* ─────────────────────────────────────────────────────────────
   STORE : NOTIFICATIONS
───────────────────────────────────────────────────────────── */
Alpine.store('notifications', {
    items: [],
    count: 0,
    loaded: false,

    async init() {
        if (window.isGuest || this._pret) return;   // visiteur : ni compteur ni temps réel ; une seule écoute
        this._pret = true;
        await this.fetchCount();
        // Écouter les nouvelles notifs en temps réel
        if (window.Echo && window.authUserId) {
            window.Echo.private(`App.Models.User.${window.authUserId}`)
                .notification((notif) => {
                    window.dispatchEvent(new CustomEvent('attasa:notification', { detail: notif }));
                    this.count++;
                    this.items.unshift({
                        id:            notif.id || Date.now(),
                        message:       notif.message || notif.title || trad('Nouvelle notification'),
                        url:           notif.url || '#',
                        sender_avatar: notif.sender_avatar || '/images/default-avatar.svg',
                        created_at:    'À l\'instant',
                        read_at:       null,
                    });
                    if (this.items.length > 20) this.items.pop();
                    // Toast (inutile si l'on est déjà sur la page visée, par exemple le live de l'invitation)
                    if (notif.url !== window.location.pathname) window.toast(notif.message || trad('Nouvelle notification'), 'info', notif.url);
                });
        }
    },

    async fetchCount() {
        try {
            const r = await fetch('/notifications/count');
            const d = await r.json();
            this.count = d.count || 0;
        } catch {}
    },

    /** Ouverture de la cloche : on affiche la liste à jour, puis le compteur retombe à zéro (les lignes gardent leur repère « non lu » pour cet affichage). */
    async opened() {
        this.loaded = false;
        await this.loadItems();
        if (this.count > 0) {
            this.count = 0;
            fetch('/notifications/mark-all-read', { method: 'POST', headers: { 'X-CSRF-TOKEN': window.csrfToken, 'Accept': 'application/json' } }).catch(() => {});
        }
    },

    async loadItems() {
        if (this.loaded) return;
        try {
            const r = await fetch('/notifications?format=json&per_page=20');
            const d = await r.json();
            this.items = (d.data || []).map(n => ({
                id:            n.id,
                message:       n.data?.message || n.data?.title || 'Notification',
                url:           n.data?.url || '#',
                sender_avatar: n.data?.sender_avatar || '/images/default-avatar.svg',
                created_at:    n.human_time || n.created_at || '',
                read_at:       n.read_at,
            }));
            this.count = d.unread_count || 0;
            this.loaded = true;
        } catch {}
    },

    async markAllRead() {
        try {
            await fetch('/notifications/mark-all-read', {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': window.csrfToken },
            });
            this.items.forEach(n => n.read_at = new Date().toISOString());
            this.count = 0;
        } catch {}
    },
});

/* Jeux d'arcade (course, football) : chargés seulement quand on ouvre un jeu */
window.loadArcade = () => import('./games/arcade.js');

/* ─────────────────────────────────────────────────────────────
   STORE : MESSAGES NON LUS + ALERTES EN TEMPS RÉEL (toutes pages)
───────────────────────────────────────────────────────────── */
Alpine.store('messages', {
    count: 0,
    _started: false,

    async init() {
        if (window.isGuest || !window.authUserId || this._started) return;
        this._started = true;
        await this.fetchCount();
        if (window.Echo) {
            window.Echo.private(`user.${window.authUserId}`).listen('.NewMessageAlert', (e) => this.alert(e.alert));
        }
        // Filet de sécurité : sans temps réel (réseau coupé, Reverb injoignable), la pastille reste juste
        const ecoN = window.attasaEconomie?.();
        setInterval(() => { if (!document.hidden) this.fetchCount(); }, window.Echo ? (ecoN ? 300000 : 120000) : (ecoN ? 60000 : 30000));
        document.addEventListener('visibilitychange', () => { if (!document.hidden) this.fetchCount(); });
        // Retour arrière (page restaurée depuis le cache du navigateur) : la pastille ne doit pas rester périmée
        window.addEventListener('pageshow', (e) => { if (e.persisted) { this.fetchCount(); Alpine.store('notifications').fetchCount(); } });
    },

    async fetchCount() {
        try {
            const r = await fetch('/messages/unread-count', { headers: { 'Accept': 'application/json' } });
            if (r.ok) this.count = (await r.json()).count || 0;
        } catch {}
    },

    alert(a) {
        if (!a) return;
        // La liste des discussions se met à jour, et le relevé des non-lus signale à l'expéditeur que c'est « distribué »
        window.dispatchEvent(new CustomEvent('message-alert', { detail: a }));
        clearTimeout(this._releve);
        this._releve = setTimeout(() => this.fetchCount(), 1500);
        const ouverte = location.pathname === `/messages/${a.conversation_id}`;
        if (ouverte && !document.hidden) return;   // la conversation est sous les yeux : le message s'affiche déjà
        this.count = Math.min(99, this.count + 1);
        if (!document.hidden) { window.toast(`${a.title} : ${a.body}`, 'info', a.url); return; }
        // Onglet en arrière-plan : notification du système (même « tag » que le push → jamais en double)
        try {
            if (!('Notification' in window) || Notification.permission !== 'granted') return;
            navigator.serviceWorker?.getRegistration('/').then((reg) => {
                const opts = { body: a.body, icon: a.avatar || '/icons/icon-192.png', badge: '/icons/badge-96.png', tag: 'conv-' + a.conversation_id, renotify: true, data: { url: a.url } };
                if (reg) reg.showNotification(a.title, opts); else new Notification(a.title, opts);
            });
        } catch {}
    },
});

/* ─────────────────────────────────────────────────────────────
   STORE : NOTIFICATIONS PUSH (invitation à activer + abonnement de l'appareil)
───────────────────────────────────────────────────────────── */
Alpine.store('push', {
    vapid: null,
    show: false,
    busy: false,
    KEY: 'push-prompt-until',

    supported() {
        return window.isSecureContext && 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;
    },

    b64(v) {
        const p = '='.repeat((4 - v.length % 4) % 4), r = atob((v + p).replace(/-/g, '+').replace(/_/g, '/'));
        return Uint8Array.from(r, c => c.charCodeAt(0));
    },

    async init(vapid) {
        if (window.isGuest || !window.authUserId || !vapid || !this.supported()) return;
        this.vapid = vapid;
        if (Notification.permission === 'granted') { await this.subscribe(true); return; }   // appareil déjà autorisé : on s'assure qu'il est bien abonné
        if (Notification.permission === 'denied') return;
        if (Number(localStorage.getItem(this.KEY) || 0) > Date.now()) return;
        // On laisse la personne regarder la page avant de la solliciter
        setTimeout(() => { this.show = true; }, 6000);
    },

    later() { localStorage.setItem(this.KEY, String(Date.now() + 7 * 864e5)); this.show = false; },

    async enable() {
        this.busy = true;
        try {
            if (await Notification.requestPermission() !== 'granted') { this.later(); window.toast(trad('Notifications non autorisées : vous pourrez les activer dans Paramètres → Notifications.'), 'warning'); return; }
            await this.subscribe(false);
            this.show = false;
            window.toast(trad('Notifications activées sur cet appareil'), 'success');
        } catch (e) {
            window.toast(trad("Impossible d'activer les notifications : ") + (e.message || e), 'error');
        } finally { this.busy = false; }
    },

    /** Abonne l'appareil (ou renvoie son abonnement au serveur : il peut avoir changé de compte ou expiré). */
    async subscribe(silent) {
        try {
            const reg = await navigator.serviceWorker.register('/sw.js', { scope: '/' });
            await navigator.serviceWorker.ready;
            let sub = await reg.pushManager.getSubscription();
            sub = sub || await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: this.b64(this.vapid) });
            await window.act('/push/subscribe', 'POST', sub.toJSON());
        } catch (e) { if (!silent) throw e; }
    },
});

/* Lecteur audio des publications */
Alpine.data('audioPlayer', () => ({
    playing: false, started: false, current: 0, duration: 0,
    get pct() { return this.duration ? (this.current / this.duration) * 100 : 0; },
    init() {
        const a = this.$refs.a;
        a.addEventListener('loadedmetadata', () => { this.duration = isFinite(a.duration) ? a.duration : 0; });
        a.addEventListener('durationchange', () => { this.duration = isFinite(a.duration) ? a.duration : 0; });
        a.addEventListener('timeupdate', () => { this.current = a.currentTime; });
        a.addEventListener('play', () => {
            this.playing = true; this.started = true;
            // un seul son à la fois dans le fil
            // (jamais le son d'un appel ou d'un live en cours : flux en direct)
            document.querySelectorAll('audio,video').forEach(m => { if (m !== a && !m.paused && !m.srcObject) m.pause(); });
        });
        a.addEventListener('pause', () => { this.playing = false; });
        a.addEventListener('ended', () => { this.playing = false; this.started = false; this.current = 0; });
    },
    toggle() { const a = this.$refs.a; a.paused ? a.play().catch(() => window.toast(trad('Lecture impossible sur cet appareil.'), 'error')) : a.pause(); },
    seek(v) { const a = this.$refs.a; if (this.duration) a.currentTime = (v / 100) * this.duration; },
    fmt(t) { t = Math.max(0, Math.floor(t || 0)); return Math.floor(t / 60) + ':' + String(t % 60).padStart(2, '0'); },
}));

/* ─────────────────────────────────────────────────────────────
   BARRE DE DÉCOUPE D'UNE VIDÉO (façon TikTok) — partagée par le composeur de publication et « Créer un reel »
   État : partie gardée [start ; end], position de lecture, images de la bande. Le serveur applique la coupe (ffmpeg).
───────────────────────────────────────────────────────────── */
const trimMixin = () => ({
    trim: { dur: 0, start: 0, end: 0, cur: 0, frames: [], playing: false, drag: null },
    trimReset() { this._trimTok = (this._trimTok || 0) + 1; this._trimEl = null; this.trim = { dur: 0, start: 0, end: 0, cur: 0, frames: [], playing: false, drag: null }; },
    trimFmt(t) { t = Math.max(0, t || 0); const m = Math.floor(t / 60), s = Math.floor(t % 60); return m + ':' + String(s).padStart(2, '0'); },
    get trimmed() { return this.trim.dur > 0 && (this.trim.start > 0.15 || this.trim.end < this.trim.dur - 0.15); },
    pct(t) { return this.trim.dur ? Math.min(100, Math.max(0, t / this.trim.dur * 100)) : 0; },

    /** La vidéo est chargée : on lit sa durée réelle, on prépare la bande d'images. */
    async trimInit(video) {
        this._trimEl = video;
        let d = video.duration;
        if (!isFinite(d) || d <= 0) {
            // Enregistrements du navigateur (webm) : durée inconnue tant qu'on n'a pas lu jusqu'au bout
            await new Promise((res) => { const f = () => { video.removeEventListener('timeupdate', f); res(); }; video.addEventListener('timeupdate', f); video.currentTime = 1e7; setTimeout(res, 2500); });
            d = video.duration; try { video.currentTime = 0; } catch {}
        }
        if (!isFinite(d) || d <= 0) d = (this.rec && this.rec.secs) || 0;
        if (!d) return;
        this.trim = { dur: d, start: 0, end: this.trimMax ? Math.min(d, this.trimMax) : d, cur: 0, frames: [], playing: false, drag: null };
        this.trimFrames(video.currentSrc || video.src, d);
    },

    /** Dix images réparties sur toute la durée : la bande sur laquelle on place les poignées. */
    async trimFrames(src, d) {
        const tok = this._trimTok = (this._trimTok || 0) + 1;
        const v = document.createElement('video');
        v.muted = true; v.playsInline = true; v.preload = 'auto'; v.src = src;
        await new Promise((r) => { v.onloadeddata = r; v.onerror = r; setTimeout(r, 4000); });
        const w = 72, h = Math.round(w * ((v.videoHeight || 9) / (v.videoWidth || 16))) || 40;
        const c = document.createElement('canvas'); c.width = w; c.height = h; const x = c.getContext('2d');
        const frames = [];
        for (let i = 0; i < 10; i++) {
            if (tok !== this._trimTok) return;
            await new Promise((r) => { v.onseeked = r; setTimeout(r, 1500); try { v.currentTime = Math.min(Math.max(d - 0.05, 0), (i + 0.5) * d / 10); } catch { r(); } });
            try { x.drawImage(v, 0, 0, w, h); frames.push(c.toDataURL('image/jpeg', 0.5)); } catch { frames.push(''); }
            this.trim.frames = frames.slice();
        }
        v.removeAttribute('src'); v.load();
    },

    /** Lecture : on reste dans la partie gardée (début → fin), puis on revient au début. */
    trimTick(el) {
        this.trim.cur = el.currentTime;
        if (this.trim.drag || !this.trim.dur) return;
        if (el.currentTime >= this.trim.end - 0.03) { el.pause(); el.currentTime = this.trim.start; this.trim.cur = this.trim.start; }
        else if (el.currentTime < this.trim.start - 0.2) { el.currentTime = this.trim.start; }
    },
    trimToggle() {
        const el = this._trimEl; if (!el) return;
        if (!el.paused) { el.pause(); return; }
        if (el.currentTime < this.trim.start || el.currentTime >= this.trim.end - 0.05) el.currentTime = this.trim.start;
        el.play().catch(() => {});
    },
    /** Un doigt (ou la souris) sur la bande : poignée de début, poignée de fin, ou simple déplacement de la lecture. */
    trimDown(e, which) {
        e.preventDefault(); e.stopPropagation();
        const bar = e.currentTarget.closest('[data-trimbar]'); if (!bar || !this.trim.dur) return;
        this.trimGrab?.();
        this._trimBar = bar; this.trim.drag = which; this._trimEl?.pause();
        this.trimMove(e);
        this._tm = (ev) => this.trimMove(ev);
        this._tu = () => this.trimUp();
        window.addEventListener('pointermove', this._tm); window.addEventListener('pointerup', this._tu); window.addEventListener('pointercancel', this._tu);
    },
    trimMove(ev) {
        const r = this._trimBar.getBoundingClientRect(); if (!r.width) return;
        const t = Math.min(1, Math.max(0, (ev.clientX - r.left) / r.width)) * this.trim.dur;
        const gap = Math.min(1, this.trim.dur / 2);
        let at = t;
        const cap = this.trimMax || 0;   // durée gardée au plus (collage : 5 s)
        if (this.trim.drag === 'start') { this.trim.start = Math.min(t, this.trim.end - gap); if (cap && this.trim.end - this.trim.start > cap) this.trim.start = this.trim.end - cap; at = this.trim.start; }
        else if (this.trim.drag === 'end') { this.trim.end = Math.max(t, this.trim.start + gap); if (cap && this.trim.end - this.trim.start > cap) this.trim.end = this.trim.start + cap; at = this.trim.end - 0.05; }
        else { at = Math.min(this.trim.end - 0.05, Math.max(this.trim.start, t)); }
        this.trim.cur = at;
        try { if (this._trimEl) this._trimEl.currentTime = Math.max(0, at); } catch {}
        this.trimChanged?.();
    },
    trimUp() {
        window.removeEventListener('pointermove', this._tm); window.removeEventListener('pointerup', this._tu); window.removeEventListener('pointercancel', this._tu);
        const was = this.trim.drag; this.trim.drag = null;
        if (was === 'start' && this._trimEl) { this._trimEl.currentTime = this.trim.start; this.trim.cur = this.trim.start; }
    },
    trimAll() { this.trim.start = 0; this.trim.end = this.trimMax ? Math.min(this.trim.dur, this.trimMax) : this.trim.dur; if (this._trimEl) this._trimEl.currentTime = 0; this.trimChanged?.(); },
});
/** Ajoute la barre de découpe aux données d'un composant Alpine (les accesseurs « get » sont copiés tels quels). */
const withTrim = (obj) => Object.defineProperties(obj, Object.getOwnPropertyDescriptors(trimMixin()));

/* ─────────────────────────────────────────────────────────────
   COMPOSANT : CREATE POST MODAL
───────────────────────────────────────────────────────────── */
/**
 * Studio « Créer un reel » (façon TikTok) : reel ordinaire, duo, collage (stitch) ou « utiliser ce son ».
 * Étapes : [segment (collage : choisir 1 à 5 s de l'original)] → capture (filmer ou importer) → montage (découpe, filtre, vitesse, volumes) → publication.
 * Le serveur assemble les duos, collages, sons et effets (ffmpeg, en tâche de fond) ; un reel simple est publié tout de suite.
 */
const REEL_FILTERS = {
    none: '', noir: 'grayscale(1) contrast(1.1)', sepia: 'sepia(1)', chaud: 'sepia(.25) saturate(1.3) hue-rotate(-10deg)',
    froid: 'saturate(1.1) hue-rotate(15deg) brightness(1.02)', vif: 'saturate(1.6) contrast(1.08)', fade: 'saturate(.7) contrast(.88) brightness(1.05)',
    cinema: 'contrast(1.12) saturate(1.15) hue-rotate(-6deg) brightness(.97)', vintage: 'sepia(.45) contrast(.95) saturate(1.25) brightness(1.03)',
    vhs: 'saturate(1.3) contrast(1.08) blur(.4px) brightness(1.02)', glow: 'brightness(1.08) contrast(.95) saturate(1.1) blur(.3px)',
    drama: 'contrast(1.3) saturate(.85) brightness(.95)', vignette: 'contrast(1.05) brightness(.97)', lissage: 'blur(.5px) saturate(1.05) brightness(1.04)',
    neon: 'saturate(1.9) contrast(1.15) hue-rotate(8deg)',
    glitch: 'contrast(1.15) saturate(1.5) hue-rotate(-10deg)', chroma: 'saturate(1.3) contrast(1.05)', negatif: 'invert(1)',
    contour: 'grayscale(1) contrast(3) brightness(.9)', dore: 'sepia(.5) saturate(1.5) brightness(1.05) hue-rotate(-12deg)',
    nuit: 'sepia(.3) hue-rotate(160deg) brightness(.85) saturate(1.2)', rose: 'sepia(.3) saturate(1.5) hue-rotate(300deg)',
    pastel: 'saturate(.7) brightness(1.1) contrast(.88)', contraste: 'grayscale(1) contrast(1.5)',
};
/** Aperçu animé des mouvements d'image (le montage final applique le même mouvement). */
const REEL_MOTION_CSS = { none: '', zoom_in: 'reel-zoom-in 4s ease-in-out infinite alternate', zoom_out: 'reel-zoom-out 4s ease-in-out infinite alternate', pulse: 'reel-pulse 1.1s ease-in-out infinite', shake: 'reel-shake .5s linear infinite', swing: 'reel-swing 2.8s ease-in-out infinite' };
/** Qualité de la caméra et du montage : hauteur de l'image, débit d'enregistrement (bits/s) et résolution demandée à la caméra. */
const REEL_QUALITIES = {
    hd:  { label: 'HD 720p',       h: 720,  w: 1280, bps: 2000000 },
    fhd: { label: trad('Full HD 1080p'), h: 1080, w: 1920, bps: 4000000 },
};
/** Polices du texte (auto-hébergées, voir app.css) : [clé, nom affiché, famille CSS, graisse]. */
const REEL_FONTS = [
    ['sys', 'Standard', 'system-ui, -apple-system, "Segoe UI", Roboto, sans-serif', 800], ['poppins', 'Moderne', 'Poppins, sans-serif', 700],
    ['bebas', 'Affiche', '"Bebas Neue", Impact, sans-serif', 400], ['oswald', trad('Titre'), 'Oswald, sans-serif', 600], ['playfair', 'Élégant', '"Playfair Display", Georgia, serif', 700],
    ['pacifico', 'Script', 'Pacifico, cursive', 400], ['lobster', 'Rétro', 'Lobster, cursive', 400], ['marker', 'Marqueur', '"Permanent Marker", cursive', 400],
    ['typewriter', 'Machine', '"Special Elite", "Courier New", monospace', 400],
];
/** Animations du texte et des autocollants : entrée, mouvement continu, sortie (rendues par ffmpeg sur la vidéo finale). */
const REEL_ANIM_IN = [['none', 'Aucune'], ['fade', trad('Fondu')], ['slide_up', 'Monte'], ['slide_down', 'Descend'], ['slide_left', trad('Vient de droite')], ['slide_right', trad('Vient de gauche')], ['pop', 'Rebond'], ['zoom', trad('Zoom')], ['write', 'Écriture']];
const REEL_ANIM_LOOP = [['none', trad('Aucun')], ['float', 'Flotte'], ['pulse', 'Pulse'], ['bounce', 'Saute'], ['shake', 'Tremble'], ['wiggle', 'Balance']];
/** Couleurs, styles et autocollants proposés dans le studio de reels (texte et autocollants posés sur la vidéo). */
const REEL_TEXT_COLORS = ['#ffffff', '#111111', '#ffd60a', '#ff453a', '#ff2d92', '#bf5af2', '#0a84ff', '#30d158', '#ff9f0a'];
const REEL_STICKERS = ['😂','🤣','😍','🥰','😎','🤩','😭','😱','🥳','🤔','😴','😡','🙏','👏','👍','🔥','❤️','💔','✨','💯','🎉','🎶','🎵','💃','🕺','🙌','💪','👀','🤝','😅','😉','🥺','🤪','😇','🤗','🙈','💥','⭐','🌟','🌈','☀️','🌙','🌹','🍕','🍔','🍺','☕','⚽','🏀','🚗','✈️','📍','💰','🎁','👑','💎','📸','🎬','🇧🇯','🇨🇮','🇸🇳','🇹🇬','🇨🇲','🇧🇫','🇲🇱','🇨🇩','🇬🇦','🇳🇪','🇬🇳','🇲🇦'];
const REEL_FRAME = 1080;     // hauteur (px) des images de texte envoyées au montage (le serveur les réduit si l'export est en 720p)
const REEL_MAX_OVERLAYS = 10;
/** Vidéos et photos enchaînées : mêmes limites que le serveur (ReelComposer). */
const REEL_MAX_CLIPS = 20;
const REEL_PHOTO_SECS = 3, REEL_PHOTO_MAX = 15;

/**
 * Lit une vidéo ou une photo choisie par le membre et en fait un morceau de la suite ; null si cet appareil ne sait pas la lire.
 * Les photos sont réduites avant l'envoi (l'Internet mobile est cher) et redressées d'après l'orientation du téléphone.
 */
async function reelClip(file, secs = 0) {
    const url = URL.createObjectURL(file);
    const vignette = (el, w, h) => { try { const c = document.createElement('canvas'); c.width = 96; c.height = Math.max(2, Math.round(96 * h / w)); c.getContext('2d').drawImage(el, 0, 0, c.width, c.height); return c.toDataURL('image/jpeg', 0.6); } catch { return ''; } };
    if (/^image\//.test(file.type) || /\.(jpe?g|png|webp)$/i.test(file.name)) {
        const im = await new Promise((res) => { const i = new Image(); i.onload = () => res(i); i.onerror = () => res(null); i.src = url; });
        if (!im || !im.naturalWidth) { URL.revokeObjectURL(url); return null; }
        const k = Math.min(1, 1920 / Math.max(im.naturalWidth, im.naturalHeight));
        let out = file, src = url;
        if (k < 1 || file.size > 600 * 1024 || !/^image\/(jpeg|png|webp)$/.test(file.type)) {
            const c = document.createElement('canvas'); c.width = Math.round(im.naturalWidth * k); c.height = Math.round(im.naturalHeight * k);
            const g = c.getContext('2d'); g.fillStyle = '#000'; g.fillRect(0, 0, c.width, c.height); g.drawImage(im, 0, 0, c.width, c.height);
            const blob = await new Promise((res) => c.toBlob(res, 'image/jpeg', 0.85));
            if (blob) { out = new File([blob], file.name.replace(/\.[^.]+$/, '') + '.jpg', { type: 'image/jpeg' }); URL.revokeObjectURL(url); src = URL.createObjectURL(out); }
        }
        return { type: 'image', file: out, url: src, thumb: vignette(im, im.naturalWidth, im.naturalHeight), w: im.naturalWidth, h: im.naturalHeight, dur: REEL_PHOTO_MAX, start: 0, end: REEL_PHOTO_SECS };
    }
    const v = document.createElement('video'); v.preload = 'auto'; v.muted = true; v.playsInline = true; v.src = url;
    const attendre = (ev, ms) => new Promise((res) => { const f = () => { v.removeEventListener(ev, f); res(); }; v.addEventListener(ev, f); setTimeout(res, ms); });
    await new Promise((res) => { v.onloadedmetadata = res; v.onerror = res; setTimeout(res, 8000); });
    let d = v.duration;
    if (v.videoWidth && !(isFinite(d) && d > 0)) {
        // Enregistrements du navigateur (webm) : durée inconnue tant qu'on n'a pas lu jusqu'au bout
        v.currentTime = 1e7; await attendre('timeupdate', 2500); d = v.duration;
    }
    if (!(isFinite(d) && d > 0)) d = secs;
    if (!v.videoWidth || !d) { URL.revokeObjectURL(url); return null; }
    v.currentTime = Math.min(0.2, d / 2); await attendre('seeked', 1500);
    const clip = { type: 'video', file, url, thumb: vignette(v, v.videoWidth, v.videoHeight), w: v.videoWidth, h: v.videoHeight, dur: d, start: 0, end: d };
    v.removeAttribute('src'); v.load();
    return clip;
}

// Envois préparés par le studio : fichier → { envoi, qualite }
const envoisStudio = new Map();

Alpine.data('reelStudio', (cfg) => withTrim({
    barre: null,
    libelleEtape,
    morceauxVideo() { return (this.isSeq ? this.clips.map(c => c.file) : [this.file]).map(f => f && Alpine.raw(f)); },
    synchroEnvois() {
        if (this.envoi) return;
        const voulus = this.morceauxVideo().filter(f => f && aPreparer(f));
        for (const [f, e] of envoisStudio) if (!voulus.includes(f) || e.qualite !== this.quality) { e.envoi.annuler(); envoisStudio.delete(f); }
        if (navigator.onLine) voulus.forEach(f => this.envoiDe(f));
        this.majBarre();
    },
    envoiDe(f) {
        let e = envoisStudio.get(f);
        if (e && e.envoi.etat().etape !== 'echec') return e.envoi;
        e = { envoi: preparer(f, { genre: 'reel', qualite: this.quality }), qualite: this.quality };
        envoisStudio.set(f, e);
        e.envoi.suivre(() => this.majBarre());
        return e.envoi;
    },
    majBarre() {
        const liste = this.morceauxVideo().filter(f => f && envoisStudio.has(f)).map(f => [f, envoisStudio.get(f).envoi.etat()]);
        if (!liste.length) { if (!this.envoi) this.barre = null; return; }
        const total = liste.reduce((s, [f]) => s + f.size, 0) || 1;
        const pct = Math.round(liste.reduce((s, [f, e]) => s + e.pct * f.size, 0) / total);
        const etapes = liste.map(([, e]) => e.etape);
        const etape = ['preparation', 'envoi', 'echec'].find(e => etapes.includes(e)) || 'pret';
        if (this.envoi) {
            this.barre = { etape: etape === 'pret' ? 'publication' : etape, pct: Math.max(this.barre?.pct || 0, Math.round(pct * 0.95)) };
            this.sendPct = this.barre.pct;
        } else this.barre = etape === 'echec' ? null : { etape, pct };
    },
    cfg, baseMode: null, step: cfg.mode === 'stitch' ? 'segment' : 'capture',
    trimMax: cfg.mode === 'stitch' ? 5 : 0,
    seg: { start: 0, end: 0 },
    // capture
    cam: { state: 'idle', error: '', res: '', aspect: 0, facing: 'user', secs: 0, count: 0, mic: cfg.mode !== 'sound', max: cfg.maxSecs || 60, torch: false, hasTorch: false, zoom: 1, zoomMin: 1, zoomMax: 1, zoomStep: 0.1, grid: false, delay: Number(localStorage.getItem('reelDelay') ?? 3) || 0 },
    layout: cfg.layout || 'side',
    // format de l'image : portrait (9:16) ou paysage (16:9), au choix du membre (retenu pour les prochaines fois)
    orient: (() => { try { return localStorage.getItem('reelOrient') === 'landscape' ? 'landscape' : 'portrait'; } catch { return 'portrait'; } })(),
    // vidéo du membre
    file: null, apercu: null, duration: 0, thumbBlob: null,
    // ── Plusieurs vidéos et photos enchaînées : liste vide tant qu'il n'y a qu'une seule vidéo ──
    clips: [], pick: 0, sq: { i: 0, t: 0, run: false }, adding: false, _cid: 0,
    get isSeq() { return this.clips.length > 0; },
    get curClip() { return this.clips[this.sq.i] || null; },
    get picked() { return this.clips[this.pick] || null; },
    clipLen(c) { return Math.max(0, c.end - c.start); },
    get seqSecs() { return this.clips.reduce((s, c) => s + this.clipLen(c), 0); },
    clipOffset(i) { return this.clips.slice(0, i).reduce((s, c) => s + this.clipLen(c), 0); },
    /** Secondes de musique qui restent après la dernière image (pour inviter à ajouter d'autres vidéos ou photos). */
    get musicLeft() { return this.isSound && this.cfg.soundDuration ? Math.max(0, Math.floor(this.cfg.soundDuration - this.soundStart - this.ownSecs)) : 0; },
    get maxTotal() { return this.isDuet ? this.cfg.maxSecs : 180 - (this.isStitch ? Math.ceil(this.seg.end - this.seg.start) : 0); },

    async pickFiles(e) {
        const files = Array.from(e.target.files || []); e.target.value = '';
        if (!files.length) return;
        this.err = '';
        const video = (f) => /^video\//.test(f.type) || /\.(mp4|mov|webm)$/i.test(f.name);
        const photo = (f) => /^image\/(jpeg|png|webp|heic|heif)$/.test(f.type) || /\.(jpe?g|png|webp)$/i.test(f.name);
        if (files.some(f => !video(f) && !photo(f))) { this.err = trad('Choisissez des vidéos (MP4, MOV, WebM) ou des photos.'); return; }
        if (files.some(f => f.size > (window.__mediaLimits?.video || 1000) * 1048576)) { this.err = trad('Une vidéo est trop lourde.'); return; }
        // Une seule vidéo, sans rien d'autre : la découpe habituelle
        if (!this.isSeq && !this.file && files.length === 1 && video(files[0])) { this.setClip(files[0], 0); return; }
        await this.addClips(files.map(file => ({ file })));
    },
    /** La vidéo seule déjà choisie (avec sa découpe) devient le premier morceau de la suite. */
    toSequence() {
        if (this.isSeq || !this.file) return;
        const d = this.trim.dur || this.duration || 1, p = this.$refs.prev;
        this.clips = [{ id: ++this._cid, type: 'video', file: this.file, url: this.apercu, thumb: this.trim.frames[0] || '', frames: this.trim.frames.length === 10 ? this.trim.frames : null, w: p?.videoWidth || 0, h: p?.videoHeight || 0, dur: d,
            start: this.trim.dur ? this.trim.start : 0, end: this.trim.dur ? this.trim.end : d }];
        this.matchOrient(this.clips[0]);
        this.file = null; this.apercu = null; this.thumbBlob = null; this.trimReset();
    },
    /** Format de la suite : celui du premier morceau (un duo ou un collage garde le format choisi). */
    matchOrient(c) { if (!this.fixedCanvas && c.w && c.h) this.orient = c.w > c.h ? 'landscape' : 'portrait'; },
    async addClips(list) {
        this.adding = true; this.err = '';
        this.stopPreview(); this.toSequence();
        const avant = this.clips.length;
        for (const { file, secs } of list) {
            if (this.clips.length >= REEL_MAX_CLIPS) { this.err = trad('Vingt vidéos ou photos au maximum.'); break; }
            const c = await reelClip(file, secs);
            if (!c) { this.err = trad('Un des fichiers ne peut pas être lu sur cet appareil : ') + file.name; continue; }
            c.id = ++this._cid; this.clips.push(c);
            if (this.clips.length === 1) this.matchOrient(this.clips[0]);
        }
        this.adding = false;
        if (!this.isSeq) return;
        this.addReplyBubble(); this.step = 'edit'; this.cam.state = 'idle';
        this.$nextTick(() => this.seqShow(Math.min(avant, this.clips.length - 1)));
    },
    clipMove(i, sens) {
        const j = i + sens; if (j < 0 || j >= this.clips.length) return;
        this.seqPause();
        const l = this.clips.slice(); [l[i], l[j]] = [l[j], l[i]]; this.clips = l;
        this.$nextTick(() => this.seqShow(j));
    },
    clipRemove(i) {
        this.seqPause(); this.clips.splice(i, 1);
        if (!this.clips.length) { this.redo(); return; }
        this.$nextTick(() => this.seqShow(Math.min(i, this.clips.length - 1)));
    },
    /** Durée d'une photo à l'écran. */
    photoSecs(valeur) {
        const c = this.picked; if (!c || c.type !== 'image') return;
        this.seqPause();
        c.end = Math.max(1, Math.min(c.dur, Number(valeur) || 0));
        this.seqShow(this.pick);
    },
    /** La barre de découpe (la même que pour une vidéo seule) porte sur la vidéo choisie dans la suite. */
    clipBar(c) {
        if (c.type !== 'video') { this.trimReset(); this.trim.playing = this.sq.run; return; }
        if (this.trim.id === c.id) return;
        this.trimReset();
        this._trimEl = this.$refs.seqVid;
        this.trim = { id: c.id, dur: c.dur, start: c.start, end: c.end, cur: c.start, frames: c.frames || [], playing: this.sq.run, drag: null };
        if (!c.frames) this.trimFrames(c.url, c.dur).then(() => { if (this.trim.id === c.id && this.trim.frames.length === 10) c.frames = this.trim.frames; });
    },
    trimGrab() { if (this.isSeq) this.seqPause(); },
    trimChanged() {
        const c = this.isSeq ? this.picked : null; if (!c || c.id !== this.trim.id) return;
        c.start = this.trim.start; c.end = this.trim.end;
        this.sq.t = this.clipOffset(this.pick) + Math.max(0, Math.min(this.trim.cur, c.end) - c.start);
        this.nowPct = this.seqSecs ? this.sq.t / this.seqSecs * 100 : 0;
    },

    // ── Lecture de la suite dans le studio : la musique joue d'un bout à l'autre pendant que les morceaux s'enchaînent ──
    seqShow(i, local = 0) {
        if (!this.isSeq) return;
        i = Math.max(0, Math.min(i, this.clips.length - 1));
        this.sq.i = i; this.pick = i; this.sq.t = this.clipOffset(i) + local; this.nowPct = this.seqSecs ? this.sq.t / this.seqSecs * 100 : 0;
        const c = this.clips[i], v = this.$refs.seqVid;
        this.clipBar(c); if (c.type === 'video') this.trim.cur = c.start + local;
        if (!v) return;
        if (c.type !== 'video') { v.pause(); return; }
        const at = c.start + local;
        if (v.dataset.morceau !== String(c.id)) { v.dataset.morceau = c.id; v.src = c.url; v.load(); v.onloadedmetadata = () => { try { v.currentTime = at || 0.01; } catch {} }; }
        else { try { v.currentTime = at || 0.01; } catch {} }
    },
    seqResume() {
        const c = this.curClip, v = this.$refs.seqVid; if (!c || !v || c.type !== 'video') return;
        v.playbackRate = this.speed; v.volume = Math.min(1, this.volOwn / 100); v.muted = false;
        // Un navigateur qui refuse le son sans geste du membre lit quand même l'image (aperçu seulement)
        v.play().catch(() => { v.muted = true; v.play().catch(() => {}); });
    },
    seqPlay() {
        if (!this.isSeq) return;
        if (this.sq.t >= this.seqSecs - 0.1) this.seqShow(0);
        this.sq.run = true; this.trim.playing = true;
        const a = this.$refs.snd; if (this.isSound && a) { a.currentTime = this.soundStart + this.sq.t / this.speed; a.play().catch(() => {}); }
        const o = this.$refs.prevOrig; if (this.isDuet && o) { o.currentTime = this.sq.t; o.playbackRate = this.speed; o.play().catch(() => {}); }
        this.seqResume(); this.applyVolumes();
        this._seqLast = performance.now(); clearInterval(this._seqT); this._seqT = setInterval(() => this.seqTick(), 80);
    },
    seqTick() {
        const now = performance.now(), dt = (now - this._seqLast) / 1000; this._seqLast = now;
        const c = this.curClip; if (!c) { this.seqPause(); return; }
        const debut = this.clipOffset(this.sq.i), len = this.clipLen(c), v = this.$refs.seqVid;
        let local = this.sq.t - debut;
        if (c.type === 'video') { if (v && v.readyState >= 2 && !v.seeking) local = v.ended ? len : v.currentTime - c.start; }
        else local += dt * this.speed;
        if (local >= len - 0.04) {
            if (this.sq.i + 1 >= this.clips.length) { this.seqPause(); this.seqShow(0); return; }
            this.seqShow(this.sq.i + 1); this.seqResume(); return;
        }
        if (this.trim.id === c.id) this.trim.cur = c.start + Math.max(0, local);
        this.sq.t = debut + Math.max(0, local); this.nowPct = this.sq.t / this.seqSecs * 100;
    },
    seqPause() {
        clearInterval(this._seqT); this.sq.run = false; this.trim.playing = false;
        this.$refs.seqVid?.pause(); this.$refs.prevOrig?.pause(); this.$refs.snd?.pause();
    },
    toggleStage() { if (this.isSeq) { this.sq.run ? this.seqPause() : this.seqPlay(); } else this.trimToggle(); },
    /** Retour à la caméra pour ajouter une prise à la suite. */
    async recordMore() {
        this.stopPreview(); this.toSequence(); this.seqPause(); this.err = '';
        this.step = 'capture'; await this.openCamera();
    },
    /** Retour au montage sans rien ajouter. */
    toEdit() { this.closeCamera(); this.step = 'edit'; this.$nextTick(() => this.seqShow(this.pick)); },
    seqStyle() { return { ...this.box('own'), objectFit: this.isDuet && this.layout === 'stack' ? 'cover' : 'contain', background: 'transparent', ...this.previewStyle, ...this.motionStyle }; },
    seqBackStyle() { return { ...this.box('own'), objectFit: 'cover', filter: 'blur(14px) brightness(.8)' }; },

    // montage
    filter: 'none', speed: 1, mirror: false, volOwn: 100, volOther: 100, soundStart: 0, filters: REEL_FILTERS,
    quality: (() => { try { const q = localStorage.getItem('reelQuality'); return REEL_QUALITIES[q] ? q : 'fhd'; } catch { return 'fhd'; } })(), qualities: REEL_QUALITIES, videoQuality: 'standard', fadeIo: false, kenburns: false, motion: 'none', voice: 'none', transition: 'none',
    fonts: REEL_FONTS, animsIn: REEL_ANIM_IN, animsLoop: REEL_ANIM_LOOP,
    // texte et autocollants posés sur la vidéo
    overlays: [], sel: null, stickersOpen: false, stageW: 320, vidAspect: 9 / 16, nowPct: 0, stickers: REEL_STICKERS, textColors: REEL_TEXT_COLORS, _ovId: 0,
    // publication
    envoi: false, sendPct: 0, err: '',

    get isDuet() { return this.cfg.mode === 'duet'; },
    get isStitch() { return this.cfg.mode === 'stitch'; },
    get isSound() { return this.cfg.mode === 'sound'; },
    // ── Musique de fond (sélecteur du studio, comme sur TikTok) ──
    music: cfg.soundId ? { id: cfg.soundId, title: cfg.soundTitle || trad('Son choisi'), artist: cfg.soundArtist || '' } : null,
    picker: { open: false, tab: 'trend', q: '', items: [], loading: false, playing: 0, err: '' },
    async openPicker() { this.picker.open = true; await this.loadSounds(); },
    closePicker() { this.stopPreviewSound(); this.picker.open = false; },
    async loadSounds() {
        this.picker.loading = true; this.picker.err = '';
        try {
            const r = await fetch('/sounds/pick?tab=' + encodeURIComponent(this.picker.tab) + '&q=' + encodeURIComponent(this.picker.q), { headers: { 'Accept': 'application/json' } });
            if (!r.ok) throw new Error();
            this.picker.items = (await r.json()).sounds || [];
        } catch { this.picker.items = []; this.picker.err = trad('Impossible de charger les sons pour le moment.'); }
        this.picker.loading = false;
    },
    setPickerTab(t) { this.picker.tab = t; this.loadSounds(); },
    togglePreviewSound(s) {
        const a = this.$refs.pickAudio; if (!a) return;
        if (this.picker.playing === s.id) { this.stopPreviewSound(); return; }
        a.src = s.url; a.currentTime = 0; a.play().catch(() => {}); this.picker.playing = s.id;
        a.onended = () => { this.picker.playing = 0; };
    },
    stopPreviewSound() { const a = this.$refs.pickAudio; if (a) { a.pause(); a.removeAttribute('src'); } this.picker.playing = 0; },
    /** Choisit une musique : le reel devient un reel « avec ce son » (le son est joué pendant le tournage et mixé avec la voix). */
    chooseMusic(s) {
        this.stopPreviewSound();
        this.baseMode ??= this.cfg.mode;
        this.cfg.mode = 'sound'; this.cfg.soundId = s.id; this.cfg.soundUrl = s.url; this.cfg.soundDuration = s.duration || 0;
        this.music = { id: s.id, title: s.title, artist: s.artist || '' }; this.soundStart = 0; this.volOther = 70;
        // La musique passe par le haut-parleur pendant le tournage : micro coupé par défaut (le bouton « Ma voix » le rétablit)
        if (this.baseMode === 'normal' && this.cam.mic) { this.cam.mic = false; if (this._stream && this.cam.state === 'ready') this.startStream(); }
        this.picker.open = false;
        this.$nextTick(() => { const a = this.$refs.snd; if (a) a.load(); this.applyVolumes(); });
    },
    removeMusic() {
        if (this.baseMode !== 'normal') return;
        this.$refs.snd?.pause();
        this.cfg.mode = 'normal'; this.cfg.soundId = null; this.cfg.soundUrl = null; this.cfg.soundDuration = 0; this.music = null; this.soundStart = 0; this.volOther = 100;
        if (!this.cam.mic) { this.cam.mic = true; if (this._stream && this.cam.state === 'ready') this.startStream(); }
    },
    get isLand() { return this.orient === 'landscape'; },
    /** Duo et collage : la toile suit le format choisi ; sinon l'image garde les proportions de la caméra (ou de la vidéo importée). */
    get fixedCanvas() { return this.isDuet || this.isStitch; },
    /** La caméra filme-t-elle dans l'autre sens que celui choisi ? (téléphone tenu droit alors que « Paysage » est choisi, par exemple) */
    get orientMismatch() { return (this.cam.state === 'ready' || this.cam.state === 'recording' || this.cam.state === 'paused') && this.cam.aspect > 0 && (this.cam.aspect >= 1) !== this.isLand; },
    get recSupported() { return !!(navigator.mediaDevices?.getUserMedia && window.MediaRecorder); },
    get clock() { const f = t => Math.floor(t / 60) + ':' + String(t % 60).padStart(2, '0'); return f(this.cam.secs) + ' / ' + f(this.cam.max); },
    /** Durée estimée du reel publié : sa partie gardée / vitesse (+ l'extrait de l'original pour un collage). */
    get finalSecs() {
        const own = (this.isSeq ? this.seqSecs : (this.trim.dur ? (this.trim.end - this.trim.start) : this.duration)) / this.speed;
        return Math.round(own + (this.isStitch ? (this.seg.end - this.seg.start) : 0));
    },
    get previewStyle() { return { filter: REEL_FILTERS[this.filter] || '', transform: this.mirror ? 'scaleX(-1)' : '' }; },
    get motionStyle() { return { animation: REEL_MOTION_CSS[this.motion] || '' }; },
    camStyle() { return { ...this.box('own'), ...(this.cam.facing === 'user' ? { transform: 'scaleX(-1)' } : {}) }; },
    prevStyle() { return { ...this.box('own'), ...this.previewStyle, ...this.motionStyle }; },
    /** Place la vidéo d'origine et la sienne selon la disposition du duo (mêmes proportions que le montage final). */
    box(which) {
        const L = this.layout, base = { position: 'absolute', objectFit: 'cover', background: '#000' };
        if (!this.isDuet) return which === 'own' ? { ...base, inset: 0, width: '100%', height: '100%' } : { display: 'none' };
        const land = this.isLand;
        if (L === 'side') return land ? { ...base, top: 0, height: '100%', width: '50%', left: which === 'orig' ? '0' : '50%' } : { ...base, top: '25%', height: '50%', width: '50%', left: which === 'orig' ? '0' : '50%' };
        if (L === 'stack') return { ...base, left: 0, width: '100%', height: '50%', top: which === 'orig' ? '0' : '50%' };
        return which === 'own' ? { ...base, inset: 0, width: '100%', height: '100%' } : { ...base, width: land ? '18%' : '32%', aspectRatio: land ? '16 / 9' : '9 / 16', right: '3%', bottom: '3%', borderRadius: '8px', border: '2px solid #fff', zIndex: 2 };
    },

    init() {
        // Les vidéos s'allègent et partent dès qu'elles sont choisies ou filmées
        this.$watch('file', () => this.synchroEnvois());
        this.$watch('clips.length', () => this.synchroEnvois());
        this.$watch('quality', () => this.synchroEnvois());
        this.$watch('speed', (v) => { for (const p of [this.$refs.prev, this.$refs.seqVid, this.$refs.prevOrig]) if (p) p.playbackRate = v; });
        this.$watch('volOwn', () => this.applyVolumes());
        this.$watch('volOther', () => this.applyVolumes());
        this.$nextTick(() => { const st = this.$refs.stage; if (st && window.ResizeObserver) new ResizeObserver(() => { this.stageW = st.clientWidth || this.stageW; }).observe(st); });
    },
    applyVolumes() {
        const p = this.$refs.prev, o = this.$refs.prevOrig, a = this.$refs.snd;
        if (p) p.volume = Math.min(1, this.volOwn / 100);
        const s = this.$refs.seqVid; if (s) s.volume = Math.min(1, this.volOwn / 100);
        if (o) o.volume = Math.min(1, this.volOther / 100);
        if (a) a.volume = Math.min(1, this.volOther / 100);
    },

    // ── Texte et autocollants ──
    /** Réponse par vidéo : la bulle du commentaire est posée sur la vidéo (une seule fois), le membre la déplace, la réduit ou la retire. */
    addReplyBubble() {
        const r = this.cfg.reply; if (!r || this._bubbleDone) return;
        this._bubbleDone = true;
        this.overlays.push({ id: ++this._ovId, kind: 'bubble', text: r.text, label: trad('Réponse à ') + r.name, avatar: r.avatar || '', initial: r.initial || '', color: '#ffffff', style: 'plain', size: 4.4, x: 50, y: 15, rot: 0, a: 0, b: 100 });
    },
    /** Proportions de l'image finale : toile 404×720 pour un duo ou un collage, sinon celles de la vidéo. */
    get frameAspect() { return this.fixedCanvas || this.isSeq ? (this.isLand ? 16 / 9 : 404 / 720) : (this.vidAspect > 0.2 && this.vidAspect < 5 ? this.vidAspect : 9 / 16); },
    stageStyle() {
        const a = this.frameAspect;
        return this.fixedCanvas || this.isSeq
            ? { width: '100%', maxWidth: this.isLand ? '34rem' : '22rem', aspectRatio: this.isLand ? '16 / 9' : '404 / 720' }
            : { width: 'min(100%, 34rem, calc(26rem * ' + a.toFixed(4) + '))', aspectRatio: String(a.toFixed(4)) };
    },
    /** Cadre de la caméra : suit le format choisi (duo, collage) ou ce que la caméra filme vraiment, pour que l'aperçu soit exactement ce qui est enregistré. */
    capStyle() {
        const a = this.fixedCanvas ? (this.isLand ? 16 / 9 : 404 / 720) : (this.cam.aspect > 0.2 && this.cam.aspect < 5 ? this.cam.aspect : (this.isLand ? 16 / 9 : 9 / 16));
        return this.fixedCanvas
            ? { width: '100%', maxWidth: this.isLand ? '34rem' : '22rem', aspectRatio: this.isLand ? '16 / 9' : '404 / 720' }
            : { width: 'min(100%, 34rem, calc(39rem * ' + a.toFixed(4) + '))', aspectRatio: String(a.toFixed(4)) };
    },
    /** Choisit portrait ou paysage (caméra, aperçu et montage), retenu pour les prochaines fois. */
    async setOrient(o) {
        if (!['portrait', 'landscape'].includes(o) || this.orient === o || ['recording','paused','countdown'].includes(this.cam.state)) return;
        this.orient = o; try { localStorage.setItem('reelOrient', o); } catch {}
        if (this._stream) await this.startStream();
    },
    /** Durée de la partie du membre dans le reel final (les durées des textes sont des pourcentages de cette durée). */
    get ownSecs() { return Math.max(0.1, ((this.isSeq ? this.seqSecs : (this.trim.dur ? (this.trim.end - this.trim.start) : this.duration)) || 1) / this.speed); },
    get cur() { return this.overlays.find(o => o.id === this.sel) || null; },
    ovSecs(pct) { return (pct / 100 * this.ownSecs).toFixed(1).replace('.', ',') + ' s'; },
    ovShown(o) { return o.id === this.sel || !this.trim.playing || (this.nowPct >= o.a && this.nowPct <= o.b); },
    ovFs(o) { return Math.max(6, o.size / 100 * this.stageW); },
    ovLum(c) { const n = parseInt(c.slice(1), 16); return (0.299 * (n >> 16) + 0.587 * ((n >> 8) & 255) + 0.114 * (n & 255)) / 255; },
    ovContrast(c) { return this.ovLum(c) > 0.6 ? '#111111' : '#ffffff'; },
    ovStyle(o) {
        const fs = this.ovFs(o);
        const base = { position: 'absolute', left: o.x + '%', top: o.y + '%', transform: 'translate(-50%,-50%) rotate(' + o.rot + 'deg)', zIndex: o.id === this.sel ? 6 : 5,
            width: 'max-content', touchAction: 'none', cursor: 'grab', userSelect: 'none', fontSize: fs + 'px', lineHeight: 1.2, textAlign: 'center', whiteSpace: 'pre-wrap', overflowWrap: 'anywhere', maxWidth: '86%',
            outline: o.id === this.sel ? '2px dashed rgba(255,255,255,.9)' : 'none', outlineOffset: '4px' };
        if (o.kind === 'emoji') return { ...base, lineHeight: 1 };
        if (o.kind === 'bubble') return { ...base, display: 'flex', alignItems: 'flex-start', gap: '.55em', textAlign: 'left', fontWeight: 600, color: '#111111', background: '#ffffff', padding: '.5em .8em', borderRadius: '.9em', boxShadow: '0 2px 10px rgba(0,0,0,.35)', maxWidth: '82%', fontFamily: 'system-ui, -apple-system, "Segoe UI", Roboto, sans-serif' };
        const f = REEL_FONTS.find(x => x[0] === o.font) || REEL_FONTS[0];
        const t = { ...base, fontWeight: f[3], color: o.color, fontFamily: f[2] };
        if (o.style === 'box') return { ...t, color: this.ovContrast(o.color), background: o.color, padding: '.25em .55em', borderRadius: '.35em' };
        if (o.style === 'outline') return { ...t, WebkitTextStroke: (fs * 0.16) + 'px ' + this.ovContrast(o.color), paintOrder: 'stroke fill' };
        return { ...t, textShadow: '0 1px 4px rgba(0,0,0,.7)' };
    },
    _ovNew(kind, text) {
        if (this.overlays.length >= REEL_MAX_OVERLAYS) { this.err = trad('Dix éléments au maximum sur une vidéo.'); return null; }
        this.err = '';
        const o = { id: ++this._ovId, kind, text, color: '#ffffff', style: 'outline', font: 'sys', animIn: 'none', animOut: 'none', animLoop: 'none', pin: '', ploop: '', size: kind === 'emoji' ? 20 : 8, x: 50, y: kind === 'emoji' ? 45 : 40, rot: 0, a: 0, b: 100 };
        this.overlays.push(o); this.sel = o.id; return o;
    },
    addText() {
        this.stopPreview(); this.stickersOpen = false;
        if (this._ovNew('text', '')) this.$nextTick(() => this.$refs.ovText?.focus());
    },
    addSticker(e) { this.stopPreview(); this._ovNew('emoji', e); this.stickersOpen = false; },
    ovSelect(o) { this.stopPreview(); this.dropEmpty(); this.sel = o.id; this.stickersOpen = false; if (o.kind === 'text') this.$nextTick(() => this.$refs.ovText?.focus()); },
    /** Un texte laissé vide n'est pas gardé. */
    dropEmpty() { this.overlays = this.overlays.filter(o => o.kind !== 'text' || o.text.trim() !== '' || o.id === this.sel); },
    ovDone() { this.sel = null; this.dropEmpty(); },
    ovRemove() { this.overlays = this.overlays.filter(o => o.id !== this.sel); this.sel = null; },
    ovTime(which, v) {
        const o = this.cur; if (!o) return; v = Math.round(+v);
        if (which === 'a') { o.a = Math.min(v, o.b - 3); } else { o.b = Math.max(v, o.a + 3); }
    },
    /** Un doigt : déplacer ; deux doigts : agrandir et tourner. */
    ovDown(ev, o) {
        ev.preventDefault(); ev.stopPropagation();
        if (this.sel !== o.id) this.ovSelect(o);
        this._ptr = this._ptr || new Map();
        try { ev.currentTarget.setPointerCapture(ev.pointerId); } catch {}
        this._ptr.set(ev.pointerId, { x: ev.clientX, y: ev.clientY });
        this._ovBase = { x: o.x, y: o.y, size: o.size, rot: o.rot, px: ev.clientX, py: ev.clientY, pinch: null };
        if (this._ptr.size === 2) this._ovPinchStart();
    },
    _ovPinchStart() {
        const [p, q] = [...this._ptr.values()];
        this._ovBase.pinch = { d: Math.hypot(q.x - p.x, q.y - p.y) || 1, ang: Math.atan2(q.y - p.y, q.x - p.x) };
        this._ovBase.size0 = this.cur?.size; this._ovBase.rot0 = this.cur?.rot;
    },
    ovMove(ev, o) {
        if (!this._ptr?.has(ev.pointerId) || !this._ovBase) return;
        ev.preventDefault();
        this._ptr.set(ev.pointerId, { x: ev.clientX, y: ev.clientY });
        const r = this.$refs.stage.getBoundingClientRect(), b = this._ovBase;
        if (this._ptr.size >= 2 && b.pinch) {
            const [p, q] = [...this._ptr.values()];
            o.size = Math.max(3, Math.min(o.kind === 'emoji' ? 60 : 30, b.size0 * (Math.hypot(q.x - p.x, q.y - p.y) / b.pinch.d)));
            let deg = b.rot0 + (Math.atan2(q.y - p.y, q.x - p.x) - b.pinch.ang) * 180 / Math.PI;
            o.rot = Math.round(((deg + 540) % 360) - 180);
        } else if (this._ptr.size === 1) {
            o.x = Math.max(0, Math.min(100, b.x + (ev.clientX - b.px) / r.width * 100));
            o.y = Math.max(0, Math.min(100, b.y + (ev.clientY - b.py) / r.height * 100));
        }
    },
    ovUp(ev) {
        this._ptr?.delete(ev.pointerId);
        if (this._ptr?.size === 1 && this.cur) { const [id] = this._ptr.keys(); const pt = this._ptr.get(id); this._ovBase = { x: this.cur.x, y: this.cur.y, size: this.cur.size, rot: this.cur.rot, px: pt.x, py: pt.y, pinch: null }; }
    },
    /** Rectangle (pixels) qui contient tout ce qui est dessiné (alpha > 0), avec une petite marge ; null si la toile est vide. */
    ovBox(c) {
        const w = c.width, h = c.height, d = c.getContext('2d').getImageData(0, 0, w, h).data;
        let x0 = w, y0 = h, x1 = -1, y1 = -1;
        for (let y = 0; y < h; y++) { const row = y * w * 4; for (let x = 0; x < w; x++) { if (d[row + x * 4 + 3] > 0) { if (x < x0) x0 = x; if (x > x1) x1 = x; if (y < y0) y0 = y; if (y > y1) y1 = y; } } }
        if (x1 < 0) return null;
        const pad = 6; x0 = Math.max(0, x0 - pad); y0 = Math.max(0, y0 - pad); x1 = Math.min(w - 1, x1 + pad); y1 = Math.min(h - 1, y1 + pad);
        return { x: x0, y: y0, w: Math.max(2, x1 - x0 + 1), h: Math.max(2, y1 - y0 + 1) };
    },
    /** Rejoue l'animation choisie sur l'élément sélectionné (aperçu dans le studio ; le rendu final est fait par le serveur). */
    previewAnim() {
        const o = this.cur; if (!o) return;
        o.pin = ''; o.ploop = '';
        this.$nextTick(() => {
            o.pin = o.animIn !== 'none' ? 'ra-in-' + o.animIn : ''; o.ploop = o.animLoop !== 'none' ? 'ra-loop-' + o.animLoop : '';
            clearTimeout(this._pvT); this._pvT = setTimeout(() => { o.pin = ''; o.ploop = ''; }, 2600);
        });
    },
    /** Dessine chaque élément sur une image transparente aux proportions de la vidéo finale : le serveur la pose sur la vidéo à l'instant voulu. */
    async renderOverlays() {
        const items = this.overlays.filter(o => o.kind !== 'text' || o.text.trim() !== '');
        if (!items.length) return [];
        try {
            for (const o of items) { if (o.kind === 'text') { const f = REEL_FONTS.find(x => x[0] === o.font) || REEL_FONTS[0]; await document.fonts?.load(f[3] + ' 40px ' + f[2].split(',')[0], o.text); } }
            await document.fonts?.ready;
        } catch {}
        const H = REEL_FRAME, W = Math.max(2, Math.round(H * this.frameAspect / 2) * 2), out = [];
        for (const o of items) {
            const c = document.createElement('canvas'); c.width = W; c.height = H;
            const g = c.getContext('2d'), fs = o.size / 100 * W;
            g.textAlign = 'center'; g.textBaseline = 'middle';
            g.translate(o.x / 100 * W, o.y / 100 * H); g.rotate(o.rot * Math.PI / 180);
            if (o.kind === 'bubble') {
                // photo de profil de l'auteur du commentaire (servie par notre domaine pour pouvoir être dessinée), sinon son initiale
                const av = fs * 1.9, gap = fs * 0.55;
                let img = null;
                if (o.avatar) {
                    img = await new Promise(res => { const im = new Image(); im.onload = () => res(im); im.onerror = () => res(null); im.src = o.avatar; });
                }
                const lab = fs * 0.72, padX = fs * 0.8, padY = fs * 0.5, maxW = W * 0.82 - padX * 2 - av - gap, lines = [];
                g.textAlign = 'left'; g.font = '600 ' + fs + 'px system-ui, -apple-system, "Segoe UI", Roboto, sans-serif';
                for (const raw of o.text.split('\n')) {
                    let line = '';
                    for (const w of raw.split(/(\s+)/)) {
                        if (g.measureText(line + w).width > maxW && line.trim()) { lines.push(line.trim()); line = w.trimStart(); } else line += w;
                    }
                    lines.push(line.trim());
                }
                g.font = '700 ' + lab + 'px system-ui, -apple-system, "Segoe UI", Roboto, sans-serif';
                const labW = g.measureText(o.label).width;
                g.font = '600 ' + fs + 'px system-ui, -apple-system, "Segoe UI", Roboto, sans-serif';
                const textW = Math.max(...lines.map(l => g.measureText(l).width)), bw = Math.min(W * 0.82, Math.max(textW, labW) + padX * 2 + av + gap), lh = fs * 1.25;
                const bh = padY * 2 + Math.max(av, lab * 1.3 + lines.length * lh);
                g.shadowColor = 'rgba(0,0,0,.35)'; g.shadowBlur = fs * 0.5; g.shadowOffsetY = fs * 0.12; g.fillStyle = '#ffffff';
                g.beginPath(); g.roundRect ? g.roundRect(-bw / 2, -bh / 2, bw, bh, fs * 0.9) : g.rect(-bw / 2, -bh / 2, bw, bh); g.fill();
                g.shadowColor = 'transparent'; g.shadowBlur = 0; g.shadowOffsetY = 0;
                const ax = -bw / 2 + padX, ay = -bh / 2 + padY;
                g.save(); g.beginPath(); g.arc(ax + av / 2, ay + av / 2, av / 2, 0, Math.PI * 2); g.clip();
                if (img) g.drawImage(img, ax, ay, av, av);
                else { g.fillStyle = getComputedStyle(document.documentElement).getPropertyValue('--c-primary').trim() || '#f97316'; g.fillRect(ax, ay, av, av); g.fillStyle = '#ffffff'; g.textAlign = 'center'; g.textBaseline = 'middle'; g.font = '700 ' + av * 0.5 + 'px system-ui, sans-serif'; g.fillText(o.initial || '?', ax + av / 2, ay + av / 2 + av * 0.03); }
                g.restore();
                const tx = ax + av + gap;
                g.textAlign = 'left'; g.textBaseline = 'top';
                g.fillStyle = '#6b7280'; g.font = '700 ' + lab + 'px system-ui, -apple-system, "Segoe UI", Roboto, sans-serif'; g.fillText(o.label, tx, ay);
                g.fillStyle = '#111111'; g.font = '600 ' + fs + 'px system-ui, -apple-system, "Segoe UI", Roboto, sans-serif';
                lines.forEach((l, i) => g.fillText(l, tx, ay + lab * 1.3 + i * lh));
            } else if (o.kind === 'emoji') {
                g.font = fs + 'px "Apple Color Emoji","Segoe UI Emoji","Noto Color Emoji",sans-serif'; g.fillText(o.text, 0, 0);
            } else {
                const fnt = REEL_FONTS.find(x => x[0] === o.font) || REEL_FONTS[0];
                g.font = fnt[3] + ' ' + fs + 'px ' + fnt[2];
                const maxW = W * 0.86 - (o.style === 'box' ? fs * 1.1 : 0), lines = [];
                for (const raw of o.text.split('\n')) {
                    let line = '';
                    for (const w of raw.split(/(\s+)/)) {
                        if (g.measureText(line + w).width > maxW && line.trim()) { lines.push(line.trim()); line = w.trimStart(); } else line += w;
                    }
                    lines.push(line.trim());
                }
                const lh = fs * 1.2, top = -(lines.length - 1) * lh / 2;
                if (o.style === 'box') {
                    const bw = Math.max(...lines.map(l => g.measureText(l).width)) + fs * 1.1, bh = lines.length * lh + fs * 0.5;
                    g.fillStyle = o.color; g.beginPath(); g.roundRect ? g.roundRect(-bw / 2, -bh / 2, bw, bh, fs * 0.35) : g.rect(-bw / 2, -bh / 2, bw, bh); g.fill();
                    g.fillStyle = this.ovContrast(o.color);
                    lines.forEach((l, i) => g.fillText(l, 0, top + i * lh));
                } else if (o.style === 'outline') {
                    g.lineJoin = 'round'; g.lineWidth = fs * 0.16; g.strokeStyle = this.ovContrast(o.color); g.fillStyle = o.color;
                    lines.forEach((l, i) => { g.strokeText(l, 0, top + i * lh); g.fillText(l, 0, top + i * lh); });
                } else {
                    g.shadowColor = 'rgba(0,0,0,.7)'; g.shadowBlur = fs * 0.12; g.shadowOffsetY = fs * 0.03; g.fillStyle = o.color;
                    lines.forEach((l, i) => g.fillText(l, 0, top + i * lh));
                }
            }
            // L'image est réduite à son contenu : le serveur la place par son centre (cx, cy en %) et peut l'animer sans déplacer le reste
            const box = this.ovBox(c);
            if (!box) continue;
            const crop = document.createElement('canvas'); crop.width = box.w; crop.height = box.h;
            crop.getContext('2d').drawImage(c, box.x, box.y, box.w, box.h, 0, 0, box.w, box.h);
            const blob = await new Promise(res => crop.toBlob(res, 'image/png'));
            if (blob) out.push({ blob, a: o.a, b: o.b, cx: (box.x + box.w / 2) / W * 100, cy: (box.y + box.h / 2) / H * 100, animIn: o.animIn, animOut: o.animOut, animLoop: o.animLoop });
        }
        return out;
    },

    // ── Collage : choisir l'extrait de la vidéo d'origine ──
    segmentDone() {
        if (!this.trim.dur) return;
        this.seg = { start: +this.trim.start.toFixed(2), end: +this.trim.end.toFixed(2) };
        this._trimEl?.pause(); this.trimReset(); this.trimMax = 0; this.step = 'capture';
    },

    // ── Capture : caméra ──
    async openCamera() {
        this.err = '';
        if (!this.recSupported) { this.cam.state = 'error'; this.cam.error = trad("Cet appareil ou ce navigateur ne permet pas l'enregistrement. Utilisez « Importer une vidéo »."); return; }
        await this.startStream();
    },
    async startStream() {
        this.stopStream();
        try {
            this._stream = await navigator.mediaDevices.getUserMedia({
                video: {
                    facingMode: this.cam.facing, frameRate: { ideal: 30 },
                    // Paysage : large (1920×1080) ; portrait : haut (1080×1920). Le navigateur choisit le mode de caméra le plus proche.
                    width: { ideal: this.isLand ? REEL_QUALITIES[this.quality].w : REEL_QUALITIES[this.quality].h },
                    height: { ideal: this.isLand ? REEL_QUALITIES[this.quality].h : REEL_QUALITIES[this.quality].w },
                    aspectRatio: { ideal: this.isLand ? 16 / 9 : 9 / 16 },
                },
                audio: this.cam.mic ? { echoCancellation: true, noiseSuppression: true } : false,
            });
            const st = this._stream.getVideoTracks()[0]?.getSettings?.() || {};
            this.cam.res = st.width && st.height ? Math.max(st.width, st.height) + '×' + Math.min(st.width, st.height) : '';
            this.cam.aspect = st.width && st.height ? st.width / st.height : 0;
            this.readCaps();
            this.cam.state = 'ready';
            this.$nextTick(() => {
                const v = this.$refs.cam;
                if (v) {
                    v.srcObject = this._stream; v.muted = true; v.play().catch(() => {});
                    // L'appareil tourné en cours de route : le cadre suit
                    v.onresize = () => { if (v.videoWidth && v.videoHeight) this.cam.aspect = v.videoWidth / v.videoHeight; };
                }
            });
        } catch (e) {
            this.cam.state = 'error';
            const n = e?.name || '';
            this.cam.error = n === 'NotAllowedError' || n === 'SecurityError'
                ? trad("L'accès à la caméra est refusé. Autorisez-le dans les réglages du navigateur (icône à gauche de l'adresse), puis réessayez.")
                : n === 'NotFoundError' || n === 'OverconstrainedError' ? trad('Aucune caméra détectée sur cet appareil.')
                : n === 'NotReadableError' ? trad('La caméra est déjà utilisée par une autre application.')
                : trad("Impossible de démarrer la caméra (") + (e?.message || n || 'erreur inconnue') + ').';
        }
    },
    /** Lampe torche et zoom : seulement si la caméra de l'appareil les propose (surtout la caméra arrière des téléphones Android). */
    readCaps() {
        const tr = this._stream?.getVideoTracks()[0];
        const c = tr?.getCapabilities?.() || {};
        this.cam.hasTorch = !!c.torch; this.cam.torch = false;
        if (c.zoom && c.zoom.max > c.zoom.min) { this.cam.zoomMin = c.zoom.min; this.cam.zoomMax = Math.min(c.zoom.max, 10); this.cam.zoomStep = c.zoom.step || 0.1; this.cam.zoom = Math.max(c.zoom.min, 1); }
        else { this.cam.zoomMin = 1; this.cam.zoomMax = 1; this.cam.zoom = 1; }
    },
    async toggleTorch() {
        const tr = this._stream?.getVideoTracks()[0]; if (!tr || !this.cam.hasTorch) return;
        try { await tr.applyConstraints({ advanced: [{ torch: !this.cam.torch }] }); this.cam.torch = !this.cam.torch; } catch { this.cam.hasTorch = false; }
    },
    async setZoom(z) {
        const tr = this._stream?.getVideoTracks()[0]; if (!tr || this.cam.zoomMax <= this.cam.zoomMin) return;
        z = Math.min(this.cam.zoomMax, Math.max(this.cam.zoomMin, Number(z) || 1));
        try { await tr.applyConstraints({ advanced: [{ zoom: z }] }); this.cam.zoom = z; } catch {}
    },
    setDelay(s) { this.cam.delay = s; try { localStorage.setItem('reelDelay', String(s)); } catch {} },
    /** Change la qualité de la caméra et du montage (retenue pour les prochaines fois). */
    async setQuality(q) {
        if (!REEL_QUALITIES[q] || ['recording','paused','countdown'].includes(this.cam.state)) return;
        this.quality = q; try { localStorage.setItem('reelQuality', q); } catch {}
        if (this._stream) await this.startStream();
    },
    async flipCamera() { if (['recording','paused'].includes(this.cam.state)) return; this.cam.facing = this.cam.facing === 'user' ? 'environment' : 'user'; await this.startStream(); },
    async toggleMic() { if (['recording','paused','countdown'].includes(this.cam.state)) return; this.cam.mic = !this.cam.mic; if (this._stream) await this.startStream(); },
    stopStream() { try { this._stream?.getTracks().forEach(t => t.stop()); } catch {} this._stream = null; },
    closeCamera() { this.stopRec(true); this.stopStream(); this.cam.state = 'idle'; },

    /** Décompte 3-2-1 puis enregistrement ; le duo démarre la vidéo d'origine en même temps, le son démarre la piste choisie. */
    startRec() {
        if (!this._stream || this.cam.state !== 'ready') return;
        this.err = '';
        this._recMax = this.isSeq ? Math.min(this.cam.max, Math.floor(this.maxTotal - this.seqSecs)) : this.cam.max;
        if (this._recMax < 1) { this.err = trad('La durée maximale est atteinte : raccourcissez ou retirez un morceau.'); return; }
        if (!this.cam.delay) { this.beginRec(); return; }
        this.cam.state = 'countdown'; this.cam.count = this.cam.delay;
        const tick = () => {
            if (this.cam.state !== 'countdown') return;
            if (this.cam.count > 1) { this.cam.count--; this._cd = setTimeout(tick, 1000); } else this.beginRec();
        };
        this._cd = setTimeout(tick, 1000);
    },
    beginRec() {
        this._chunks = [];
        const list = ['video/webm;codecs=vp9,opus', 'video/webm;codecs=vp8,opus', 'video/webm', 'video/mp4'];
        this._mime = list.find(m => MediaRecorder.isTypeSupported(m)) || '';
        try {
            this._mr = new MediaRecorder(this._stream, { ...(this._mime ? { mimeType: this._mime } : {}), audioBitsPerSecond: 128000, videoBitsPerSecond: REEL_QUALITIES[this.quality].bps });
        } catch (e) { this.cam.state = 'error'; this.cam.error = trad("Ce navigateur ne sait pas enregistrer. Utilisez « Importer une vidéo »."); return; }
        this._mr.ondataavailable = ev => { if (ev.data && ev.data.size) this._chunks.push(ev.data); };
        this._mr.onstop = () => this.finishRec();
        this._mr.start(1000);
        this.cam.secs = 0; this.cam.state = 'recording';
        // Le duo joue la vidéo d'origine, le « son » joue la piste choisie, pendant qu'on se filme
        const deja = this.isSeq ? this.seqSecs : 0;
        const o = this.$refs.orig; if (this.isDuet && o) { o.currentTime = deja; o.muted = false; o.volume = 1; o.play().catch(() => {}); o.onended = () => this.stopRec(); }
        const a = this.$refs.snd; if (this.isSound && a) { a.currentTime = this.soundStart + deja / this.speed; a.volume = 1; a.play().catch(() => {}); }
        clearInterval(this._timer);
        this._timer = setInterval(() => { this.cam.secs++; if (this.cam.secs >= this._recMax) this.stopRec(); }, 1000);
    },
    /** Pause : la vidéo en cours est conservée, l'enregistrement reprend à la suite (une seule vidéo à la fin). */
    pauseRec() {
        if (this.cam.state !== 'recording' || this._mr?.state !== 'recording') return;
        try { this._mr.pause(); } catch { return; }
        clearInterval(this._timer); this.cam.state = 'paused';
        const o = this.$refs.orig; if (o) o.pause(); const a = this.$refs.snd; if (a) a.pause();
    },
    resumeRec() {
        if (this.cam.state !== 'paused' || this._mr?.state !== 'paused') return;
        try { this._mr.resume(); } catch { return; }
        this.cam.state = 'recording';
        const o = this.$refs.orig; if (o) o.play().catch(() => {}); const a = this.$refs.snd; if (a) a.play().catch(() => {});
        clearInterval(this._timer);
        this._timer = setInterval(() => { this.cam.secs++; if (this.cam.secs >= this._recMax) this.stopRec(); }, 1000);
    },
    stopRec(abort = false) {
        clearTimeout(this._cd); clearInterval(this._timer);
        const o = this.$refs.orig; if (o) { o.pause(); o.onended = null; } const a = this.$refs.snd; if (a) a.pause();
        if (abort) { if (this._mr && this._mr.state !== 'inactive') { this._mr.onstop = null; try { this._mr.stop(); } catch {} } this._mr = null; return; }
        if (this._mr && this._mr.state !== 'inactive') this._mr.stop();
        else if (this.cam.state === 'countdown') this.cam.state = 'ready';
    },
    finishRec() {
        const mime = (this._mr?.mimeType || this._mime || 'video/webm').split(';')[0];
        const ext = mime.includes('mp4') ? 'mp4' : 'webm';
        const blob = new Blob(this._chunks, { type: mime }); this._chunks = [];
        this.stopStream(); this.cam.state = 'idle';
        if (!blob.size) { this.cam.state = 'error'; this.cam.error = trad("L'enregistrement est vide, recommencez."); return; }
        const stamp = new Date().toISOString().slice(0, 19).replace(/[-:T]/g, '');
        const prise = new File([blob], 'reel-' + stamp + '.' + ext, { type: mime });
        if (this.isSeq) { this.addClips([{ file: prise, secs: this.cam.secs }]); return; }
        this.setClip(prise, this.cam.secs);
    },

    // ── Capture : fichier importé ──
    setClip(file, secs) {
        this.addReplyBubble();
        this.trimReset(); this.thumbBlob = null; this.duration = 0; this.err = '';
        this.file = file; this.apercu = URL.createObjectURL(file);
        const v = document.createElement('video'); v.preload = 'metadata'; v.muted = true; v.src = this.apercu;
        v.onloadedmetadata = () => { this.duration = Math.max(1, Math.round(isFinite(v.duration) && v.duration > 0 ? v.duration : secs || 1)); v.currentTime = Math.min(1, (v.duration || 2) / 2); };
        v.onseeked = () => { try { const c = document.createElement('canvas'); c.width = v.videoWidth; c.height = v.videoHeight; c.getContext('2d').drawImage(v, 0, 0); c.toBlob((b) => this.thumbBlob = b, 'image/jpeg', 0.8); } catch (_) {} };
        v.onerror = () => { if (!this.duration) this.duration = Math.max(1, secs || 1); };
        this.step = 'edit';
        this.$nextTick(() => this.applyVolumes());
    },
    redo() {
        this.stopPreview(); this.file = null; this.apercu = null; this.duration = 0;
        this.clips = []; this.pick = 0; this.sq = { i: 0, t: 0, run: false }; const s = this.$refs.seqVid; if (s) { s.removeAttribute('src'); delete s.dataset.morceau; }
        this.trimReset(); this.step = 'capture'; this.cam.state = 'idle';
    },
    back() { this.stopPreview(); this.step = 'segment'; this.trimMax = this.isStitch ? 5 : 0; this.trimReset(); },

    // ── Montage : lecture synchronisée (original / son avec la vidéo du membre) ──
    onPlay() {
        const p = this.$refs.prev; if (!p) return; this.trim.playing = true;
        p.playbackRate = this.speed;
        const o = this.$refs.prevOrig; if (this.isDuet && o) { o.currentTime = p.currentTime; o.playbackRate = this.speed; o.play().catch(() => {}); }
        const a = this.$refs.snd; if (this.isSound && a) { a.currentTime = this.soundStart + Math.max(0, p.currentTime - (this.trim.start || 0)); a.play().catch(() => {}); }
    },
    onPause() { this.trim.playing = false; this.$refs.prevOrig?.pause(); this.$refs.snd?.pause(); },
    onTick(el) {
        this.trimTick(el);
        this.nowPct = Math.max(0, Math.min(100, ((el.currentTime - (this.trim.start || 0)) / this.speed) / this.ownSecs * 100));
        const o = this.$refs.prevOrig; if (this.isDuet && o && !o.paused && Math.abs(o.currentTime - el.currentTime) > 0.35) o.currentTime = el.currentTime;
    },
    stopPreview() { if (this.isSeq) { this.seqPause(); return; } try { this.$refs.prev?.pause(); } catch {} this.onPause(); },

    // ── Publication ──
    async submit(el) {
        if (!this.file && !this.isSeq) { this.err = trad('Filmez ou importez une vidéo.'); return; }
        if (this.finalSecs > 180) { this.err = trad('Le reel dépasse 3 minutes : raccourcissez-le avec la barre de découpe.'); return; }
        if (this.clips.reduce((s, c) => s + c.file.size, 0) > 1000 * 1024 * 1024) { this.err = trad('L\'ensemble dépasse 1000 Mo : retirez une vidéo ou raccourcissez-la.'); return; }
        this.envoi = true; this.err = ''; this.sendPct = 0; this.stopPreview(); this.dropEmpty(); this.sel = null;
        let ovs = [];
        try { ovs = await this.renderOverlays(); } catch (e) { this.err = trad('Impossible de préparer les textes et autocollants : ') + (e?.message || 'erreur'); this.envoi = false; return; }
        const fd = new FormData(el);
        ovs.forEach(v => {
            fd.append('ov_img[]', v.blob, 'texte.png'); fd.append('ov_start[]', v.a); fd.append('ov_end[]', v.b); fd.append('ov_cx[]', v.cx.toFixed(2)); fd.append('ov_cy[]', v.cy.toFixed(2));
            fd.append('ov_in[]', v.animIn || 'none'); fd.append('ov_out[]', v.animOut || 'none'); fd.append('ov_loop[]', v.animLoop || 'none');
        });
        if (this.videoQuality !== 'standard') fd.set('video_quality', this.videoQuality); else fd.delete('video_quality');
        fd.set('quality', this.quality); fd.set('orientation', this.orient); fd.set('fade_io', this.fadeIo ? 1 : 0); fd.set('kenburns', this.kenburns ? 1 : 0); fd.set('motion', this.motion); fd.set('voice', this.voice); fd.set('transition', this.transition);
        if (this.isSeq) this.clips.forEach((c, i) => { fd.append(`clips[${i}]`, c.file, c.file.name); fd.append('clip_start[]', c.start.toFixed(2)); fd.append('clip_end[]', c.end.toFixed(2)); });
        else fd.set('video', this.file, this.file.name);
        fd.set('mode', this.cfg.mode);
        if (this.cfg.originalId) fd.set('original_reel_id', this.cfg.originalId);
        if (this.cfg.soundId) fd.set('sound_id', this.cfg.soundId);
        if (this.cfg.reply) fd.set('reply_comment_id', this.cfg.reply.id);
        fd.set('duration', Math.max(1, this.finalSecs));
        for (const k of ['allow_remix', 'allow_duet', 'allow_stitch', 'allow_sound', 'allow_download']) { if (el[k]) fd.set(k, el[k].checked ? 1 : 0); }
        fd.set('filter', this.filter); fd.set('speed', this.speed); fd.set('mirror', this.mirror ? 1 : 0);
        fd.set('vol_own', this.volOwn); fd.set('vol_other', this.volOther);
        if (this.isDuet) fd.set('layout', this.layout);
        if (this.isStitch) { fd.set('stitch_start', this.seg.start); fd.set('stitch_end', this.seg.end); }
        if (this.isSound) fd.set('sound_start', this.soundStart);
        if (!this.isSeq && this.trimmed) { fd.set('trim_start', this.trim.start.toFixed(2)); fd.set('trim_end', this.trim.end.toFixed(2)); }
        if (!this.isSeq && this.thumbBlob && this.cfg.mode === 'normal') fd.set('thumbnail', this.thumbBlob, 'thumb.jpg');
        const lacher = retenirLaPage();
        this.barre = { etape: 'publication', pct: 0 };
        try {
            // Les vidéos sont déjà parties (ou finissent de partir) : on ne transmet que leur identifiant
            for (const [i, f] of this.morceauxVideo().entries()) {
                if (!f || !aPreparer(f)) continue;
                const champ = this.isSeq ? `clips[${i}]` : 'video';
                const envoi = this.envoiDe(f);
                try {
                    const { id } = await envoi.promesse;
                    fd.delete(champ);
                    fd.append(`_televersements[${this.isSeq ? 'clips.' + i : 'video'}]`, id);
                } catch (e) {
                    const petit = envoi.allege(); if (petit) fd.set(champ, petit);   // envoi par morceaux impossible : envoi classique
                }
            }
            const depart = this.barre.pct;
            const r = await publier(this.cfg.storeUrl, fd, (v) => {
                this.barre = { etape: v < 1 ? 'envoi' : 'publication', pct: Math.min(99, Math.round(depart + (99 - depart) * v)) };
                this.sendPct = v < 1 ? this.barre.pct : 100;
            });
            lacher();
            if (r.ok && r.data.url) { envoisStudio.clear(); location.href = r.data.url; return; }
            if (r.status === 410) envoisStudio.clear();
            this.err = r.data.message || (r.data.errors ? Object.values(r.data.errors)[0][0] : 'Erreur pendant l\'envoi, réessayez.');
        } catch (e) {
            this.err = e.message || 'Connexion perdue pendant l\'envoi : réessayez.';
        }
        lacher(); this.envoi = false; this.majBarre();
    },
}));

/** Ajouter un son : fichier audio ou vidéo de n'importe quel format, ou enregistrement de la voix / d'un son ambiant. */
Alpine.data('soundAdd', (cfg) => ({
    open: !!cfg.open, mode: 'file', file: null, title: '', artist: '', category: '', visibility: 'private', rights: false, start: 0,
    rec: false, recSecs: 0, recUrl: '', recErr: '', busy: false, pct: 0, err: '', _mr: null, _chunks: [], _tick: null, _stream: null,
    get recMax() { return 300; },
    get ready() { return !!this.file; },
    fmt(t) { t = Math.max(0, Math.round(t)); return Math.floor(t / 60) + ':' + String(t % 60).padStart(2, '0'); },
    pick(e) {
        const f = e.target.files && e.target.files[0]; if (!f) return;
        this.file = f; this.recUrl = ''; this.err = '';
        if (!this.title) this.title = f.name.replace(/\.[^.]+$/, '').replace(/[_-]+/g, ' ').slice(0, 80);
    },
    async startRec() {
        this.recErr = ''; this.err = '';
        if (!navigator.mediaDevices || !window.MediaRecorder) { this.recErr = 'Votre navigateur ne permet pas l\'enregistrement. Importez plutôt un fichier.'; return; }
        try {
            this._stream = await navigator.mediaDevices.getUserMedia({ audio: { echoCancellation: false, noiseSuppression: false, autoGainControl: true } });
        } catch (e) { this.recErr = trad('Le micro est inaccessible : autorisez-le dans votre navigateur puis réessayez.'); return; }
        const mime = ['audio/webm;codecs=opus', 'audio/webm', 'audio/mp4', 'audio/ogg;codecs=opus'].find(m => MediaRecorder.isTypeSupported && MediaRecorder.isTypeSupported(m)) || '';
        this._chunks = [];
        this._mr = new MediaRecorder(this._stream, mime ? { mimeType: mime } : undefined);
        this._mr.ondataavailable = (ev) => { if (ev.data && ev.data.size) this._chunks.push(ev.data); };
        this._mr.onstop = () => {
            this._stream.getTracks().forEach(t => t.stop());
            const type = this._mr.mimeType || mime || 'audio/webm';
            const ext = type.includes('mp4') ? 'm4a' : type.includes('ogg') ? 'ogg' : 'webm';
            const blob = new Blob(this._chunks, { type });
            if (blob.size < 500) { this.recErr = 'Rien n\'a été enregistré : réessayez.'; return; }
            this.file = new File([blob], 'enregistrement.' + ext, { type });
            this.recUrl = URL.createObjectURL(blob);
            if (!this.title) this.title = trad('Mon enregistrement');
        };
        this.file = null; this.recUrl = ''; this.recSecs = 0; this.rec = true;
        this._mr.start(1000);
        this._tick = setInterval(() => { this.recSecs++; if (this.recSecs >= this.recMax) this.stopRec(); }, 1000);
    },
    stopRec() { clearInterval(this._tick); this.rec = false; if (this._mr && this._mr.state !== 'inactive') this._mr.stop(); },
    resetRec() { this.file = null; this.recUrl = ''; this.recSecs = 0; },
    submit() {
        this.err = '';
        if (!this.file) { this.err = trad('Choisissez un fichier ou faites un enregistrement.'); return; }
        if (!this.title.trim()) { this.err = trad('Donnez un titre à votre son.'); return; }
        if (this.visibility === 'public' && !this.rights) { this.err = 'Pour partager un son avec tout le monde, confirmez que vous avez le droit de l\'utiliser.'; return; }
        const fd = new FormData();
        fd.set('file', this.file, this.file.name); fd.set('title', this.title.trim()); fd.set('artist', this.artist.trim());
        fd.set('category', this.category); fd.set('visibility', this.visibility); fd.set('rights', this.rights ? 1 : 0);
        fd.set('origin', this.recUrl ? 'record' : 'upload'); if (this.start > 0) fd.set('start', this.start);
        this.busy = true; this.pct = 0;
        const x = new XMLHttpRequest();
        x.open('POST', cfg.url); x.setRequestHeader('X-CSRF-TOKEN', window.csrfToken); x.setRequestHeader('Accept', 'application/json');
        x.upload.onprogress = (ev) => { if (ev.lengthComputable) this.pct = Math.round(ev.loaded / ev.total * 100); };
        x.onload = () => {
            let d = {}; try { d = JSON.parse(x.responseText); } catch {}
            if (x.status >= 200 && x.status < 300) { location.href = cfg.mine; return; }
            this.err = d.message || (d.errors ? Object.values(d.errors)[0][0] : 'Erreur pendant l\'envoi, réessayez.'); this.busy = false;
        };
        x.onerror = () => { this.err = 'Connexion perdue pendant l\'envoi : réessayez.'; this.busy = false; };
        x.send(fd);
    },
}));

/** Une ligne de « Mes sons » : suivi du traitement, renommage, partage privé/public, suppression. */
Alpine.data('soundRow', (cfg) => ({
    status: cfg.status, error: cfg.error || '', title: cfg.title, visibility: cfg.visibility, edit: false, draft: '', gone: false, audioUrl: cfg.audioUrl || '', duration: cfg.duration || 0,
    init() { if (this.status === 'processing') this.poll(0); },
    poll(n) {
        setTimeout(async () => {
            try {
                const d = await (await fetch(cfg.statusUrl, { headers: { 'Accept': 'application/json' } })).json();
                this.status = d.status; this.error = d.error || '';
                if (d.status === 'ready') { location.reload(); return; }
                if (d.status === 'failed') return;
            } catch {}
            this.poll(n + 1);
        }, Math.min(6000, 1500 + n * 500));
    },
    save(data) { return window.act(cfg.url, 'PUT', data); },
    async rename() {
        const t = this.draft.trim(); if (!t || t === this.title) { this.edit = false; return; }
        try { await this.save({ title: t }); this.title = t; this.edit = false; toast(trad('Titre modifié')); } catch (e) {}
    },
    async toggleVis() {
        const to = this.visibility === 'public' ? 'private' : 'public';
        if (to === 'public' && !confirm('Partager ce son avec tout le monde ? Confirmez que vous avez le droit de l\'utiliser (c\'est votre voix, votre création, ou un son libre de droits).')) return;
        try { await this.save({ visibility: to, rights: to === 'public' ? 1 : 0 }); this.visibility = to; toast(to === 'public' ? trad('Son partagé') : trad('Son rendu privé')); } catch (e) {}
    },
    async remove() {
        if (!confirm(trad('Supprimer ce son ? Les reels déjà publiés avec ce son ne changent pas.'))) return;
        try { await window.act(cfg.url, 'DELETE'); this.gone = true; toast(trad('Son supprimé')); } catch (e) {}
    },
}));

/** Page d'attente d'un montage : interroge le serveur jusqu'à la publication du reel. */
Alpine.data('reelDraft', (statusUrl, initial) => ({
    status: initial, error: '', n: 0,
    init() { if (this.status !== 'failed') this.poll(); },
    poll() {
        const go = async () => {
            try {
                const r = await fetch(statusUrl, { headers: { 'Accept': 'application/json' } });
                const d = await r.json();
                this.status = d.status; this.error = d.error || '';
                if (d.status === 'done' && d.url) { location.href = d.url; return; }
                if (d.status === 'failed') return;
            } catch {}
            this.n++;
            setTimeout(go, Math.min(8000, 1500 + this.n * 500));
        };
        go();
    },
}));

// Utilisé aussi par les pages qui ont leur propre script (stories)
window.attasaEnvoi = { aPreparer, preparer, publier, retenirLaPage, libelleEtape };
// Envois préparés par le composeur, un par fichier choisi (hors des données réactives d'Alpine)
const envoisPost = new Map();

Alpine.data('createPost', () => withTrim({
    open:         false,
    content:      '',
    type:         'text',
    // Une publication est publique d'abord ; le membre peut ensuite la restreindre (réglage « visibilité par défaut »)
    privacy:      window.__defaultPrivacy || 'public',
    feeling:      '',
    feelingEmoji: '',
    bgColor:      '',
    location:     '',
    files:        [],
    previews:     [],
    pollOptions:  ['', ''],
    pollEndsAt:   '',
    pollMultiple: false,
    allowDownload: true,   // l'auteur autorise (ou non) le téléchargement de ses fichiers
    isSensitive: false,    // « contenu réservé aux adultes » : diffusion restreinte, jamais publique
    category: '',          // sujet de la publication (Sport, Musique, Business…), facultatif
    sujetsOuverts: false,  // la liste des domaines d'intérêt se déplie quand on la touche
    videoQuality: 'standard',   // qualité de diffusion des vidéos, choisie par l'auteur
    programmer: false,     // parution différée : on écrit maintenant, ça paraît plus tard
    scheduledAt: '',
    loading:      false,
    barre:        null,   // avancement { etape, pct } de la préparation et de la publication
    charLimit:    63206,
    tab:          'text', // text|photo|video|audio|feeling|checkin|poll|gif
    cover:        null,   // pochette (image) d'une publication audio
    coverUrl:     '',
    // Enregistrement direct (caméra ou micro)
    // orient : portrait ou paysage (retenu ; par défaut portrait sur téléphone, paysage sur ordinateur) ; aspect : proportions réelles de ce que filme la caméra
    rec: { mode: '', state: 'idle', max: 60, secs: 0, facing: 'user', error: '', aspect: 0, torch: false, hasTorch: false, zoom: 1, zoomMin: 1, zoomMax: 1, zoomStep: 0.1, grid: false, count: 0, delay: Number(localStorage.getItem('postRecDelay') ?? 0) || 0, orient: (() => { try { const o = localStorage.getItem('postRecOrient'); if (o === 'portrait' || o === 'landscape') return o; } catch {} return window.matchMedia && matchMedia('(pointer:coarse)').matches ? 'portrait' : 'landscape'; })() },
    _stream: null, _mr: null, _chunks: [], _timer: null, _mime: '',
    durations: [{ s: 30, l: '30 s' }, { s: 60, l: '1 min' }, { s: 180, l: '3 min' }, { s: 300, l: '5 min' }, { s: 600, l: trad('10 min') }],

    init() {
        // On quitte l'onglet vidéo/audio : la caméra et le micro sont coupés (voyant éteint)
        this.$watch('tab', t => {
            if (t !== 'video' && t !== 'audio') this.stopMedia();
            // Un fichier d'un autre genre que l'onglet choisi est retiré (pas de photo envoyée depuis l'onglet audio…)
            if (['photo', 'video', 'audio'].includes(t) && this.files.length && this.type !== t) {
                this.stopMedia(); this.removeAllFiles(); this.rec.state = 'idle'; this.rec.mode = ''; this.removeCover();
            }
        });
        this.$watch('open', o => { if (!o) this.stopMedia(); });
        // La vidéo s'allège et part dès qu'elle est choisie : « Publier » n'a presque plus rien à envoyer
        this.$watch('files', () => this.synchroEnvois());
        // Autre qualité : la vidéo est préparée de nouveau (l'envoi déjà commencé est annulé)
        this.$watch('videoQuality', () => {
            for (const [, h] of envoisPost) h.annuler();
            envoisPost.clear();
            this.synchroEnvois();
        });
    },

    libelleEtape,
    get aUneVideo() { return this.files.some(f => f.type.startsWith('video')); },
    synchroEnvois() {
        const actuels = this.files.map(f => Alpine.raw(f));
        for (const [f, h] of envoisPost) if (!actuels.includes(f)) { h.annuler(); envoisPost.delete(f); }
        if (navigator.onLine) actuels.filter(aPreparer).forEach(f => this.envoiDe(f));
        this.majBarre();
    },
    envoiDe(f) {
        let h = envoisPost.get(f);
        if (h && h.etat().etape !== 'echec') return h;
        h = preparer(f, { genre: 'post', qualite: this.videoQuality });
        envoisPost.set(f, h);
        h.suivre(() => this.majBarre());
        return h;
    },
    majBarre() {
        const liste = this.files.map(f => [Alpine.raw(f), envoisPost.get(Alpine.raw(f))]).filter(([, h]) => h);
        if (!liste.length) { if (!this.loading) this.barre = null; return; }
        const total = liste.reduce((s, [f]) => s + f.size, 0) || 1;
        const pct = Math.round(liste.reduce((s, [f, h]) => s + h.etat().pct * f.size, 0) / total);
        const etapes = liste.map(([, h]) => h.etat().etape);
        const etape = ['preparation', 'envoi', 'echec'].find(e => etapes.includes(e)) || 'pret';
        // En cours de publication, la barre réserve ses derniers pour cent à l'enregistrement de la publication
        if (this.loading) this.barre = { etape: etape === 'pret' ? 'publication' : etape, pct: Math.max(this.barre?.pct || 0, Math.round(pct * 0.95)) };
        else this.barre = etape === 'echec' ? null : { etape, pct };
    },

    /* Onglet choisi dans le composeur : pour Photo et Vidéo, la galerie de l'appareil s'ouvre
       tout de suite — le clic sur l'onglet est le geste que le navigateur attend pour cela.
       L'audio garde le gestionnaire de fichiers, comme demandé. */
    /**
     * Change d'onglet dans le composeur.
     * `galerie` vrai = raccourci du fil (« Photo », « Vidéo ») : on ouvre tout de suite la galerie.
     * Depuis les onglets du composeur on n'ouvre rien : la caméra (« Enregistrer ») doit rester visible.
     */
    choisirOnglet(t, galerie = false) {
        this.tab = t;
        if (! galerie) return;
        if (t === 'photo') this.$refs.photoInput?.click();
        else if (t === 'video' && this.rec.state === 'idle' && ! this.files.length) this.$refs.videoInput?.click();
    },

    /* Autocomplétion des @mentions : mots de groupe (@amis, @abonnes, @public) + membres */
    mention: { open: false, items: [], start: 0, idx: 0, q: '' },
    _mentionTimer: null,

    detectMention(el) {
        const pos = el.selectionStart ?? this.content.length;
        const m = this.content.slice(0, pos).match(/(?:^|[^\w@])@([A-Za-z0-9._]{0,30})$/);
        if (!m) { this.mention.open = false; return; }
        const q = m[1].toLowerCase();
        Object.assign(this.mention, { q, start: pos - q.length - 1, idx: 0 });
        const pub = this.privacy === 'public';
        const groupes = [
            { word: 'amis', label: trad('Vos amis'), hint: trad('Prévient tous vos amis'), group: true },
            ...(pub ? [{ word: 'abonnes', label: trad('Vos abonnés'), hint: trad('Prévient les personnes qui vous suivent'), group: true },
                      { word: 'public', label: trad('Tout le monde · à la une'), hint: trad('Met la publication à la une et prévient amis et abonnés'), group: true }] : []),
        ].filter(g => g.word.startsWith(q));
        this.mention.items = groupes;
        this.mention.open = groupes.length > 0;
        clearTimeout(this._mentionTimer);
        if (q.length >= 2) {
            this._mentionTimer = setTimeout(async () => {
                try {
                    const r = await fetch('/search/suggest?q=' + encodeURIComponent(q), { headers: { 'Accept': 'application/json' } });
                    if (!r.ok || this.mention.q !== q) return;
                    const d = await r.json();
                    const membres = (d.users || []).filter(u => u.username).map(u => ({ word: u.username, label: `${u.first_name} ${u.last_name}`.trim(), hint: '@' + u.username, avatar: u.avatar_url }));
                    this.mention.items = [...groupes, ...membres];
                    this.mention.open = this.mention.items.length > 0;
                } catch {}
            }, 200);
        }
    },
    mentionKey(e) {
        if (!this.mention.open) return;
        const n = this.mention.items.length;
        if (e.key === 'ArrowDown') { e.preventDefault(); this.mention.idx = (this.mention.idx + 1) % n; }
        else if (e.key === 'ArrowUp') { e.preventDefault(); this.mention.idx = (this.mention.idx - 1 + n) % n; }
        else if (e.key === 'Enter' || e.key === 'Tab') { e.preventDefault(); this.pickMention(this.mention.items[this.mention.idx]); }
        else if (e.key === 'Escape') { e.preventDefault(); this.mention.open = false; }
    },
    pickMention(item) {
        if (!item) return;
        const el = this.$refs.textarea;
        const fin = el.selectionStart ?? this.content.length;
        this.content = this.content.slice(0, this.mention.start) + '@' + item.word + ' ' + this.content.slice(fin);
        this.mention.open = false;
        this.$nextTick(() => { const p = this.mention.start + item.word.length + 2; el.focus(); el.setSelectionRange(p, p); });
    },

    get charCount() { return this.content.length; },
    get charPct()   { return Math.min(100, (this.charCount / 280) * 100); },
    get canSubmit() { return (this.content.trim() || this.files.length || this.tab==='poll') && !this.loading; },

    open_modal() { this.open = true; this.$nextTick(() => this.$refs.textarea?.focus()); },
    close()      { this.stopMedia(); this.open = false; this.reset(); },

    reset() {
        this.content=''; this.type='text'; this.privacy=window.__defaultPrivacy || 'public';
        this.feeling=''; this.feelingEmoji=''; this.bgColor='';
        this.files=[]; this.previews=[]; this.location=''; this.cover=null; this.coverUrl='';
        // On ne remet à zéro que l'enregistrement en cours : zoom, torche, grille, format… gardent leur forme
        // (les écraser laissait « rec.zoom » indéfini et cassait le curseur de zoom à la réouverture du composeur)
        Object.assign(this.rec, { mode: '', state: 'idle', max: 60, secs: 0, facing: 'user', error: '', aspect: 0, torch: false, count: 0 });
        this.trimReset(); this.allowDownload = true;
        this.pollOptions=['','']; this.pollEndsAt=''; this.pollMultiple=false; this.tab='text'; this.loading=false;
        this.videoQuality = 'standard'; this.sujetsOuverts = false;
    },

    isAudioFile(f) { return f.type.startsWith('audio/') || /\.(mp3|wav|wave|m4a|aac|ogg|oga|opus|flac|weba|wma|amr|aif|aiff|mid|midi|3gp|mka|ac3|caf)$/i.test(f.name); },

    onFileChange(e) {
        let newFiles = Array.from(e.target.files || []);
        if (!newFiles.length) return;
        // Audio et vidéo : un seul fichier par publication
        if (this.tab === 'audio' || this.tab === 'video') { this.stopMedia(); newFiles = newFiles.slice(0, 1); this.files = []; }
        const lim = window.__mediaLimits || { image: 10, video: 300, files: 10 };
        const trop = newFiles.filter(f => f.size > (f.type.startsWith('image/') ? lim.image : lim.video) * 1048576);
        if (trop.length) { window.toast?.(`${trop.length > 1 ? trad('Fichiers trop lourds') : trad('Fichier trop lourd')} (maximum ${lim.image} Mo pour une image, ${lim.video} Mo pour une vidéo ou un audio).`, 'error'); newFiles = newFiles.filter(f => !trop.includes(f)); if (!newFiles.length) return; }
        this.files = [...this.files, ...newFiles].slice(0, lim.files);
        this.previews = this.files.map(f => ({ url: '', type: this.isAudioFile(f) ? 'audio' : (f.type || 'image/jpeg'), name: f.name, size: f.size }));
        this.files.forEach((f, i) => {
            const audio = this.isAudioFile(f);
            if (audio || f.type.startsWith('video')) {
                this.previews[i] = { url: URL.createObjectURL(f), type: audio ? 'audio' : f.type, name: f.name, size: f.size };
                return;
            }
            const reader = new FileReader();
            reader.onload = ev => { this.previews[i] = { url: ev.target.result, type: f.type, name: f.name, size: f.size }; };
            reader.readAsDataURL(f);
        });
        const first = this.files[0];
        this.type = this.isAudioFile(first) ? 'audio' : (first.type.startsWith('video') ? 'video' : 'photo');
        if (e.target.value !== undefined) { try { e.target.value = ''; } catch {} }
    },

    removeFile(i) {
        this.files.splice(i, 1);
        this.previews.splice(i, 1);
        if (!this.files.length) this.type = 'text';
    },

    onCoverChange(e) {
        const f = e.target.files?.[0];
        if (!f) return;
        if (!f.type.startsWith('image/')) { window.toast(trad('La pochette doit être une image (JPG, PNG, WebP).'), 'error'); return; }
        this.cover = f;
        this.coverUrl = URL.createObjectURL(f);
        try { e.target.value = ''; } catch {}
    },
    removeCover() { this.cover = null; this.coverUrl = ''; },

    /* ── Enregistrement direct : caméra (vidéo) ou micro (audio), durée maximale au choix ── */
    get recSupported() { return !!(navigator.mediaDevices?.getUserMedia && window.MediaRecorder); },
    get recClock() {
        const f = t => Math.floor(t / 60) + ':' + String(t % 60).padStart(2, '0');
        return f(this.rec.secs) + ' / ' + f(this.rec.max);
    },

    pickMime(video) {
        const list = video
            ? ['video/webm;codecs=vp9,opus', 'video/webm;codecs=vp8,opus', 'video/webm', 'video/mp4']
            : ['audio/webm;codecs=opus', 'audio/webm', 'audio/mp4', 'audio/ogg;codecs=opus'];
        return list.find(m => MediaRecorder.isTypeSupported(m)) || '';
    },

    async openRecorder(mode) {
        this.rec.mode = mode;
        this.rec.error = '';
        this.removeAllFiles();
        if (!this.recSupported) {
            this.rec.state = 'error';
            this.rec.error = trad("Cet appareil ou ce navigateur ne permet pas l'enregistrement. Utilisez « Choisir un fichier ».");
            return;
        }
        await this.startStream();
    },

    async startStream() {
        this.stopStream();
        const video = this.rec.mode === 'video';
        try {
            this._stream = await navigator.mediaDevices.getUserMedia({
                video: video ? {
                    facingMode: this.rec.facing,
                    width: { ideal: this.rec.orient === 'landscape' ? 1280 : 720 }, height: { ideal: this.rec.orient === 'landscape' ? 720 : 1280 },
                    aspectRatio: { ideal: this.rec.orient === 'landscape' ? 16 / 9 : 9 / 16 },
                } : false,
                audio: { echoCancellation: true, noiseSuppression: true },
            });
            const st = video ? (this._stream.getVideoTracks()[0]?.getSettings?.() || {}) : {};
            this.rec.aspect = st.width && st.height ? st.width / st.height : 0;
            this.recCaps();
            this.rec.state = 'ready';
            this.$nextTick(() => {
                const v = this.$refs.recPreview;
                if (v && video) {
                    v.srcObject = this._stream; v.play().catch(() => {});
                    v.onresize = () => { if (v.videoWidth && v.videoHeight) this.rec.aspect = v.videoWidth / v.videoHeight; };
                }
            });
        } catch (e) {
            this.rec.state = 'error';
            const n = e?.name || '';
            this.rec.error = n === 'NotAllowedError' || n === 'SecurityError'
                ? (video ? trad("L'accès à la caméra et au micro est refusé. Autorisez-le dans les réglages du navigateur (icône à gauche de l'adresse), puis réessayez.")
                         : trad("L'accès au micro est refusé. Autorisez-le dans les réglages du navigateur, puis réessayez."))
                : n === 'NotFoundError' || n === 'OverconstrainedError'
                    ? (video ? trad('Aucune caméra ou aucun micro détecté sur cet appareil.') : trad('Aucun micro détecté sur cet appareil.'))
                    : n === 'NotReadableError' ? trad('La caméra ou le micro est déjà utilisé par une autre application.')
                    : trad("Impossible de démarrer l'enregistrement (") + (e?.message || n || 'erreur inconnue') + ').';
        }
    },

    /** Cadre de l'aperçu : exactement les proportions de ce que la caméra filme (portrait ou paysage), sans rien rogner. */
    recFrameStyle() {
        const a = this.rec.aspect > 0.2 && this.rec.aspect < 5 ? this.rec.aspect : (this.rec.orient === 'landscape' ? 16 / 9 : 9 / 16);
        return { aspectRatio: a.toFixed(4), width: 'min(100%, calc(55vh * ' + a.toFixed(4) + '))', margin: '0 auto' };
    },
    get recMismatch() { return (this.rec.state === 'ready' || this.rec.state === 'paused') && this.rec.aspect > 0 && (this.rec.aspect >= 1) !== (this.rec.orient === 'landscape'); },
    async setRecOrient(o) {
        if (!['portrait', 'landscape'].includes(o) || this.rec.orient === o || ['recording', 'paused', 'countdown'].includes(this.rec.state)) return;
        this.rec.orient = o; try { localStorage.setItem('postRecOrient', o); } catch {}
        if (this._stream) await this.startStream();
    },
    /** Lampe torche et zoom : seulement si la caméra de l'appareil les propose. */
    recCaps() {
        const c = this._stream?.getVideoTracks()[0]?.getCapabilities?.() || {};
        this.rec.hasTorch = !!c.torch; this.rec.torch = false;
        if (c.zoom && c.zoom.max > c.zoom.min) { this.rec.zoomMin = c.zoom.min; this.rec.zoomMax = Math.min(c.zoom.max, 10); this.rec.zoomStep = c.zoom.step || 0.1; this.rec.zoom = Math.max(c.zoom.min, 1); }
        else { this.rec.zoomMin = 1; this.rec.zoomMax = 1; this.rec.zoom = 1; }
    },
    async recTorch() {
        const tr = this._stream?.getVideoTracks()[0]; if (!tr || !this.rec.hasTorch) return;
        try { await tr.applyConstraints({ advanced: [{ torch: !this.rec.torch }] }); this.rec.torch = !this.rec.torch; } catch { this.rec.hasTorch = false; }
    },
    async recZoom(z) {
        const tr = this._stream?.getVideoTracks()[0]; if (!tr || this.rec.zoomMax <= this.rec.zoomMin) return;
        z = Math.min(this.rec.zoomMax, Math.max(this.rec.zoomMin, Number(z) || 1));
        try { await tr.applyConstraints({ advanced: [{ zoom: z }] }); this.rec.zoom = z; } catch {}
    },
    setRecDelay(s) { this.rec.delay = s; try { localStorage.setItem('postRecDelay', String(s)); } catch {} },
    pauseRec() {
        if (this.rec.state !== 'recording' || this._mr?.state !== 'recording') return;
        try { this._mr.pause(); } catch { return; }
        clearInterval(this._timer); this.rec.state = 'paused';
    },
    resumeRec() {
        if (this.rec.state !== 'paused' || this._mr?.state !== 'paused') return;
        try { this._mr.resume(); } catch { return; }
        this.rec.state = 'recording';
        clearInterval(this._timer);
        this._timer = setInterval(() => { this.rec.secs++; if (this.rec.secs >= this.rec.max) this.stopRec(); }, 1000);
    },
    async flipCamera() {
        if (this.rec.state === 'recording' || this.rec.state === 'paused' || this.rec.state === 'countdown') return;
        this.rec.facing = this.rec.facing === 'user' ? 'environment' : 'user';
        await this.startStream();
    },

    /** Minuteur (aucun, 3, 5 ou 10 s) puis enregistrement. */
    startRec() {
        if (!this._stream || this.rec.state !== 'ready') return;
        if (!this.rec.delay || this.rec.mode !== 'video') { this.beginRec(); return; }
        this.rec.state = 'countdown'; this.rec.count = this.rec.delay;
        const tick = () => {
            if (this.rec.state !== 'countdown') return;
            if (this.rec.count > 1) { this.rec.count--; this._cd = setTimeout(tick, 1000); } else this.beginRec();
        };
        this._cd = setTimeout(tick, 1000);
    },
    beginRec() {
        const video = this.rec.mode === 'video';
        this._chunks = [];
        this._mime = this.pickMime(video);
        try {
            this._mr = new MediaRecorder(this._stream, {
                ...(this._mime ? { mimeType: this._mime } : {}),
                audioBitsPerSecond: 64000,
                ...(video ? { videoBitsPerSecond: 1200000 } : {}),
            });
        } catch (e) {
            this.rec.state = 'error'; this.rec.error = trad("Ce navigateur ne sait pas enregistrer dans ce format. Utilisez « Choisir un fichier »."); return;
        }
        this._mr.ondataavailable = ev => { if (ev.data && ev.data.size) this._chunks.push(ev.data); };
        this._mr.onstop = () => this.finishRec();
        this._mr.start(1000);
        this.rec.secs = 0;
        this.rec.state = 'recording';
        clearInterval(this._timer);
        this._timer = setInterval(() => {
            this.rec.secs++;
            if (this.rec.secs >= this.rec.max) this.stopRec();
        }, 1000);
    },

    stopRec() {
        clearInterval(this._timer); clearTimeout(this._cd);
        if (this._mr && this._mr.state !== 'inactive') this._mr.stop();
        else if (this.rec.state === 'countdown') this.rec.state = 'ready';
    },

    finishRec() {
        const video = this.rec.mode === 'video';
        const mime = (this._mr?.mimeType || this._mime || (video ? 'video/webm' : 'audio/webm')).split(';')[0];
        const ext = mime.includes('mp4') ? 'mp4' : mime.includes('ogg') ? 'ogg' : 'webm';
        const blob = new Blob(this._chunks, { type: mime });
        this._chunks = [];
        this.stopStream();
        if (!blob.size) { this.rec.state = 'error'; this.rec.error = trad("L'enregistrement est vide, recommencez."); return; }
        const d = new Date();
        const stamp = d.toISOString().slice(0, 19).replace(/[-:T]/g, '');
        const file = new File([blob], (video ? 'video-' : 'vocal-') + stamp + '.' + ext, { type: mime });
        this.files = [file];
        this.previews = [{ url: URL.createObjectURL(file), type: video ? mime : 'audio', name: file.name, size: file.size }];
        this.type = video ? 'video' : 'audio';
        this.rec.state = 'done';
    },

    /** Recommencer : jette l'enregistrement et rouvre la caméra / le micro. */
    async redoRec() { const m = this.rec.mode; this.removeAllFiles(); await this.openRecorder(m); },

    removeAllFiles() { this.files = []; this.previews = []; this.type = 'text'; this.trimReset(); },


    stopStream() { try { this._stream?.getTracks().forEach(t => t.stop()); } catch {} this._stream = null; },
    stopMedia() {
        clearInterval(this._timer);
        if (this._mr && this._mr.state !== 'inactive') { this._mr.onstop = null; try { this._mr.stop(); } catch {} }
        this._mr = null;
        this.stopStream();
        clearTimeout(this._cd);
        if (['recording', 'paused', 'countdown', 'ready', 'error'].includes(this.rec.state)) this.rec.state = 'idle';
    },

    addPollOption() { if (this.pollOptions.length < 6) this.pollOptions.push(''); },
    removePollOption(i) { if (this.pollOptions.length > 2) this.pollOptions.splice(i, 1); },

    async submit() {
        if (!this.canSubmit) return;
        this.loading = true;
        this.barre = { etape: 'publication', pct: 0 };
        const lacher = retenirLaPage();
        try {
            const fd = new FormData();
            fd.append('content', this.content);
            fd.append('type', this.tab === 'poll' ? 'poll' : this.type);
            fd.append('privacy', this.privacy);
            if (this.feeling)    { fd.append('feeling', this.feeling); fd.append('feeling_emoji', this.feelingEmoji); }
            if (this.bgColor)      fd.append('background_color', this.bgColor);
            if (this.location)     fd.append('location_name', this.location);
            this.files.forEach((f, i) => fd.append(`attachments[${i}]`, f));
            if (this.cover && this.type === 'audio') fd.append('audio_cover', this.cover);
            if (this.files.length && ['photo', 'video', 'audio'].includes(this.type)) fd.append('allow_download', this.allowDownload ? '1' : '0');
            if (this.isSensitive) fd.append('is_sensitive', '1');
            if (this.category) fd.append('category', this.category);
            if (this.aUneVideo && this.videoQuality !== 'standard') fd.append('video_quality', this.videoQuality);
            if (this.programmer && this.scheduledAt) fd.append('scheduled_at', this.scheduledAt.replace('T', ' ') + ':00');
            if (this.type === 'video' && this.trimmed) { fd.append('trim_start', this.trim.start.toFixed(2)); fd.append('trim_end', this.trim.end.toFixed(2)); }
            if (this.tab === 'poll') {
                this.pollOptions.filter(o => o.trim()).forEach((o,i) => fd.append(`poll_options[${i}]`, o));
                if (this.pollEndsAt) fd.append('poll_ends_at', this.pollEndsAt);
                if (this.pollMultiple) fd.append('poll_multiple', '1');
            }
            if (!navigator.onLine && window.outbox) {
                // Hors ligne : la publication (texte, photos, vidéo, audio) est gardée et envoyée au retour du réseau
                this.files.forEach((f, i) => { const petit = envoisPost.get(Alpine.raw(f))?.allege(); if (petit) fd.set(`attachments[${i}]`, petit); });
                const parts = [];
                for (const [name, value] of fd.entries()) parts.push({ name, value, filename: value instanceof File ? value.name : undefined });
                await window.outbox.enqueue({ url: '/posts', method: 'POST', form: parts, kind: 'post',
                    label: 'Publication', meta: { preview: (this.content || '').slice(0, 60), files: this.files.length } });
                window.toast(trad('Hors ligne : votre publication partira dès le retour de la connexion.'), 'info');
                this.close();
                return;
            }
            // Les vidéos sont déjà parties (ou finissent de partir) : on ne transmet que leur identifiant
            const fichiers = this.files.map(f => Alpine.raw(f));
            for (const [i, f] of fichiers.entries()) {
                if (!aPreparer(f)) continue;
                const envoi = this.envoiDe(f);
                try {
                    const { id } = await envoi.promesse;
                    fd.delete(`attachments[${i}]`);
                    fd.append(`_televersements[attachments.${i}]`, id);
                } catch (e) {
                    if (e.annule) return;   // fichier retiré ou composeur fermé pendant l'envoi
                    fd.set(`attachments[${i}]`, envoi.allege() || f);   // envoi par morceaux impossible : envoi classique
                }
            }
            if (!this.open) return;
            const depart = this.barre?.pct || 0;
            const r = await publier('/posts', fd, (v) => { this.barre = { etape: v < 1 ? 'envoi' : 'publication', pct: Math.min(99, Math.round(depart + (99 - depart) * v)) }; });
            if (!r.ok) {
                if (r.status === 410) envoisPost.clear();
                // Accept: application/json => Laravel renvoie 422 + JSON au lieu d'une redirection 302 muette.
                throw new Error(r.data.message || trad('Erreur serveur'));
            }
            this.barre = { etape: 'publication', pct: 100 };
            envoisPost.clear();   // consommés par la publication

            window.toast(window.t('post_published') || trad('Publication publiée !'), 'success');
            this.close();
            // Injecter en haut du feed si présent
            const feed = document.getElementById('feed-list');
            if (feed) {
                const post = r.data;
                const el = document.createElement('div');
                el.innerHTML = `<div class="animate-slide-down" id="post-${post.id}"></div>`;
                feed.prepend(el.firstElementChild);
            } else {
                setTimeout(() => location.reload(), 500);
            }
        } catch (err) {
            window.toast(err.message || trad('Erreur lors de la publication'), 'error');
        } finally {
            lacher();
            this.loading = false;
            this.majBarre();
        }
    },
}));

/* ─────────────────────────────────────────────────────────────
   COMPOSANT : PHOTOS ET VIDÉOS D'UNE ANNONCE (sélection multiple, bande de vignettes façon TikTok)
   Chaque choix s'ajoute aux précédents (le navigateur, lui, remplacerait la sélection) ; on voit tout ce qui est choisi,
   on touche une vignette pour l'agrandir, on la retire d'un geste, on choisit laquelle sera la couverture.
───────────────────────────────────────────────────────────── */
Alpine.data('listingMedia', (max = 10, existing = 0) => ({
    max, existing, items: [], sel: 0, note: '',
    get room() { return Math.max(0, this.max - this.existing); },
    add(e) {
        const input = e.target;
        const fresh = Array.from(input.files || []);
        this.note = '';
        let refused = 0;
        for (const f of fresh) {
            const key = f.name + '|' + f.size + '|' + f.lastModified;
            if (this.items.some((it) => it.key === key)) continue;
            if (!(f.type.startsWith('image/') || f.type.startsWith('video/'))) { refused++; continue; }
            if (this.items.length >= this.room) { refused++; continue; }
            this.items.push({ key, file: f, url: URL.createObjectURL(f), video: f.type.startsWith('video/') });
        }
        if (refused) this.note = `Maximum ${this.room} photos ou vidéos : ${refused} fichier${refused > 1 ? 's' : ''} non ajouté${refused > 1 ? 's' : ''}.`;
        if (fresh.length) this.sel = Math.min(this.items.length - 1, Math.max(this.sel, this.items.length - fresh.length));
        try { input.value = ''; } catch {}   // le champ de choix est vidé : le prochain choix s'ajoute au lieu de remplacer
        this.sync();
    },
    /** Remet dans le champ du formulaire toute la sélection cumulée (c'est lui qui est envoyé au serveur). */
    sync() {
        const dt = new DataTransfer();
        this.items.forEach((it) => dt.items.add(it.file));
        this.$refs.input.files = dt.files;
    },
    pick() { this.$refs.picker.click(); },
    remove(i) {
        const it = this.items[i]; if (!it) return;
        try { URL.revokeObjectURL(it.url); } catch {}
        this.items.splice(i, 1);
        this.sel = Math.max(0, Math.min(this.sel > i ? this.sel - 1 : this.sel, this.items.length - 1));
        this.note = ''; this.sync();
    },
    cover(i) {
        const [it] = this.items.splice(i, 1); this.items.unshift(it); this.sel = 0; this.sync();
    },
    move(i, d) {
        const j = i + d; if (j < 0 || j >= this.items.length) return;
        [this.items[i], this.items[j]] = [this.items[j], this.items[i]]; this.sel = j; this.sync();
    },
}));

/* ─────────────────────────────────────────────────────────────
   COMPOSANT : BOUTON S'ABONNER
───────────────────────────────────────────────────────────── */
Alpine.data('followButton', (userId, following, followsMe, friends) => ({
    suivi: following,
    meSuit: followsMe,
    amis: friends,
    busy: false,
    get label() {
        if (this.suivi) return this.amis ? trad('Amis') : trad('Abonné(e)');
        return this.meSuit ? trad('Suivre en retour') : trad("S'abonner");
    },
    async toggle() {
        if (this.busy) return;
        if (this.suivi && !confirm(this.amis ? trad('Vous ne serez plus amis. Continuer ?') : trad('Se désabonner ?'))) return;
        this.busy = true;
        const avant = this.suivi;
        try {
            const d = await act(`/users/${userId}/${avant ? 'unfollow' : 'follow'}`);
            this.suivi = !!d.following;
            this.meSuit = !!d.follows_me;
            this.amis = !!d.friends;
            // Met à jour le compteur affiché sur la page du profil, s'il y est
            const c = document.querySelector(`[data-followers-count="${userId}"]`);
            if (c && d.followers_count !== undefined) c.textContent = d.followers_count;
            if (!avant) window.toast?.(d.friends ? trad('Vous êtes maintenant amis') : trad('Abonnement enregistré'), 'success');
        } catch (e) {
            window.toast?.(e?.message || trad('Action impossible'), 'error');
        }
        this.busy = false;
    },
}));

/* ─────────────────────────────────────────────────────────────
   COMPOSANT : RÉACTIONS
───────────────────────────────────────────────────────────── */
Alpine.data('reactions', (postId, initialType, initialCount) => ({
    postId,
    myReaction:    initialType,
    counts:        { total: initialCount },
    compteurs(d) { if (d.id === this.postId && d.r !== undefined) this.counts = { ...this.counts, total: d.r }; },
    showBar:       false,
    pressTimer:    null,
    // Écran tactile : pas de survol (le « mouseenter » émulé par le toucher refermerait aussitôt la barre)
    touch:         !!(window.matchMedia && window.matchMedia('(hover: none)').matches),
    emojis: [
        { type:'like',  emoji:'👍', label:'J\'aime'   },
        { type:'love',  emoji:'❤️', label:'J\'adore'  },
        { type:'haha',  emoji:'😂', label:'Haha'      },
        { type:'wow',   emoji:'😮', label:'Wouah'     },
        { type:'sad',   emoji:'😢', label:'Triste'    },
        { type:'angry', emoji:'😡', label:'Grrr'      },
        { type:'pray',  emoji:'🙏', label:'Soutien'   },
    ],

    get activeEmoji() {
        const e = this.emojis.find(e => e.type === this.myReaction);
        return e ? e.emoji : '👍';
    },
    get activeLabel() {
        const e = this.emojis.find(e => e.type === this.myReaction);
        return e ? e.label : 'J\'aime';
    },

    startPress() {
        this.longPressed = false;
        this.pressTimer = setTimeout(() => { this.showBar = true; this.longPressed = true; }, 450);
    },
    endPress() { clearTimeout(this.pressTimer); },

    longPressed: false,
    quickReact() {
        clearTimeout(this.pressTimer);
        // Appui long (tactile) : la barre s'est ouverte, ce « clic » de relâchement ne doit pas réagir
        if (this.longPressed) { this.longPressed = false; return; }
        // Écran tactile (pas de survol) : un simple toucher déploie le choix des émotions
        if (this.touch) { this.showBar = !this.showBar; return; }
        this.react(this.myReaction || 'like');
    },

    // Une réaction mise en file hors ligne : l'écran la montre tout de suite (et la garde au rechargement)
    init() {
        window.outbox?.pendingReaction(this.postId).then((p) => { if (p !== undefined) { this.myReaction = p; this.pending = true; } }).catch(() => {});
    },
    pending: false,

    async react(type) {
        this.showBar = false;
        const prev = this.myReaction;
        const next = prev === type ? null : type;
        this.myReaction = next;
        if (!navigator.onLine && window.outbox) {
            // Hors ligne : la réaction est gardée et partira au retour du réseau (une seule par publication)
            this.counts = { ...this.counts, total: Math.max(0, (this.counts.total || 0) + (next ? (prev ? 0 : 1) : -1)) };
            this.pending = true;
            this.$dispatch('reactions-changed', { postId: this.postId, total: this.counts.total });
            try {
                await window.outbox.enqueue({ url: `/posts/${this.postId}/react`, method: 'POST', json: { type },
                    kind: 'reaction', label: 'Réaction', meta: { postId: this.postId, type: next }, replaceKey: `reaction:${this.postId}` });
                window.toast?.(trad('Hors ligne : votre réaction partira dès le retour de la connexion.'), 'info');
            } catch { this.myReaction = prev; window.toast?.(trad('Réaction impossible'), 'error'); }
            return;
        }
        try {
            const r = await fetch(`/posts/${this.postId}/react`, {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': window.csrfToken },
                body: JSON.stringify({ type }),
            });
            if (!r.ok) throw new Error('react');
            const d = await r.json();
            this.pending = false;
            this.counts = { total: d.total ?? 0, ...(d.counts || {}) };
            this.$dispatch('reactions-changed', { postId: this.postId, total: d.total ?? 0 });
        } catch { this.myReaction = prev; window.toast?.(trad('Réaction impossible'), 'error'); }
    },
}));

/* Mots réservés des mentions de groupe (miroir de App\Support\MentionGroups::TOKENS) */
window.MENTION_GROUPS = ['amis','friends','abonnes','followers','public','tous','everyone','alaune'];

/* Texte → HTML sûr (échappé, puis #hashtags, @mentions et liens) — miroir de App\Support\RichText */
window.richText = function(text) {
    const esc = (t) => String(t ?? '').replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#039;');
    let html = esc(text);
    html = html.replace(/(^|[^\w"=/])(https?:\/\/[^\s<]+[^\s<.,;:!?)\]'"])/giu, (m, pre, url) => `${pre}<a href="${url}" target="_blank" rel="nofollow noopener noreferrer ugc" class="text-primary hover:underline break-all">${url}</a>`);
    return html.split(/(<a\b.*?<\/a>)/gis).map((part, i) => i % 2 ? part : part
        .replace(/(^|[^\w&])#([\p{L}\p{N}_]{1,60})/gu, (m, pre, t) => `${pre}<a href="/hashtag/${t.toLowerCase()}" class="text-primary hover:underline">#${t}</a>`)
        .replace(/(^|[^\w@])@([A-Za-z0-9._]{3,50})/g, (m, pre, n) => {
            const nom = n.replace(/\.+$/, '');
            if (window.MENTION_GROUPS.includes(nom.toLowerCase())) return `${pre}<span class="mention-group" title=trad("Mention de groupe")>@${nom}</span>${n.slice(nom.length)}`;
            return `${pre}<a href="/${nom}" class="text-primary font-medium hover:underline">@${n}</a>`;
        })
    ).join('').replace(/\n/g, '<br>');
};

/* ─────────────────────────────────────────────────────────────
   COMPOSANT : FIL DE COMMENTAIRES (2 niveaux, réactions, édition, épinglage)
───────────────────────────────────────────────────────────── */
Alpine.data('commentThread', (postId, meId, total, canComment) => ({
    postId, meId, total, canComment,
    items: [], loaded: false, loading: false, page: 1, last: 1,
    text: '', sending: false,
    replyTo: null, replyText: '',
    editing: null, editText: '',
    panneau: null,   // champ pour lequel le panneau emojis / stickers / GIF est ouvert : 'text' ou 'replyText'
    reactionTypes: [['like','👍'],['love','❤️'],['haha','😂'],['wow','😮'],['sad','😢'],['angry','😡']],
    pickerFor: null,

    rich(t) { return window.richText(t); },

    /* Autocomplétion des @mentions dans les commentaires et réponses (champ : 'text' ou 'replyText') */
    mention: { open: false, items: [], start: 0, idx: 0, q: '', field: 'text' },
    _mentionTimer: null,

    detectMention(el, field) {
        const pos = el.selectionStart ?? this[field].length;
        const m = this[field].slice(0, pos).match(/(?:^|[^\w@])@([A-Za-z0-9._]{2,30})$/);
        if (!m) { this.mention.open = false; return; }
        const q = m[1].toLowerCase();
        Object.assign(this.mention, { q, start: pos - q.length - 1, idx: 0, field });
        clearTimeout(this._mentionTimer);
        this._mentionTimer = setTimeout(async () => {
            try {
                const r = await fetch('/search/suggest?q=' + encodeURIComponent(q), { headers: { 'Accept': 'application/json' } });
                if (!r.ok || this.mention.q !== q) return;
                const d = await r.json();
                this.mention.items = (d.users || []).filter(u => u.username).slice(0, 6).map(u => ({ word: u.username, label: `${u.first_name} ${u.last_name}`.trim(), hint: '@' + u.username, avatar: u.avatar_url }));
                this.mention.open = this.mention.items.length > 0;
            } catch {}
        }, 200);
    },

    mentionKey(e) {
        if (!this.mention.open) return false;
        const n = this.mention.items.length;
        if (e.key === 'ArrowDown') { e.preventDefault(); this.mention.idx = (this.mention.idx + 1) % n; }
        else if (e.key === 'ArrowUp') { e.preventDefault(); this.mention.idx = (this.mention.idx - 1 + n) % n; }
        else if (e.key === 'Enter' || e.key === 'Tab') { e.preventDefault(); this.pickMention(this.mention.items[this.mention.idx]); }
        else if (e.key === 'Escape') { e.preventDefault(); this.mention.open = false; }
        else return false;
        return true;
    },

    pickMention(item) {
        if (!item) return;
        const f = this.mention.field;
        const fin = this.mention.start + 1 + this.mention.q.length;
        this[f] = this[f].slice(0, this.mention.start) + '@' + item.word + ' ' + this[f].slice(fin);
        this.mention.open = false;
    },

    /* ── Emojis, stickers et GIF : le panneau s'ouvre sous le champ concerné ── */
    basculerPanneau(champ) {
        const fermer = this.panneau === champ;
        this.$root.querySelectorAll('[data-expr]').forEach((p) => window.attasaExpressions.fermer(p));
        this.panneau = fermer ? null : champ;
        if (fermer) return;
        document.activeElement?.blur?.();
        this.$nextTick(() => {
            const cible = champ === 'text' ? '[data-expr="text"]' : `[data-expr="${this.replyTo}"]`;
            window.attasaExpressions.ouvrir(this.$root.querySelector(cible));
        });
    },
    fermerPanneau() {
        if (!this.panneau) return;
        this.panneau = null;
        this.$root.querySelectorAll('[data-expr]').forEach((p) => window.attasaExpressions.fermer(p));
    },
    emojiDans(champ, emoji) { this[champ] = (this[champ] + emoji).slice(0, 8000); },

    async open() {
        if (!this.loaded) await this.load();
        if (window._commenter === this.postId) { window._commenter = null; window.attasaVoirCommentaire?.(this.$root); }
    },

    /* En direct : le nombre de commentaires a bougé ailleurs, le fil ouvert se complète tout seul */
    vu: total, _direct: null,
    compteurs(d) {
        if (d.id !== this.postId || d.c === undefined || d.c === this.vu) return;
        this.vu = d.c;
        if (!this.loaded) return;
        clearTimeout(this._direct);
        this._direct = setTimeout(() => this.rafraichir(), 400);
    },
    async rafraichir() {
        if (this.loading || this.sending) return;
        try {
            const d = await window.act(`/posts/${this.postId}/comments?page=1`, 'GET', null, { silent: true });
            const connus = new Map(this.items.map((c) => [c.id, c]));
            const neufs = [];
            const presents = new Set(d.data.map((c) => c.id));
            const plusAncien = Math.min(...d.data.filter((c) => !c.is_pinned).map((c) => c.id), Infinity);
            for (const c of d.data) {
                const ici = connus.get(c.id);
                if (!ici) { neufs.push({ ...c, replies: [], showReplies: false, repliesLoaded: false }); continue; }
                const reponses = ici.replies_count;
                Object.assign(ici, { content: c.content, edited: c.edited, reactions_total: c.reactions_total, reactions: c.reactions, replies_count: c.replies_count, is_pinned: c.is_pinned });
                if (ici.showReplies && reponses !== c.replies_count) ici.replies = await window.act(`/comments/${c.id}/replies`, 'GET', null, { silent: true });
                else if (reponses !== c.replies_count) ici.repliesLoaded = false;
            }
            // Supprimé ailleurs : ce qui devrait figurer dans cette première page et n'y est plus
            this.items = this.items.filter((c) => c.pending || presents.has(c.id) || (d.last_page > 1 && c.id < plusAncien));
            if (neufs.length) this.items.unshift(...neufs);
            this.last = d.last_page; this.total = d.total ?? this.total;
        } catch { /* le prochain changement réessaiera */ }
    },

    async load(more = false) {
        if (this.loading) return;
        this.loading = true;
        try {
            const page = more ? this.page + 1 : 1;
            const d = await window.act(`/posts/${this.postId}/comments?page=${page}`, 'GET', null, { silent: !navigator.onLine });
            const rows = d.data.map(c => ({ ...c, replies: [], showReplies: false, repliesLoaded: false }));
            this.items = more ? this.items.concat(rows) : rows;
            this.page = d.current_page; this.last = d.last_page; this.total = d.total ?? this.total;
            this.canComment = d.can_comment;
            // Commentaires écrits hors ligne et pas encore partis : ils restent visibles en tête
            if (!more && window.outbox) {
                const waiting = await window.outbox.pendingComments(this.postId).catch(() => []);
                for (const w of waiting.reverse()) this.items.unshift(this.pendingRow(w.content, w.id, w.sticker));
            }
            this.loaded = true;
        } catch { /* sans réseau et jamais ouverts : ils se chargeront au retour de la connexion */
        } finally { this.loading = false; }
    },

    find(id) {
        for (const c of this.items) {
            if (c.id === id) return { c, list: this.items, parent: null };
            const r = c.replies.find(x => x.id === id);
            if (r) return { c: r, list: c.replies, parent: c };
        }
        return null;
    },

    /* Un sticker ou un GIF part tout seul : le texte en cours d'écriture reste dans le champ. */
    async submit(sticker = null) {
        const content = sticker ? '' : this.text.trim();
        if ((!content && !sticker) || this.sending) return;
        this.sending = true;
        const corps = sticker ? { sticker_id: sticker.id } : { content };
        try {
            if (!navigator.onLine && window.outbox) {
                // Hors ligne : le commentaire s'affiche tout de suite, marqué « en attente », et part au retour du réseau
                await window.outbox.enqueue({ url: `/posts/${this.postId}/comments`, method: 'POST', json: corps,
                    kind: 'comment', label: 'Commentaire', meta: { postId: this.postId, sticker: sticker ? { url: sticker.url, kind: sticker.kind } : null } });
                this.items.unshift(this.pendingRow(content, 'pending-' + Date.now(), sticker));
                if (!sticker) this.text = '';
                this.total++; this.fermerPanneau();
                this.$dispatch('comments-changed', { postId: this.postId, total: this.total });
                window.toast?.(trad('Hors ligne : votre commentaire partira dès le retour de la connexion.'), 'info');
                return;
            }
            const c = await window.act(`/posts/${this.postId}/comments`, 'POST', corps);
            this.items.unshift({ ...c, replies: [], showReplies: false, repliesLoaded: true });
            if (!sticker) this.text = '';
            this.total++; this.fermerPanneau();
            this.$dispatch('comments-changed', { postId: this.postId, total: this.total });
        } finally { this.sending = false; }
    },

    /** Commentaire écrit hors ligne, affiché en attendant son envoi. */
    pendingRow(content, id, sticker = null) {
        const me = document.querySelector('meta[name="auth-user-name"]')?.content || 'Vous';
        return { id, content, pending: true, gif_url: sticker?.kind === 'gif' ? sticker.url : null, sticker_url: sticker?.kind === 'sticker' ? sticker.url : null, replies: [], showReplies: false, repliesLoaded: true, reactions_total: 0, my_reaction: null,
            user: { id: this.meId, name: me, url: '#', avatar: document.querySelector('[data-me-avatar]')?.getAttribute('src') || '/images/default-avatar.svg' },
            created_human: 'à l\'instant', can_edit: false, can_delete: false, can_pin: false, can_video_reply: false };
    },

    startReply(c, mention = null) {
        this.fermerPanneau();
        this.replyTo = c.parent_id || c.id;
        this.replyText = mention ? `@${mention} ` : '';
        this.$nextTick(() => document.getElementById(`reply-input-${this.postId}`)?.focus());
    },

    async submitReply(sticker = null) {
        const content = sticker ? '' : this.replyText.trim();
        if ((!content && !sticker) || this.sending) return;
        this.sending = true;
        try {
            const parent = this.items.find(c => c.id === this.replyTo);
            const r = await window.act(`/posts/${this.postId}/comments`, 'POST', { ...(sticker ? { sticker_id: sticker.id } : { content }), parent_id: this.replyTo });
            if (parent) {
                if (!parent.repliesLoaded) await this.toggleReplies(parent, true);
                if (!parent.replies.find(x => x.id === r.id)) parent.replies.push(r);
                parent.replies_count = parent.replies.length; parent.showReplies = true;
            }
            this.fermerPanneau(); this.replyTo = null; this.replyText = ''; this.total++;
            this.$dispatch('comments-changed', { postId: this.postId, total: this.total });
        } finally { this.sending = false; }
    },

    async toggleReplies(c, force = false) {
        if (!force && c.showReplies) { c.showReplies = false; return; }
        if (!c.repliesLoaded) {
            c.replies = await window.act(`/comments/${c.id}/replies`, 'GET');
            c.repliesLoaded = true;
        }
        c.showReplies = true;
    },

    async react(c, type) {
        this.pickerFor = null;
        const d = await window.act(`/comments/${c.id}/react`, 'POST', { type });
        c.my_reaction = d.my_reaction; c.reactions_total = d.total; c.reactions = d.counts;
    },

    startEdit(c) { this.editing = c.id; this.editText = c.content || ''; },

    async saveEdit(c) {
        const content = this.editText.trim();
        if (!content) return;
        const d = await window.act(`/comments/${c.id}`, 'PUT', { content });
        c.content = d.content; c.edited = true; this.editing = null;
    },

    async remove(c) {
        if (!confirm(trad('Supprimer ce commentaire ?'))) return;
        await window.act(`/comments/${c.id}`, 'DELETE');
        const f = this.find(c.id);
        if (!f) return;
        const removed = 1 + (f.parent ? 0 : (c.replies_count || 0));
        f.list.splice(f.list.indexOf(f.c), 1);
        if (f.parent) f.parent.replies_count = Math.max(0, (f.parent.replies_count || 1) - 1);
        this.total = Math.max(0, this.total - removed);
        this.$dispatch('comments-changed', { postId: this.postId, total: this.total });
    },

    async togglePin(c) {
        await window.act(`/comments/${c.id}/${c.is_pinned ? 'unpin' : 'pin'}`, 'POST');
        await this.load();
    },

    report(c) { window.reportContent('App\\Models\\Comment', c.id); },
}));

/* ─────────────────────────────────────────────────────────────
   COMPOSANT : ÉDITION / PARTAGE D'UNE PUBLICATION
───────────────────────────────────────────────────────────── */
Alpine.data('postManager', (init) => ({
    postId: init.id,
    content: init.content || '',
    editedAt: init.editedAt || null,
    privacy: init.privacy || 'friends',
    commentsDisabled: !!init.commentsDisabled,
    reactionsDisabled: !!init.reactionsDisabled,
    allowDownload: init.allowDownload !== false,
    canChangePrivacy: !!init.canChangePrivacy,
    selLists: init.lists || [],
    selExcept: init.except || [],
    myLists: null,
    editOpen: false, shareOpen: false, saving: false,
    shareText: '', sharePrivacy: init.defaultPrivacy || window.__defaultPrivacy || 'public',
    saved: !!init.saved,

    async openEdit() {
        this.editOpen = true;
        if (this.canChangePrivacy && this.myLists === null) {
            try { this.myLists = await window.act('/friends/lists/mine', 'GET', null, { silent: true }); } catch { this.myLists = []; }
        }
    },

    toggleIn(arr, id) { const i = arr.indexOf(id); i === -1 ? arr.push(id) : arr.splice(i, 1); },

    async saveEdit() {
        if (this.saving) return;
        if (this.privacy === 'custom' && !this.selLists.length && !this.selExcept.length) {
            return window.toast(trad('Choisissez au moins une liste pour une audience personnalisée'), 'warning');
        }
        this.saving = true;
        try {
            const body = { content: this.content, comments_disabled: this.commentsDisabled, reactions_disabled: this.reactionsDisabled, allow_download: this.allowDownload };
            if (this.canChangePrivacy) {
                body.privacy = this.privacy;
                if (this.privacy === 'custom') body.privacy_custom = { lists: this.selLists, except: this.selExcept };
            }
            await window.act(`/posts/${this.postId}`, 'PUT', body);
            this.editedAt = new Date().toISOString();
            this.editOpen = false;
            this.$dispatch('post-updated', { content: this.content, privacy: this.privacy, commentsDisabled: this.commentsDisabled, reactionsDisabled: this.reactionsDisabled });
            window.toast(trad('Publication modifiée'), 'success');
        } finally { this.saving = false; }
    },

    async share() {
        if (this.saving) return;
        this.saving = true;
        try {
            await window.act(`/posts/${this.postId}/share`, 'POST', { message: this.shareText || null, privacy: this.sharePrivacy });
            this.shareOpen = false; this.shareText = '';
            window.toast(trad('Publication partagée sur votre profil'), 'success');
        } finally { this.saving = false; }
    },

    /* Partager la publication dans ma story : elle y paraît en carte cliquable, 24 h durant */
    async partagerDansStory() {
        if (this.saving) return;
        this.saving = true;
        try {
            const fd = new FormData();
            fd.set('type', 'text');
            fd.set('shared_post_id', this.postId);
            fd.set('background_color', '#111318');
            fd.set('privacy', 'friends');
            const r = await fetch('/stories', {
                method: 'POST', body: fd, credentials: 'same-origin',
                headers: { Accept: 'application/json', 'X-CSRF-TOKEN': document.querySelector('meta[name=csrf-token]')?.content || '' },
            });
            const d = await r.json().catch(() => ({}));
            if (!r.ok) throw new Error(d.message || trad("Le partage n'a pas abouti"));
            this.showShareMenu = false;
            window.toast(trad('Partagée dans votre story'), 'success');
        } catch (e) {
            window.toast(e.message || trad('Réseau indisponible'), 'error');
        } finally { this.saving = false; }
    },

    async remove() {
        if (!confirm(trad('Supprimer définitivement cette publication ?'))) return;
        await window.act(`/posts/${this.postId}`, 'DELETE');
        document.getElementById(`post-${this.postId}`)?.remove();
        window.toast(trad('Publication supprimée'), 'success');
    },

    async toggleSave() {
        const d = await window.act(`/posts/${this.postId}/save`, this.saved ? 'DELETE' : 'POST');
        this.saved = !!d.saved;
        window.toast(this.saved ? trad('Ajoutée à vos favoris ⭐') : trad('Retirée de vos favoris'), 'success');
    },

    async hide() {
        await window.act(`/posts/${this.postId}/hide`, 'POST');
        document.getElementById(`post-${this.postId}`)?.remove();
        window.toast(trad('Publication masquée'), 'success');
    },
}));

registerMessagerie(Alpine);
registerExpressions(Alpine);

/* ─────────────────────────────────────────────────────────────
   COMPOSANT : ÉDITEUR DE PHOTO (profil / couverture de page ou de groupe)
   Comme sur Facebook : on choisit une photo, on la déplace et on zoome dans le cadre, puis on enregistre.
───────────────────────────────────────────────────────────── */
Alpine.data('imageEditor', () => ({
    open: false, kind: 'cover', title: '', url: '', removeUrl: '', field: 'cover', hasImage: false,
    img: null, iw: 0, ih: 0, zoom: 1, x: 0, y: 0, fw: 0, fh: 0, busy: false, err: '', _drag: null,
    get isCover() { return this.kind === 'cover'; },
    get aspect() { return this.isCover ? 820 / 312 : 1; },
    get scale() { return this.img ? Math.max(this.fw / this.iw, this.fh / this.ih) * this.zoom : 1; },
    show(d) {
        this.kind = d.kind; this.field = d.kind === 'cover' ? 'cover' : 'avatar';
        this.title = d.title || (d.kind === 'cover' ? trad('Photo de couverture') : trad('Photo de profil'));
        this.url = d.url; this.removeUrl = d.removeUrl || ''; this.hasImage = !!d.hasImage;
        this.img = null; this.err = ''; this.zoom = 1; this.busy = false; this.open = true;
        this.$nextTick(() => this.measure());
    },
    close() { this.open = false; if (this.img?.src) URL.revokeObjectURL(this.img.src); this.img = null; },
    measure() { const f = this.$refs.frame; if (!f) return; this.fw = f.clientWidth; this.fh = Math.round(this.fw / this.aspect); },
    pick(e) {
        const f = e.target.files?.[0]; e.target.value = ''; if (!f) return;
        if (!/^image\//.test(f.type)) { this.err = trad('Choisissez une image (JPG, PNG ou WebP).'); return; }
        if (f.size > 12 * 1024 * 1024) { this.err = trad('Cette image dépasse 12 Mo.'); return; }
        this.err = '';
        const im = new Image();
        im.onload = () => { this.measure(); this.iw = im.naturalWidth; this.ih = im.naturalHeight; this.img = im; this.zoom = 1; this.center(); };
        im.onerror = () => { this.err = trad("Impossible de lire cette image."); };
        im.src = URL.createObjectURL(f);
    },
    center() { this.x = (this.fw - this.iw * this.scale) / 2; this.y = (this.fh - this.ih * this.scale) / 2; this.clamp(); },
    clamp() {
        const w = this.iw * this.scale, h = this.ih * this.scale;
        this.x = Math.min(0, Math.max(this.fw - w, this.x)); this.y = Math.min(0, Math.max(this.fh - h, this.y));
    },
    setZoom(z) {
        // le zoom garde le centre du cadre
        const cx = (this.fw / 2 - this.x) / this.scale, cy = (this.fh / 2 - this.y) / this.scale;
        this.zoom = Number(z); this.x = this.fw / 2 - cx * this.scale; this.y = this.fh / 2 - cy * this.scale; this.clamp();
    },
    down(e) { if (!this.img) return; this._drag = { px: e.clientX, py: e.clientY, x: this.x, y: this.y }; e.currentTarget.setPointerCapture?.(e.pointerId); },
    move(e) { if (!this._drag) return; this.x = this._drag.x + e.clientX - this._drag.px; this.y = this._drag.y + e.clientY - this._drag.py; this.clamp(); },
    up() { this._drag = null; },
    imgStyle() { return this.img ? `position:absolute;left:0;top:0;max-width:none;width:${this.iw * this.scale}px;height:${this.ih * this.scale}px;transform:translate(${this.x}px,${this.y}px);touch-action:none;user-select:none` : 'display:none'; },
    async save() {
        if (!this.img || this.busy) return;
        this.busy = true; this.err = '';
        try {
            const outW = this.isCover ? 1640 : 800, outH = Math.round(outW / this.aspect);
            const c = document.createElement('canvas'); c.width = outW; c.height = outH;
            const s = this.scale;
            c.getContext('2d').drawImage(this.img, -this.x / s, -this.y / s, this.fw / s, this.fh / s, 0, 0, outW, outH);
            const blob = await new Promise(r => c.toBlob(r, 'image/jpeg', 0.9));
            const fd = new FormData(); fd.append(this.field, blob, this.field + '.jpg');
            const r = await fetch(this.url, { method: 'POST', headers: { 'X-CSRF-TOKEN': window.csrfToken, 'Accept': 'application/json' }, body: fd });
            const d = await r.json().catch(() => ({}));
            if (!r.ok) { this.err = d.message || (d.errors ? Object.values(d.errors)[0][0] : trad("L'envoi a échoué, réessayez.")); this.busy = false; return; }
            this.apply(d[this.isCover ? 'cover_url' : 'avatar_url']);
            toast(this.isCover ? trad('Photo de couverture mise à jour') : trad('Photo de profil mise à jour'), 'success');
            this.close();
        } catch (e) { this.err = trad("L'envoi a échoué, réessayez."); }
        this.busy = false;
    },
    async remove() {
        if (!this.removeUrl || this.busy || !confirm(trad('Supprimer cette photo ?'))) return;
        this.busy = true;
        try {
            const r = await fetch(this.removeUrl, { method: 'DELETE', headers: { 'X-CSRF-TOKEN': window.csrfToken, 'Accept': 'application/json' } });
            const d = await r.json().catch(() => ({}));
            if (!r.ok) { this.err = d.message || trad('Suppression impossible.'); this.busy = false; return; }
            this.apply(d[this.isCover ? 'cover_url' : 'avatar_url']); toast(trad('Photo supprimée'), 'success'); this.close();
        } catch { this.err = trad('Suppression impossible.'); }
        this.busy = false;
    },
    /** Met à jour toutes les images de la page qui montrent cette photo, sans recharger. */
    apply(url) {
        if (!url) return;
        const bust = url + (url.includes('?') ? '&' : '?') + 'v=' + Date.now();
        document.querySelectorAll(`[data-img="${this.field}"]`).forEach(i => { i.src = bust; });
        window.dispatchEvent(new CustomEvent('image-updated', { detail: { field: this.field, url: bust } }));
    },
}));

/* ─────────────────────────────────────────────────────────────
   COMPOSANT : RECHERCHE GLOBALE
───────────────────────────────────────────────────────────── */
Alpine.data('globalSearch', () => ({
    query:           '',
    suggestions:     { listings: [], users: [], pages: [], groups: [], hashtags: [] },
    showSuggestions: false,
    loading:         false,
    _timer:          null,

    async fetchSuggestions() {
        if (this.query.length < 2 || window.isGuest) { this.showSuggestions = false; return; }
        clearTimeout(this._timer);
        this._timer = setTimeout(async () => {
            this.loading = true;
            this.showSuggestions = true;
            try {
                const r = await fetch(`/search/suggest?q=${encodeURIComponent(this.query)}`);
                this.suggestions = await r.json();
            } catch {}
            this.loading = false;
        }, 200);
    },

    goSearch() {
        if (this.query.trim()) window.location = `${window.isGuest ? '/recherche' : '/search'}?q=${encodeURIComponent(this.query)}`;
    },
}));

/* ─────────────────────────────────────────────────────────────
   COMPOSANT : STORY VIEWER
───────────────────────────────────────────────────────────── */
Alpine.data('storyViewer', (stories) => ({
    stories:   stories || [],
    // Drapeau explicite : sans lui, « group » était vrai dès qu'une story
    // existait, donc le lecteur s'ouvrait seul au chargement du fil et le
    // bouton fermer ne le refermait pas.
    isOpen:    false,
    groupIdx:  0,
    storyIdx:  0,
    progress:  0,
    playing:   true,
    // Durée d'affichage d'un statut : 30 s (photo, texte) ; une vidéo tient sa vraie durée, ramenée entre 30 et 90 s
    duration:  30000,
    curDur:    30000,
    _timer:    null,

    replyText: '',
    replySent: false,

    async sendReply(emoji = null) {
        const content = this.replyText.trim();
        if (!emoji && !content) return;
        const r = await fetch(`/stories/${this.story.id}/reply`, {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': window.csrfToken },
            body: JSON.stringify(emoji ? { emoji } : { content }),
        });
        if (r.ok) { this.replyText = ''; this.replySent = true; setTimeout(() => this.replySent = false, 1500); }
        else window.toast?.(trad('Réponse non envoyée'), 'error');
    },

    vues: { ouvert: false, total: null, liste: [], erreur: false },

    /** Qui a vu mon statut : liste fraîche demandée au serveur à chaque ouverture, lecture en pause. */
    async ouvrirVues() {
        const st = this.story;
        this.playing = false;
        this.vues = { ouvert: true, total: null, liste: [], erreur: false };
        try {
            const r = await fetch(`/stories/${st.id}/viewers`, { headers: { Accept: 'application/json' }, cache: 'no-store' });
            if (!r.ok) throw new Error(r.status);
            const d = await r.json();
            st.views_count = d.total;
            Object.assign(this.vues, { total: d.total, liste: d.viewers });
        } catch (e) { this.vues.erreur = true; }
    },

    fermerVues() {
        this.vues.ouvert = false;
        this.playing = true;
    },

    async repartager() {
        const st = this.story;
        this.playing = false;
        if (window.confirm(trad('Ajouter ce statut au vôtre ? Il restera visible 24 h.'))) {
            const r = await fetch(`/stories/${st.id}/reshare`, { method: 'POST', headers: jsonHeaders() }).catch(() => null);
            if (r?.ok) { st.repartage = true; window.toast?.(trad('Ajouté à votre statut'), 'success'); }
            else window.toast?.(trad('Ce statut ne peut pas être repartagé.'), 'error');
        }
        this.playing = true;
    },

    /** Ouvre une mise à la une (à la une du profil) dans le même lecteur. */
    async openHighlight(id) {
        const r = await fetch(`/highlights/${id}`, { headers: { 'Accept': 'application/json' } });
        if (!r.ok) return window.toast?.(trad('Contenu indisponible'), 'error');
        const d = await r.json();
        this.stories = [{ user: d.user, stories: d.stories, is_highlight: true }];
        this.open(0, 0);
    },

    get group()   { return this.stories[this.groupIdx] || null; },
    get story()   { return this.group?.stories?.[this.storyIdx] || null; },
    get isLast()  { return this.groupIdx >= this.stories.length - 1 && this.storyIdx >= (this.group?.stories?.length || 1) - 1; },
    get isFirst() { return this.groupIdx === 0 && this.storyIdx === 0; },

    init() {
        // Garde les médias des stories pour le mode hors ligne (jamais lus ici : pas de son, aucune vidéo créée)
        const items = [];
        for (const g of this.stories) for (const st of (g.stories || [])) {
            if (st.media_url) items.push({ url: st.media_url, kind: st.type === 'video' ? 'video' : 'image' });
        }
        if (items.length) window.dispatchEvent(new CustomEvent('offline-precache', { detail: items.slice(0, 40) }));
    },

    open(gi, si = 0) {
        this.groupIdx = gi; this.storyIdx = si;
        this.isOpen = true;
        this.startTimer();
        document.body.style.overflow = 'hidden';
    },

    close() {
        clearInterval(this._timer);
        this.isOpen = false;
        this.vues.ouvert = false;
        this.playing = true;
        // Coupe tout son restant (la vidéo disparaît du DOM avec x-if, ceci est une sécurité)
        document.querySelectorAll('.story-viewer-backdrop video').forEach(v => { try { v.pause(); v.removeAttribute('src'); v.load(); } catch (e) {} });
        this.progress = 0;
        document.body.style.overflow = '';
        this.$dispatch('story-closed');
    },

    startTimer() {
        clearInterval(this._timer);
        this.progress = 0;
        this.playing = true;          // un statut qu'on vient d'ouvrir n'est jamais en pause
        this.vues.ouvert = false;
        this.replyText = '';
        // Vidéo : la durée réelle (bornée à 30–90 s) remplace les 30 s par défaut dès qu'elle est connue (@loadedmetadata)
        this.curDur = this.duration;
        const step = 50;
        let elapsed = 0;
        this._timer = setInterval(() => {
            if (!this.playing) return;
            elapsed += step;
            this.progress = Math.min(100, (elapsed / this.curDur) * 100);
            if (elapsed >= this.curDur) this.next();
        }, step);
        // Marquer comme vu
        if (this.story?.id && navigator.onLine) {
            const st = this.story;
            fetch(`/stories/${st.id}/view`, {
                method: 'POST', headers: { 'X-CSRF-TOKEN': window.csrfToken },
            }).then((r) => (r.ok ? r.json() : null)).then((d) => { if (d) st.views_count = d.views_count; }).catch(() => {});
        }
    },

    next() {
        if (this.storyIdx < (this.group?.stories?.length || 1) - 1) {
            this.storyIdx++; this.startTimer();
        } else if (this.groupIdx < this.stories.length - 1) {
            this.groupIdx++; this.storyIdx = 0; this.startTimer();
        } else {
            this.close();
        }
    },

    prev() {
        if (this.storyIdx > 0) { this.storyIdx--; }
        else if (this.groupIdx > 0) { this.groupIdx--; this.storyIdx = this.group.stories.length - 1; }
        else if (this.$refs.videoEl) { this.$refs.videoEl.currentTime = 0; }   // tout premier statut : on le revoit
        this.startTimer();
    },

    /* Personne suivante / précédente (glissement horizontal) */
    nextGroup() {
        if (this.groupIdx >= this.stories.length - 1) return this.close();
        this.groupIdx++; this.storyIdx = 0; this.startTimer();
    },

    prevGroup() {
        if (this.groupIdx > 0) this.groupIdx--;
        this.storyIdx = 0; this.startTimer();
    },

    /* Gestes sur l'image : toucher à gauche / à droite, garder le doigt (pause), glisser, tirer vers le bas (fermer) */
    _appui: null,

    appui(e) {
        if (e.button > 0 || e.target.closest('a,button,input')) return;
        const champ = document.activeElement;
        if (champ?.matches?.('input,textarea')) { champ.blur(); return; }   // en train de répondre : on range le clavier
        const a = { x: e.clientX, y: e.clientY, zone: e.currentTarget, lecture: this.playing, long: false };
        a.minuteur = setTimeout(() => { a.long = true; this.playing = false; }, 250);
        this._appui = a;
    },

    relache(e) {
        const a = this._appui;
        if (!a) return;
        this.annuleAppui();
        const dx = e.clientX - a.x, dy = e.clientY - a.y;
        if (Math.abs(dx) > 50 && Math.abs(dx) > Math.abs(dy)) return dx < 0 ? this.nextGroup() : this.prevGroup();
        if (dy > 80 && dy > Math.abs(dx)) return this.close();
        if (a.long || Math.abs(dx) > 12 || Math.abs(dy) > 12) return;
        const r = a.zone.getBoundingClientRect();
        return e.clientX - r.left < r.width / 3 ? this.prev() : this.next();
    },

    annuleAppui() {
        const a = this._appui;
        if (!a) return;
        clearTimeout(a.minuteur);
        if (a.long) this.playing = a.lecture;
        this._appui = null;
    },

    togglePause() {
        this.playing = !this.playing;
    },
}));

/* ─────────────────────────────────────────────────────────────
   LIVEKIT : helpers communs (lives + appels)
   Le SDK est chargé à la demande (chunk séparé) : il n'alourdit pas les autres pages.
───────────────────────────────────────────────────────────── */
// X-Socket-ID : Laravel n'envoie pas les diffusions « toOthers » à l'onglet qui a émis la requête (pas de doublon d'affichage)
const jsonHeaders = () => ({ 'Content-Type': 'application/json', 'Accept': 'application/json', 'X-CSRF-TOKEN': window.csrfToken, ...(window.Echo?.socketId?.() ? { 'X-Socket-ID': window.Echo.socketId() } : {}) });

async function postJson(url, body) {
    const r = await fetch(url, { method: 'POST', headers: jsonHeaders(), body: JSON.stringify(body || {}), credentials: 'same-origin' });
    const data = await r.json().catch(() => ({}));
    return { ok: r.ok, status: r.status, data };
}

/**
 * Les objets LiveKit (salle, pistes) ne doivent JAMAIS passer par la réactivité d'Alpine : une fois enveloppés
 * dans un Proxy, structuredClone() et les champs privés échouent (« #<Object> could not be cloned ») et la caméra
 * ne démarre pas. __v_skip est le drapeau « markRaw » de la réactivité Vue utilisée par Alpine.
 */
function noReactive(obj) { Object.defineProperty(obj, '__v_skip', { value: true, configurable: true }); return obj; }
window.noReactive = noReactive;

/** Connexion à une salle LiveKit + gestion des tuiles vidéo/audio dans `stage`. */
async function lkOpen({ url, token, stage, audioHost, onState, onRemote, onTrack, hostIdentity, tuning, duo, frames, onHold, canHold, onScreen, ownScreen, onOwnScreen }) {
    const { Room, RoomEvent, Track, AudioPresets, VideoPresets } = await import('livekit-client');

    // Les réglages « conversation » ne valent que pour un appel : une voix, le plus vite
    // possible. Un live peut diffuser de la musique et mérite sa pleine qualité, il garde
    // donc les réglages d'origine.
    const eco = !!window.attasaEconomie?.();
    const conversation = tuning === 'call' ? {
        singlePeerConnection: false,   // notre serveur ne connaît pas l'autre mode : l'essayer d'abord retardait la connexion
        // Sans suppression d'écho, chacun s'entend revenir par le haut-parleur de l'autre.
        // Ces réglages sont demandés au micro lui-même : c'est le matériel ou le système
        // qui traite le signal, bien mieux qu'un filtre logiciel ajouté après coup.
        audioCaptureDefaults: {
            echoCancellation: true,
            noiseSuppression: true,
            autoGainControl: true,
            voiceIsolation: true,   // isolement de la voix, sur les appareils qui le proposent
            channelCount: 1,
        },
        // Une image modeste part et arrive vite : c'est l'envoi trop lourd qui crée le retard sur un réseau mobile.
        videoCaptureDefaults: { resolution: { width: 640, height: 360, frameRate: 24 } },
        publishDefaults: {
            // Pas de coupure pendant les silences (elle mangeait le début des mots) ; red : les paquets de voix sont
            // envoyés en double, ce qui évite les coupures quand le réseau en perd.
            dtx: false,
            red: true,
            // La voix passe avant l'image quand le réseau faiblit
            audioPreset: { ...AudioPresets.speech, maxBitrate: 40_000, priority: 'high' },
            videoEncoding: { maxBitrate: eco ? 300_000 : 500_000, maxFramerate: 24 },
            degradationPreference: 'balanced',
            // À deux, une seule version de l'image est envoyée (les copies réduites servent aux groupes)
            simulcast: !duo,
        },
    } : {};

    // pixelDensity « screen » : sur un écran haute définition, on demande la couche vidéo la plus nette que le cadre peut afficher
    // Live : le micro ne se tait jamais pendant les blancs (le début des mots se perdait), ses paquets sont doublés et la voix
    // passe avant l'image quand le réseau faiblit. Notre serveur ne connaît pas la connexion unique : l'essayer d'abord
    // retardait l'entrée dans le live.
    const scene = frames && tuning !== 'call' ? { singlePeerConnection: false, publishDefaults: { dtx: false, red: true, audioPreset: { maxBitrate: 48_000, priority: 'high' } } } : {};
    // Sur un réseau faible ou en mode économie, on demande l'image à la taille de l'écran sans multiplier par sa densité :
    // bien moins lourde à recevoir, elle ne se fige pas
    const net = navigator.connection;
    const faible = eco || (net?.downlink > 0 && net.downlink < 2);
    const room = new Room({ adaptiveStream: { pixelDensity: faible ? 1 : 'screen' }, dynacast: true, ...scene, ...conversation });
    const tiles = new Map();

    // `frames` (lives) : chaque personne sur scène a son cadre dès qu'elle arrive, avec sa photo et son nom, même
    // sans caméra ; la caméra s'y affiche quand elle s'allume, un petit micro barré signale un micro coupé.
    const avatarOf = (participant) => { try { return JSON.parse(participant.metadata || '{}').avatar || ''; } catch { return ''; } };
    // Écran partagé d'un live : il a son propre cadre (onScreen), jamais une place sur la scène. Depuis Android, c'est
    // l'application installée qui le publie, sous sa propre identité « u12:screen » ; la mienne ne me revient pas
    // (ni image en boucle, ni son repris par la capture).
    const estEcran = (participant) => participant.identity.endsWith(':screen');
    const onStage = (participant) => !estEcran(participant) && !!participant.permissions?.canPublish;
    const pourEcran = (pub, participant) => !!onScreen && pub.kind === Track.Kind.Video && (pub.source === Track.Source.ScreenShare || estEcran(participant));
    const aMoi = (participant) => !!ownScreen && participant.identity === ownScreen;
    const refreshTile = (participant) => {
        const t = tiles.get(participant.identity); if (!t) return;
        let cam = false, mic = false;
        participant.trackPublications.forEach((pub) => {
            if (pub.kind === Track.Kind.Video && pub.source !== Track.Source.ScreenShare && pub.track && !pub.isMuted) cam = true;
            // Le son du studio d'un live n'est pas un micro : il ne doit ni masquer « micro coupé » ni changer mes boutons
            if (pub.kind === Track.Kind.Audio && pub.source !== Track.Source.ScreenShareAudio && !pub.isMuted && (participant.isLocal || pub.track)) mic = true;
        });
        t.classList.toggle('lk-novideo', !cam);
        t.classList.toggle('lk-micoff', !mic);
        // L'état réel de MA caméra/MON micro (coupés par moi, par l'hôte ou par un modérateur) pilote mes boutons
        if (participant.isLocal) onState?.('local', { cam, mic });
    };
    const tileFor = (participant) => {
        let t = tiles.get(participant.identity);
        if (!t) {
            t = document.createElement('div');
            t.className = 'lk-tile';
            t.dataset.identity = participant.identity;
            t.dataset.name = participant.name || '';
            if (onHold && !participant.isLocal) {
                // Appui long (ou clic droit) sur le cadre d'une personne : menu de modération, pour l'hôte et ses modérateurs
                let timer = null, sx = 0, sy = 0, fired = false;
                const cancel = () => { clearTimeout(timer); timer = null; t.removeAttribute('data-no-tap'); };
                t.addEventListener('pointerdown', (e) => {
                    if (!canHold?.(participant.identity) || (e.pointerType === 'mouse' && e.button !== 0)) return;
                    t.setAttribute('data-no-tap', ''); fired = false; sx = e.clientX; sy = e.clientY;
                    timer = setTimeout(() => { fired = true; timer = null; try { navigator.vibrate?.(15); } catch {} onHold(participant.identity, participant.name || ''); }, 480);
                });
                t.addEventListener('pointermove', (e) => { if (timer && Math.hypot(e.clientX - sx, e.clientY - sy) > 10) cancel(); });
                ['pointerup', 'pointercancel', 'pointerleave'].forEach(ev => t.addEventListener(ev, () => { if (!fired) cancel(); else setTimeout(cancel, 500); }));
                // Le relâchement après un appui long ne doit pas compter comme un toucher (cœur, masquage de l'interface…)
                t.addEventListener('click', (e) => { if (fired) { fired = false; e.stopPropagation(); e.preventDefault(); } }, true);
                t.addEventListener('contextmenu', (e) => { if (canHold?.(participant.identity)) { e.preventDefault(); onHold(participant.identity, participant.name || ''); } });
            }
            if (hostIdentity) t.style.order = participant.identity === hostIdentity ? '0' : '1';
            if (frames) {
                const av = document.createElement('div');
                av.className = 'lk-avatar';
                const url = avatarOf(participant);
                if (url) { const img = document.createElement('img'); img.src = url; img.alt = ''; av.appendChild(img); }
                else av.textContent = (participant.name || '?').trim().charAt(0).toUpperCase();
                t.appendChild(av);
                const mic = document.createElement('span');
                mic.className = 'lk-mic'; mic.setAttribute('aria-label', trad('Micro coupé'));
                mic.innerHTML = '<svg viewBox="0 0 24 24" width="14" height="14" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M12 2a3 3 0 0 0-3 3v6a3 3 0 0 0 6 0V5a3 3 0 0 0-3-3Z"/><path d="M19 10v1a7 7 0 0 1-14 0v-1M12 18v4"/><path d="M3 3l18 18"/></svg>';
                t.appendChild(mic);
                t.classList.add('lk-novideo');
            }
            const label = document.createElement('span');
            label.className = 'lk-label';
            label.textContent = participant.name || participant.identity;
            t.appendChild(label);
            stage.appendChild(t);
            tiles.set(participant.identity, t);
            if (frames) refreshTile(participant);
            onState?.('tiles', tiles.size);
        }
        return t;
    };
    const dropTile = (identity) => { tiles.get(identity)?.remove(); tiles.delete(identity); onState?.('tiles', tiles.size); };

    // Aucune réserve de lecture n'est ajoutée : le son et l'image arrivent au plus tôt, le navigateur n'attend que ce
    // que le réseau impose.
    room.on(RoomEvent.TrackSubscribed, (track, pub, participant) => {
        if (aMoi(participant)) { pub.setSubscribed(false); return; }
        if (pourEcran(pub, participant)) { onScreen(track, true); return; }
        if (track.kind === Track.Kind.Video) {
            const el = track.attach(); el.playsInline = true;
            tileFor(participant).prepend(el);
            onRemote?.(participant, true);
        } else if (track.kind === Track.Kind.Audio) {
            audioHost.appendChild(track.attach());
            onTrack?.(track, participant, true);
            if (frames && onStage(participant)) tileFor(participant);
        }
        if (frames) refreshTile(participant);
    });
    room.on(RoomEvent.TrackUnsubscribed, (track, pub, participant) => {
        if (aMoi(participant)) return;
        if (pourEcran(pub, participant)) { onScreen(track, false); return; }
        track.detach().forEach(el => el.remove());
        if (track.kind === Track.Kind.Audio) onTrack?.(track, participant, false);
        if (track.kind === Track.Kind.Video) tiles.get(participant.identity)?.querySelector('video')?.remove();
        if (frames) refreshTile(participant);
    });
    room.on(RoomEvent.ParticipantConnected, (p) => { if (frames && onStage(p)) { tileFor(p); refreshTile(p); } onRemote?.(p, true); });
    room.on(RoomEvent.ParticipantDisconnected, (p) => { dropTile(p.identity); onRemote?.(p, false); if (aMoi(p)) onOwnScreen?.(false); });
    if (ownScreen) room.on(RoomEvent.TrackPublished, (pub, p) => { if (aMoi(p)) { pub.setSubscribed(false); onOwnScreen?.(true); } });
    room.on(RoomEvent.LocalTrackPublished, (pub, participant) => {
        if (pub.track && pub.track.kind === Track.Kind.Video && !pourEcran(pub, participant)) {
            const el = pub.track.attach(); el.muted = true; el.playsInline = true;
            tileFor(participant).prepend(el);
        }
        if (frames) { tileFor(participant); refreshTile(participant); }
    });
    room.on(RoomEvent.LocalTrackUnpublished, (pub, participant) => {
        if (!pourEcran(pub, participant)) pub.track?.detach().forEach(el => el.remove());
        if (frames) refreshTile(participant);
    });
    if (frames) {
        const again = (_pub, participant) => { if (participant) refreshTile(participant); };
        room.on(RoomEvent.TrackMuted, again); room.on(RoomEvent.TrackUnmuted, again);
        room.on(RoomEvent.TrackPublished, (pub, participant) => { if (onStage(participant)) tileFor(participant); refreshTile(participant); });
        room.on(RoomEvent.TrackUnpublished, again);
        room.on(RoomEvent.ParticipantPermissionsChanged, (_prev, participant) => { if (onStage(participant)) tileFor(participant); });
    }
    room.on(RoomEvent.AudioPlaybackStatusChanged, () => onState?.('audio', room.canPlaybackAudio));
    // Les navigateurs bloquent le son tant que la page n'a pas été touchée : le premier appui, n'importe où, le libère.
    const gestes = ['pointerup', 'touchend', 'click', 'keydown'];
    const debloquer = () => {
        if (!room.canPlaybackAudio) room.startAudio().catch(() => {});
        // Un son mis en pause par le téléphone (appel téléphonique, autre application) repart au premier appui
        else audioHost.querySelectorAll('audio').forEach(a => { if (a.paused && a.srcObject) a.play().catch(() => {}); });
    };
    gestes.forEach(ev => document.addEventListener(ev, debloquer, { capture: true, passive: true }));
    room.once(RoomEvent.Disconnected, () => gestes.forEach(ev => document.removeEventListener(ev, debloquer, { capture: true })));
    room.on(RoomEvent.Reconnecting, () => onState?.('connection', 'reconnecting'));
    room.on(RoomEvent.Reconnected, () => onState?.('connection', 'connected'));
    room.on(RoomEvent.Disconnected, () => onState?.('connection', 'disconnected'));

    await room.connect(url, token);
    if (frames) {
        // Mon propre cadre (invité ou hôte) et ceux des personnes déjà sur scène
        if (onStage(room.localParticipant)) { tileFor(room.localParticipant); refreshTile(room.localParticipant); }
        room.remoteParticipants.forEach(p => { if (onStage(p)) { tileFor(p); refreshTile(p); } });
    }
    onState?.('connection', 'connected');
    onState?.('audio', room.canPlaybackAudio);
    // Participants déjà présents : leurs pistes arrivent par TrackSubscribed
    room.remoteParticipants.forEach(p => onRemote?.(p, true));
    // Mon partage depuis l'application Android tourne déjà (page rechargée pendant le partage)
    room.remoteParticipants.forEach(p => { if (aMoi(p)) { p.trackPublications.forEach(pub => pub.setSubscribed(false)); onOwnScreen?.(true); } });
    return noReactive(room);
}

function lkErrorMessage(e) {
    const n = e?.name || '';
    if (n === 'NotAllowedError' || n === 'PermissionDeniedError') return trad('Autorisez la caméra et le micro dans votre navigateur.');
    if (n === 'NotFoundError' || n === 'DevicesNotFoundError') return trad('Aucune caméra ou aucun micro détecté.');
    const m = String(e?.message || '');
    if (/pc connection|ice|timeout|timed out|websocket|signal/i.test(m)) {
        return trad('Connexion vidéo impossible depuis ce réseau. Essayez en Wi-Fi ou avec un autre réseau mobile, puis réessayez.');
    }
    return m || trad('Connexion impossible.');
}

/* Page d'un live : voir resources/js/live.js */
registerLive(Alpine, { postJson, lkOpen, lkErrorMessage });

/* ─────────────────────────────────────────────────────────────
   SONS D'APPEL : « sonnerie » chez la personne appelée, « retour » chez celle qui appelle.
   Les navigateurs interdisent le son avant tout contact avec la page : les deux sons sont
   préparés au premier toucher, et rejoués au toucher suivant s'ils avaient été refusés.
───────────────────────────────────────────────────────────── */
const sons = {
    _els: {}, _voulu: new Set(), _pret: false,
    el(nom) {
        if (!this._els[nom]) { const a = new Audio(`/sounds/${nom}.mp3`); a.loop = true; a.preload = 'auto'; this._els[nom] = a; }
        return this._els[nom];
    },
    /** Vrai si le son est parti, faux si le navigateur l'a refusé (il partira au prochain toucher). */
    async jouer(nom) {
        this._voulu.add(nom);
        const a = this.el(nom);
        if (!a.paused && !a.muted) return true;
        try {
            a.muted = false; await a.play();
            if (!this._voulu.has(nom)) a.pause();
            return true;
        } catch { return false; }
    },
    arreter(nom) {
        this._voulu.delete(nom);
        const a = this._els[nom];
        if (a) { a.pause(); try { a.currentTime = 0; } catch {} }
    },
    /** Appelé à chaque toucher ou touche du clavier. */
    debloquer() {
        this._voulu.forEach((nom) => { const a = this.el(nom); if (a.paused) { a.muted = false; a.play().catch(() => {}); } });
        if (this._pret) return;
        this._pret = true;
        ['sonnerie', 'retour'].forEach((nom) => {
            if (this._voulu.has(nom)) return;
            const a = this.el(nom); a.muted = true;
            a.play().then(() => { if (!this._voulu.has(nom)) { a.pause(); a.currentTime = 0; } a.muted = false; }).catch(() => { a.muted = false; this._pret = false; });
        });
    },
};

/** Ferme la notification « appel entrant » de cet appareil (elle cesse alors de sonner). */
async function fermerNotificationAppel(id) {
    try {
        const reg = await navigator.serviceWorker?.getRegistration();
        (await reg?.getNotifications({ tag: `attasa-appel-${id}` }))?.forEach(n => n.close());
    } catch { /* facultatif */ }
}

/* Page d'appel : voir resources/js/appel.js */
registerAppel(Alpine, { postJson, lkOpen, lkErrorMessage, sons, fermerNotificationAppel });

/* ─────────────────────────────────────────────────────────────
   COMPOSANT : GESTIONNAIRE D'APPELS (global) — appel entrant + lancement
───────────────────────────────────────────────────────────── */
Alpine.data('callManager', (reglages = {}) => ({
    incoming: null, muet: false, _ring: null, _suivi: null, _dismiss: null, _poll: null, _busy: false, _notif: null,
    appel: null, appelVisible: false, geste: { quoi: null, y: 0, dy: 0, ignorer: false }, _bloqueur: null,

    init() {
        // L'écoute d'un live depuis le fil s'interrompt tant qu'un appel sonne ou est en cours
        const occupe = () => window.dispatchEvent(new CustomEvent('appel-visible', { detail: !!(this.appelVisible || this.incoming) }));
        this.$watch('appelVisible', occupe);
        this.$watch('incoming', occupe);
        // 1) Temps réel : l'appel arrive immédiatement quand Reverb est joignable.
        if (window.Echo && window.authUserId) {
            window.Echo.private(`user.${window.authUserId}`)
                .listen('.CallStarted', (e) => this.ring(e.call))
                .listen('.CallStatusChanged', (e) => {
                    if (this.incoming && this.incoming.id === e.call_id && e.status !== 'ringing') this.stop();
                });
        }

        // 2) Filet de sécurité : sans Reverb, ou si l'onglet vient de s'ouvrir pendant
        //    qu'on nous appelait, rien ne sonnerait. On interroge donc le serveur.
        //    Plus souvent quand le temps réel est absent, rarement quand il est là.
        const ecoA = window.attasaEconomie?.();
        const periode = window.Echo ? (ecoA ? 60000 : 30000) : (ecoA ? 10000 : 4000);
        this.check();
        this._poll = setInterval(() => { if (!document.hidden) this.check(); }, periode);
        document.addEventListener('visibilitychange', () => {
            if (document.hidden) return;
            if (this.incoming) { this.sonnerie(); this.preparer(this.incoming); } else this.check();
        });
        // Bouton « retour » du téléphone pendant une conversation : il ne doit pas la couper
        window.addEventListener('popstate', () => { if (this.appelVisible) history.pushState({ appel: true }, ''); });

        // 3) Le son est préparé au premier toucher, pour que la sonnerie suivante soit audible
        ['pointerdown', 'keydown'].forEach(ev => window.addEventListener(ev, () => { sons.debloquer(); if (this.incoming) this.muet = false; }, { passive: true }));
    },

    destroy() { clearInterval(this._poll); this.stop(); },

    async enAttente() {
        const r = await fetch('/calls/pending', { headers: { Accept: 'application/json' } });
        return r.ok ? (await r.json()).call : undefined;
    },

    async check() {
        if (this.incoming || this._busy) return;
        this._busy = true;
        try {
            const call = await this.enAttente();
            if (call) this.ring(call);
        } catch { /* hors ligne : on réessaiera au prochain passage */ }
        finally { this._busy = false; }
    },

    ring(call) {
        if (this.incoming || location.pathname === `/calls/${call.id}`) return;
        this.incoming = call;
        this.sonnerie();
        import('livekit-client').catch(() => {});
        this.preparer(call);
        this._ring = setInterval(() => this.vibrer(), 2000);
        // L'appelant a raccroché et le temps réel n'est pas là : la sonnerie doit quand même se taire
        this._suivi = setInterval(async () => {
            try {
                const c = await this.enAttente();
                if (c !== undefined && this.incoming && c?.id !== this.incoming.id) this.stop();
            } catch {}
        }, 3000);
        this._dismiss = setTimeout(() => this.stop(), 45000);
    },

    /** Le téléphone recevra la notification d'appel (et sonnera par elle) : la page reste muette en arrière-plan. */
    async pushActif() {
        try {
            if (!('Notification' in window) || Notification.permission !== 'granted') return false;
            const reg = await navigator.serviceWorker?.getRegistration();
            return !! await reg?.pushManager.getSubscription();
        } catch { return false; }
    },

    async sonnerie() {
        const id = this.incoming?.id;
        if (document.hidden) {
            if (await this.pushActif()) return;
            if (this.incoming?.id !== id) return;
            this.alerter(this.incoming);
        }
        const parti = await sons.jouer('sonnerie');
        if (this.incoming?.id !== id) { sons.arreter('sonnerie'); return; }
        this.muet = !parti;
        this.vibrer();
    },

    vibrer() { try { if (!document.hidden) navigator.vibrate?.([700, 300, 700]); } catch {} },

    stop() {
        if (this.incoming) fermerNotificationAppel(this.incoming.id);
        this.incoming = null; this.muet = false;
        if (this.appel && !this.appelVisible) this.appel = null;   // la sonnerie s'arrête sans avoir décroché
        sons.arreter('sonnerie');
        clearInterval(this._ring); clearInterval(this._suivi); clearTimeout(this._dismiss);
        this._ring = this._suivi = this._dismiss = null;
        try { navigator.vibrate?.(0); } catch {}
        this._notif?.close?.(); this._notif = null;
    },

    /** Notification du système pour un ordinateur sans abonnement push, onglet en arrière-plan. */
    alerter(call) {
        try {
            if (!('Notification' in window) || Notification.permission !== 'granted') return;
            this._notif = new Notification(call.initiator.name, {
                body: call.type === 'video' ? trad('Appel vidéo entrant…') : trad('Appel audio entrant…'),
                icon: call.initiator.avatar || '/icons/icon-192.png',
                tag: 'attasa-appel-' + call.id,
                requireInteraction: true,
            });
            this._notif.onclick = () => { window.focus(); this._notif?.close?.(); };
        } catch { /* Android n'autorise pas cette forme : la notification push s'en charge */ }
    },

    /** Demandée au moment où la personne lance un appel : c'est là qu'elle en comprend l'intérêt. */
    async demanderNotifications() {
        try {
            if ('Notification' in window && Notification.permission === 'default') await Notification.requestPermission();
        } catch {}
    },

    /** Pendant la sonnerie d'un appel à deux : préparer la liaison derrière l'écran « appel entrant ». */
    preparer(call) {
        // Sur une page d'appel ou de direct, le micro sert déjà : là, décrocher ouvre la page d'appel
        if (!call.duo || this.appel || document.hidden || /^\/(calls|rooms|live)/.test(location.pathname)) return;
        this.appel = {
            id: call.id, type: call.type, duo: true, caller: false, superpose: true, preparation: true,
            direct: reglages.direct, stun: reglages.stun || [], conversation: call.conversation_id,
            titre: call.initiator.name, photo: call.initiator.avatar,
        };
    },

    async accept() {
        const id = this.incoming?.id;
        if (!id) return;
        if (this.appel?.id === id) {   // tout est prêt : la conversation commence ici, sans changer de page
            this.appelVisible = true;
            window.dispatchEvent(new CustomEvent('appel-decrocher', { detail: id }));
            this.couvrir();
            this.stop();
            return;
        }
        const { ok, data } = await postJson(`/calls/${id}/join`);
        this.stop();
        if (ok) window.location.href = data.url; else window.toast?.(data.message || trad('Appel terminé'), 'error');
    },

    /** Les vidéos et les sons de la page se taisent tant que la conversation est affichée. */
    couvrir() {
        const taire = (m) => { if (!m.closest?.('[data-superpose]')) m.pause(); };
        document.querySelectorAll('video, audio').forEach(taire);
        this._bloqueur = (e) => taire(e.target);
        document.addEventListener('play', this._bloqueur, true);
        history.pushState({ appel: true }, '');
    },

    fermerAppel(id) {
        if (this.appel?.id !== id) return;
        document.removeEventListener('play', this._bloqueur, true);
        this.appelVisible = false;
        this.appel = null;
        if (history.state?.appel) history.back();
    },

    /* Glisser le bouton vert (décrocher) ou rouge (refuser) vers le haut ; un simple toucher marche aussi */
    saisirChoix(e, quoi) {
        e.currentTarget.setPointerCapture?.(e.pointerId);
        this.geste = { quoi, y: e.clientY, dy: 0, ignorer: false };
    },
    suivreChoix(e) {
        if (this.geste.quoi) this.geste.dy = Math.max(-140, Math.min(0, e.clientY - this.geste.y));
    },
    lacherChoix() {
        const { quoi, dy } = this.geste;
        this.geste.quoi = null; this.geste.dy = 0;
        if (dy > -12) return;              // simple toucher : le « click » s'en charge
        this.geste.ignorer = true;         // un glissement ne compte pas aussi comme un toucher
        if (quoi && dy <= -60) this.choisir(quoi);
    },
    annulerChoix() { this.geste.quoi = null; this.geste.dy = 0; },
    toucherChoix(quoi) {
        if (this.geste.ignorer) { this.geste.ignorer = false; return; }
        this.choisir(quoi);
    },
    choisir(quoi) { if (this.incoming) quoi === 'oui' ? this.accept() : this.decline(); },

    async decline() {
        if (!this.incoming) return;
        const id = this.incoming.id; this.stop();
        await postJson(`/calls/${id}/decline`);
    },

    async start(detail) {
        sons.debloquer();
        await this.demanderNotifications();
        const { ok, data } = await postJson('/calls', { conversation_id: detail.conversation_id, type: detail.type });
        if (ok) window.location.href = data.url; else window.toast?.(data.message || trad('Appel impossible'), 'error');
    },
}));

/* ─────────────────────────────────────────────────────────────
   COMPOSANT : MARKETPLACE FILTER
───────────────────────────────────────────────────────────── */
Alpine.data('marketplaceFilter', () => ({
    category: '',
    minPrice: '',
    maxPrice: '',
    condition:'',
    location: '',
    loading:  false,

    async apply() {
        this.loading = true;
        const params = new URLSearchParams(Object.fromEntries(
            Object.entries({ category:this.category, min_price:this.minPrice, max_price:this.maxPrice, condition:this.condition, location:this.location })
                  .filter(([,v]) => v !== '')
        ));
        window.location = `/marketplace?${params}`;
    },

    reset() { this.category=''; this.minPrice=''; this.maxPrice=''; this.condition=''; this.location=''; },
}));

/* ─────────────────────────────────────────────────────────────
   COMPOSANT : PARTAGE VERS L'EXTÉRIEUR (WhatsApp, Facebook…)
───────────────────────────────────────────────────────────── */
Alpine.data('shareLinks', (url, title, text) => ({
    url, title, text,
    // Le partage natif n'existe que sur mobile et en HTTPS : le bouton reste
    // caché ailleurs plutôt que d'échouer au clic.
    canShareNatively: typeof navigator !== 'undefined' && typeof navigator.share === 'function',

    async copy() {
        try {
            if (navigator.clipboard?.writeText) {
                await navigator.clipboard.writeText(this.url);
            } else {
                const zone = document.createElement('textarea');
                zone.value = this.url;
                zone.setAttribute('readonly', '');
                zone.style.position = 'fixed';
                zone.style.opacity = '0';
                document.body.appendChild(zone);
                zone.select();
                document.execCommand('copy');
                zone.remove();
            }
            window.toast?.(trad('Lien copié !'), 'success');
        } catch {
            window.toast?.(trad('Impossible de copier le lien.'), 'error');
        }
    },

    async native() {
        try {
            // Le lien est mis dans le texte lui-même : plusieurs applications (WhatsApp, SMS…) ignorent le champ « url » quand un texte est présent.
            const text = this.text && this.text.includes(this.url) ? this.text : [this.text || this.title, this.url].filter(Boolean).join('\n');
            await navigator.share({ title: this.title, text });
        } catch {
            // L'utilisateur a simplement fermé la fenêtre de partage.
        }
    },
}));

/* ─────────────────────────────────────────────────────────────
   COMPOSANT : POLL VOTE
───────────────────────────────────────────────────────────── */
Alpine.data('pollVote', (pollId, options, myVotes, multiple) => ({
    pollId,
    options:   options || [],
    mine:      Array.isArray(myVotes) ? myVotes : (myVotes ? [myVotes] : []),
    multiple:  !!multiple,
    loading:   false,

    get voted() { return this.mine.length > 0; },
    get totalVotes() { return this.options.reduce((a,o) => a + (o.votes_count||0), 0); },
    pct(o) { return this.totalVotes ? Math.round((o.votes_count||0)/this.totalVotes*100) : 0; },

    async vote(optId) {
        if (this.loading || (this.voted && !this.multiple)) return;
        this.loading = true;
        try {
            const r = await fetch(`/polls/${pollId}/vote`, {
                method: 'POST',
                headers: { 'Content-Type':'application/json', 'Accept':'application/json', 'X-CSRF-TOKEN': window.csrfToken },
                body: JSON.stringify({ option_id: optId }),
            });
            const d = await r.json();
            if (!r.ok) { window.toast?.(d.message || trad('Vote impossible'), 'error'); }
            else { this.options = d.options; this.mine = d.my_votes || []; }
        } catch { window.toast?.(trad('Réseau indisponible'), 'error'); }
        this.loading = false;
    },
}));

/* ─────────────────────────────────────────────────────────────
   UTILITAIRE : TOAST
───────────────────────────────────────────────────────────── */
/* Appel JSON générique (CSRF inclus) : renvoie les données ou lève une erreur affichée en toast. */
window.act = async function(url, method = 'POST', body = null, opts = {}) {
    // Hors ligne : les actions marquées « file d'attente » sont gardées et envoyées au retour du réseau
    if (opts.queue && !navigator.onLine && window.outbox) {
        await window.outbox.enqueue({ url, method, json: body, kind: opts.queue.kind, label: opts.queue.label, meta: opts.queue.meta, replaceKey: opts.queue.replaceKey });
        window.toast?.(opts.queue.toast || trad('Hors ligne : ce sera envoyé dès le retour de la connexion.'), 'info');
        return opts.queue.optimistic ?? { queued: true };
    }
    const r = await fetch(url, {
        method,
        headers: { 'X-CSRF-TOKEN': window.csrfToken, 'Accept': 'application/json', ...(body ? { 'Content-Type': 'application/json' } : {}) },
        body: body ? JSON.stringify(body) : null,
    });
    let data = null;
    try { data = await r.json(); } catch (e) { /* réponse vide */ }
    if (!r.ok) {
        const msg = data?.message || (data?.errors ? Object.values(data.errors).flat()[0] : null) || trad('Action impossible');
        if (!opts.silent) window.toast?.(msg, 'error');
        const err = new Error(msg);
        err.handled = true;   // déjà signalée à l'utilisateur par un toast : pas de bruit dans la console
        err.status = r.status;
        throw err;
    }
    return data;
};
window.addEventListener('unhandledrejection', (e) => { if (e.reason && e.reason.handled) e.preventDefault(); });

/* Signalement générique (profil, page, groupe, événement, annonce…) : petite boîte de dialogue sans dépendance. */
window.reportContent = function(type, id) {
    const reasons = { spam:trad('Spam ou contenu indésirable'), nudity:trad('Nudité ou activité sexuelle'), violence:trad('Violence ou automutilation'), hate_speech:trad('Discours haineux'), false_information:trad('Fausses informations'), scam:trad('Arnaque ou fraude'), harassment:'Harcèlement', suicide:trad('Suicide ou automutilation'), other:trad('Autre raison') };
    const wrap = document.createElement('div');
    wrap.className = 'modal-backdrop';
    wrap.innerHTML = '<div class="modal modal-sm p-5"><h3 class="font-bold text-lg mb-3">🚩 Signaler</h3><div class="space-y-1" data-reasons></div><textarea class="input mt-3 text-sm" rows="2" maxlength="1000" placeholder="Précisions (facultatif)"></textarea><button class="btn btn-ghost btn-full mt-3" data-cancel>Annuler</button></div>';
    const list = wrap.querySelector('[data-reasons]');
    Object.entries(reasons).forEach(([k, label]) => {
        const b = document.createElement('button');
        b.className = 'w-full text-left p-2.5 rounded-lg hover:bg-hover transition text-sm';
        b.textContent = label;
        b.onclick = async () => {
            try {
                await window.act('/reports', 'POST', { reportable_type: type, reportable_id: id, reason: k, description: wrap.querySelector('textarea').value || null });
                window.toast(trad('Merci pour votre signalement'), 'success');
            } catch (e) { /* toast déjà affiché */ }
            wrap.remove();
        };
        list.appendChild(b);
    });
    wrap.querySelector('[data-cancel]').onclick = () => wrap.remove();
    wrap.addEventListener('click', e => { if (e.target === wrap) wrap.remove(); });
    document.body.appendChild(wrap);
};

window.toast = function(message, type = 'info', url = null) {
    const icons = { success:'✅', error:'❌', warning:'⚠️', info:'ℹ️' };
    const container = document.getElementById('toast-container');
    if (!container) return;

    const el = document.createElement('div');
    el.className = `toast toast-${type}`;
    el.innerHTML = `
        <span class="toast-icon">${icons[type]||icons.info}</span>
        <div class="flex-1 min-w-0">
            <p class="toast-msg truncate-2"></p>
        </div>
        <button class="toast-close" onclick="this.closest('.toast').remove()">✕</button>
    `;
    el.querySelector('.toast-msg').textContent = String(message ?? '');
    if (url) el.style.cursor = 'pointer', el.onclick = () => window.location = url;

    container.appendChild(el);
    setTimeout(() => { el.classList.add('removing'); setTimeout(() => el.remove(), 300); }, 4500);
};

/* ─────────────────────────────────────────────────────────────
   UTILITAIRE : TRADUCTIONS
───────────────────────────────────────────────────────────── */
window.translations = window.translations || {};
window.t = (key) => window.translations[key] || key;

/* ─────────────────────────────────────────────────────────────
   UTILITAIRE : CSRF TOKEN
───────────────────────────────────────────────────────────── */
/**
 * Faut-il ménager le forfait Internet du membre ? (réglage du compte, mode économie du navigateur,
 * ou connexion lente). Les sondages réguliers passent alors plus rarement : chaque appel au serveur
 * est payé par la personne.
 */
window.attasaEconomie = () => {
    if (document.body?.dataset.econo === '1') return true;
    const c = navigator.connection || {};
    return !!c.saveData || ['slow-2g', '2g', '3g'].includes(c.effectiveType);
};

window.csrfToken = document.querySelector('meta[name="csrf-token"]')?.content || '';
window.authUserId   = document.querySelector('meta[name="auth-user-id"]')?.content || null;
window.authUserName = document.querySelector('meta[name="auth-user-name"]')?.content || '';

/* ─────────────────────────────────────────────────────────────
   ECHO / WEBSOCKET
───────────────────────────────────────────────────────────── */
import Echo from 'laravel-echo';
import Pusher from 'pusher-js';
window.Pusher = Pusher;

// La configuration vient du serveur (balise <meta name="reverb">) et non de
// import.meta.env : le temps reel s'active en changeant le .env, sans avoir a
// recompiler l'interface avec Node.js.
const reverbMeta = document.head.querySelector('meta[name="reverb"]');
if (reverbMeta && reverbMeta.dataset.key) {
    window.Echo = new Echo({
        broadcaster:      'reverb',
        key:              reverbMeta.dataset.key,
        wsHost:           reverbMeta.dataset.host || window.location.hostname,
        wsPort:           Number(reverbMeta.dataset.port) || 8080,
        wssPort:          Number(reverbMeta.dataset.port) || 443,
        forceTLS:         (reverbMeta.dataset.scheme || 'https') === 'https',
        enabledTransports: ['ws', 'wss'],
        disableStats:     true,
    });
}

/* ─────────────────────────────────────────────────────────────
   VITE CONFIG / PREFETCH
───────────────────────────────────────────────────────────── */

// Retour visuel immédiat à chaque navigation : une barre de progression apparaît dès le toucher d'un lien,
// avant même la réponse du serveur (l'application paraît réagir « tac »). Pas de préchargement de pages en arrière-plan :
// chaque page préchargée coûte une requête serveur + base de données à chaque affichage.
(function navigationFeedback() {
    let bar = null, timer = null;
    const show = () => {
        if (!bar) { bar = document.createElement('div'); bar.className = 'nav-progress'; document.body.appendChild(bar); }
        bar.style.opacity = '1'; bar.style.width = '0'; bar.getBoundingClientRect();
        bar.style.width = '70%';
        clearTimeout(timer); timer = setTimeout(() => { if (bar) bar.style.width = '92%'; }, 900);
    };
    const hide = () => { clearTimeout(timer); if (bar) { bar.style.width = '100%'; setTimeout(() => { if (bar) bar.style.opacity = '0'; }, 200); } };
    document.addEventListener('click', (e) => {
        if (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey) return;
        const a = e.target.closest && e.target.closest('a[href]');
        if (!a || a.target === '_blank' || a.hasAttribute('download') || a.hasAttribute('data-no-progress')) return;
        const url = new URL(a.href, location.href);
        if (url.origin !== location.origin || (url.pathname === location.pathname && url.search === location.search) || !/^https?:$/.test(url.protocol)) return;
        show();
    });
    document.addEventListener('submit', (e) => { if (!e.defaultPrevented && e.target.method && e.target.method.toLowerCase() === 'get') show(); });
    window.addEventListener('pageshow', hide);
    window.addEventListener('pagehide', () => { /* la page se ferme : la barre reste jusqu'à la suivante */ });
})();

/* ─────────────────────────────────────────────────────────────
   LANCEMENT ALPINE
───────────────────────────────────────────────────────────── */
// ─── Groupe : membres connectés (actualisé chaque minute tant que l'onglet est visible) ───
Alpine.data('groupOnline', (url, online) => ({
    online, faces: [], timer: null,
    init() {
        this.refresh();
        this.timer = setInterval(() => { if (document.visibilityState === 'visible') this.refresh(); }, window.attasaEconomie?.() ? 180000 : 60000);
    },
    async refresh() {
        try {
            const r = await fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
            if (!r.ok) return;
            const d = await r.json(); this.online = d.online; this.faces = d.faces || [];
        } catch (e) { /* réseau coupé : on garde le dernier chiffre */ }
    },
}));

// ─── Statistiques d'une publication (panneau) ───────────────────────────────
Alpine.data('postStats', () => ({
    show: false, loading: false, error: '', d: null, id: null, days: 7, metric: 'reach', view: 'hours', cumul: false, hover: null,
    G: { w: 320, h: 130, l: 24, r: 8, t: 8, b: 8 },
    metrics: [{ key: 'reach', label: trad('Portée') }, { key: 'impressions', label: trad('Impressions') }, { key: 'interactions', label: trad('Interactions') }],
    emoji: { like: '👍', love: '❤️', haha: '😂', wow: '😮', sad: '😢', angry: '😡', pray: '🙏' },
    open(id) { this.id = id; this.d = null; this.hover = null; this.view = 'hours'; this.show = true; this.load(this.days); },
    async load(days) {
        this.days = days; this.loading = true; this.error = ''; this.hover = null;
        try {
            const r = await fetch(`/posts/${this.id}/stats?days=${days}`, { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
            if (!r.ok) throw new Error((await r.json().catch(() => ({}))).message || trad('Statistiques indisponibles.'));
            this.d = await r.json();
        } catch (e) { this.error = e.message; } finally { this.loading = false; }
    },
    n(v) { return new Intl.NumberFormat('fr-FR').format(Number(v) || 0); },
    pct(a, t) { return t > 0 ? Math.round(a / t * 100) : 0; },
    donut(x) { return this.pct(x.followers, x.followers + x.others); },
    audRows() {
        const a = this.d?.audience; if (!a) return [];
        const t = a.by_type;
        return [
            { label: trad('Impressions'), f: a.impressions.followers, o: a.impressions.others },
            { label: 'Réactions', f: t.reactions.followers, o: t.reactions.others },
            { label: trad('Commentaires'), f: t.comments.followers, o: t.comments.others },
            { label: 'Partages', f: t.shares.followers, o: t.shares.others },
            { label: trad('Favoris'), f: t.saves.followers, o: t.saves.others },
        ].filter((r) => r.f + r.o > 0);
    },
    reactionList() { return Object.entries(this.d?.interactions.reactions || {}).map(([type, count]) => ({ type, count, emoji: this.emoji[type] || '👍' })).sort((a, b) => b.count - a.count); },
    // ── courbes ──
    rows() { return this.view === 'hours' ? (this.d?.hourly || []) : (this.d?.timeline || []); },
    val(row, k) {
        if (!row) return 0;
        if (this.view === 'hours') {
            if (!this.cumul) return row[k] || 0;
            let s = 0; for (const r of this.rows()) { s += r[k] || 0; if (r === row) break; } return s;
        }
        const m = this.metric;
        return k === 'followers' ? (row[m + '_f'] || 0) : k === 'others' ? (row[m + '_o'] || 0) : (row[m + '_f'] || 0) + (row[m + '_o'] || 0);
    },
    sumOf(k) { return this.view === 'hours' && this.cumul ? this.val(this.rows()[this.rows().length - 1], k) : this.rows().reduce((a, r) => a + (this.view === 'hours' ? (r[k] || 0) : this.val(r, k)), 0); },
    top() { const m = Math.max(0, ...this.rows().map((r) => this.val(r, 'total'))); return m <= 4 ? 4 : Math.ceil(m / 4) * 4; },
    px(i) { const c = Math.max(1, this.rows().length - 1); return this.G.l + (i / c) * (this.G.w - this.G.l - this.G.r); },
    py(v) { return this.G.h - this.G.b - (v / this.top()) * (this.G.h - this.G.t - this.G.b); },
    line(k) { const r = this.rows(); return r.length ? r.map((row, i) => (i ? 'L' : 'M') + this.px(i).toFixed(1) + ' ' + this.py(this.val(row, k)).toFixed(1)).join(' ') : ''; },
    area(k) { const r = this.rows(); return r.length ? this.line(k) + ` L${this.px(r.length - 1).toFixed(1)} ${this.G.h - this.G.b} L${this.px(0).toFixed(1)} ${this.G.h - this.G.b} Z` : ''; },
    gridSvg() { return this.grid().map((g) => `<line x1="${this.G.l}" x2="${this.G.w - this.G.r}" y1="${g.y}" y2="${g.y}" stroke="currentColor" stroke-opacity=".12" stroke-width=".6"></line><text x="${this.G.l - 3}" y="${g.y + 2.5}" text-anchor="end" font-size="7" fill="currentColor" fill-opacity=".55">${g.v}</text>`).join(''); },
    hoverSvg() {
        const r = this.rows()[this.hover]; if (this.hover === null || !r) return '';
        const x = this.px(this.hover);
        return `<line x1="${x}" x2="${x}" y1="${this.G.t}" y2="${this.G.h - this.G.b}" stroke="currentColor" stroke-opacity=".35" stroke-width=".6"></line><circle cx="${x}" cy="${this.py(this.val(r, 'followers'))}" r="2.6" fill="#f97316"></circle><circle cx="${x}" cy="${this.py(this.val(r, 'others'))}" r="2.6" fill="#94a3b8"></circle>`;
    },
    grid() { const t = this.top(); return [0, 1, 2, 3, 4].map((i) => ({ v: this.n(Math.round(t * i / 4)), y: this.py(t * i / 4) })); },
    move(e) {
        const el = e.currentTarget, rc = el.getBoundingClientRect(), t = e.touches ? e.touches[0] : e;
        const x = (t.clientX - rc.left) / rc.width * this.G.w, c = Math.max(1, this.rows().length - 1);
        this.hover = Math.max(0, Math.min(c, Math.round((x - this.G.l) / (this.G.w - this.G.l - this.G.r) * c)));
    },
}));

// ─── Impressions : une publication « vue » = visible à moitié pendant ≥ 1 s (une fois par chargement de page).
//     Les visiteurs sans compte comptent aussi : le serveur les repère par une empreinte d'appareil. ───
if ('IntersectionObserver' in window) {
    const seen = new Set(), queue = new Set(), timers = new Map();
    const flush = () => {
        if (!queue.size) return;
        const ids = [...queue].slice(0, 40); ids.forEach((i) => queue.delete(i));
        fetch('/posts/impressions', {
            method: 'POST', keepalive: true, credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': window.csrfToken },
            body: JSON.stringify({ ids }),
        }).catch(() => {});
    };
    const io = new IntersectionObserver((entries) => {
        for (const en of entries) {
            const id = Number((en.target.id || '').replace('post-', ''));
            if (!id || seen.has(id)) continue;
            if (en.isIntersecting) {
                if (!timers.has(id)) timers.set(id, setTimeout(() => { timers.delete(id); seen.add(id); queue.add(id); io.unobserve(en.target); if (queue.size >= 10) flush(); }, 1000));
            } else if (timers.has(id)) { clearTimeout(timers.get(id)); timers.delete(id); }
        }
    }, { threshold: 0.5 });
    const watch = (root) => (root.matches?.('article.post-card') ? [root] : [...(root.querySelectorAll?.('article.post-card[id^="post-"]') || [])]).forEach((el) => { if (el.id.startsWith('post-')) io.observe(el); });
    document.addEventListener('DOMContentLoaded', () => {
        watch(document);
        new MutationObserver((muts) => muts.forEach((m) => m.addedNodes.forEach((n) => n.nodeType === 1 && watch(n)))).observe(document.body, { childList: true, subtree: true });
        setInterval(flush, 5000);
    });
    document.addEventListener('visibilitychange', () => { if (document.visibilityState === 'hidden') flush(); });
    window.addEventListener('pagehide', flush);
}

// window.Alpine doit exister AVANT start() : les scripts de page enregistrent leurs composants sur « alpine:init »
window.Alpine = Alpine;
registerPwa(Alpine);
registerLiveFeed();
registerDirect();
registerVideoFeed();
registerLivePreview();
registerWatchTime();
registerClavier();

// Flèche de retour : revenir à l'écran précédent sans recharger, quand on vient bien du site.
// Sinon on laisse le lien faire son travail (page parente), y compris sans JavaScript.
document.addEventListener('click', (e) => {
    const lien = e.target.closest('[data-back]');
    if (!lien || e.metaKey || e.ctrlKey || e.shiftKey || e.button) return;
    try {
        const venuDuSite = document.referrer && new URL(document.referrer).origin === location.origin
            && document.referrer !== location.href;
        if (venuDuSite && window.history.length > 1) { e.preventDefault(); window.history.back(); }
    } catch (_) { /* référent illisible : le lien suffit */ }
});
registerBoostModal();
Alpine.start();

/* ── Compteur de vues des publications ───────────────────────────────────────────────────────────
 * Une publication est « vue » quand au moins la moitié reste à l'écran pendant 1 s (texte, photo, vidéo, audio…).
 * Les vues sont envoyées par lots toutes les 3 s ; le serveur ne compte qu'une vue par personne et par jour
 * (visiteurs sans compte compris) et jamais celle de l'auteur. Le nombre affiché à côté de l'œil se met à jour. */
(() => {
    if (!('IntersectionObserver' in window)) return;
    const seen = new Set(), queue = new Set(), timers = new Map();
    let flushTimer = null;
    const flush = () => {
        flushTimer = null;
        const ids = [...queue].slice(0, 30); ids.forEach(i => queue.delete(i));
        if (!ids.length) return;
        fetch('/posts/views', {
            method: 'POST', credentials: 'same-origin',
            headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': window.csrfToken || '' },
            body: JSON.stringify({ ids }), keepalive: true,
        }).then(r => r.ok ? r.json() : null).then(d => {
            Object.entries(d?.views || {}).forEach(([id, total]) => window.dispatchEvent(new CustomEvent('post-views', { detail: { id: Number(id), total: Number(total) } })));
        }).catch(() => {});
        if (queue.size) flushTimer = setTimeout(flush, 3000);
    };
    const mark = (id) => { seen.add(id); queue.add(id); if (!flushTimer) flushTimer = setTimeout(flush, 3000); };
    const io = new IntersectionObserver((entries) => {
        entries.forEach(e => {
            const el = e.target, id = Number(el.dataset.viewPost);
            const enough = e.isIntersecting && (e.intersectionRatio >= 0.5 || e.intersectionRect.height >= window.innerHeight * 0.5);
            if (enough && !seen.has(id) && !timers.has(el)) {
                timers.set(el, setTimeout(() => { timers.delete(el); mark(id); io.unobserve(el); }, 1000));
            } else if (!enough && timers.has(el)) { clearTimeout(timers.get(el)); timers.delete(el); }
        });
    }, { threshold: [0, 0.25, 0.5, 0.75, 1] });
    const watch = (root) => {
        (root.matches?.('[data-view-post]') ? [root] : []).concat([...(root.querySelectorAll?.('[data-view-post]') || [])]).forEach(el => {
            if (el.dataset.mine || el.dataset.viewWatched) return;
            el.dataset.viewWatched = '1'; io.observe(el);
        });
    };
    const start = () => {
        watch(document.body);
        // Publications ajoutées plus tard (défilement infini, arrivée en direct)
        new MutationObserver(ms => ms.forEach(m => m.addedNodes.forEach(n => n.nodeType === 1 && watch(n)))).observe(document.body, { childList: true, subtree: true });
    };
    document.readyState === 'loading' ? document.addEventListener('DOMContentLoaded', start) : start();
    window.addEventListener('pagehide', () => { if (queue.size && navigator.sendBeacon) { const fd = new FormData(); fd.append('_token', window.csrfToken || ''); [...queue].slice(0, 30).forEach(i => fd.append('ids[]', i)); navigator.sendBeacon('/posts/views', fd); } });
})();
