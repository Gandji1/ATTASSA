/**
 * Mode hors ligne (membre connecté) : prépare, pendant que la connexion fonctionne, ce qui sera consultable sans réseau
 * (pages, images, vidéos) — l'essentiel du travail est fait par le service worker (public/sw.js).
 *  - ce que la personne a VRAIMENT vu (vidéo lancée, image affichée, page ouverte) reste 7 jours ; le simple préchargé, 1 h ;
 *  - repère les images, vidéos et audios affichés et demande au service worker de les garder ;
 *  - une vidéo ou un audio réellement lancé est gardé en entier ; une nouvelle vidéo du fil est gardée de façon à en lire au moins 60 % hors ligne ;
 *  - vide tout à la déconnexion, au changement de compte ou si la session a expiré ;
 *  - les actions d'écriture possibles hors ligne (aimer, réagir, commenter, publier) passent par la file d'attente (outbox.js) ;
 *    les autres sont refusées avec un message clair ;
 *  - expose le magasin Alpine « offline » (réglages, état, durée restante).
 */
const TTL_MIN = 60;
const TTL_SEEN_MIN = 7 * 24 * 60;
const KEY = 'attasa_offline';
const USER_KEY = 'attasa_offline_user';
const PAGES = 'attasa-offline-pages';
const META = 'attasa-offline-meta';

// Ce qui est REGARDÉ est toujours gardé (le service worker conserve les morceaux au passage, sans rien télécharger de plus).
// Le réglage « vidéos » ne concerne que ce qui coûte des données en plus : préparer les nouvelles vidéos et compléter
// celles qu'on n'a vues qu'en partie — par défaut en Wi-Fi seulement.
const read = () => { try { return { enabled: true, videos: 'wifi', ...JSON.parse(localStorage.getItem(KEY) || '{}') }; } catch { return { enabled: true, videos: 'wifi' }; } };
const write = (v) => localStorage.setItem(KEY, JSON.stringify(v));
const userId = () => document.querySelector('meta[name="auth-user-id"]')?.content || null;
// Visiteur sans compte sur une page publique (meta posée par la mise en page) : le hors ligne marche aussi pour lui
const isGuestPage = () => !!document.querySelector('meta[name="attasa-guest"]');

// Sections préchargées pour pouvoir naviguer hors ligne même sans les avoir visitées
const SECTIONS_MEMBER = ['/', '/messages', '/reels', '/watch', '/marketplace', '/stories', '/live', '/notifications'];
const SECTIONS_GUEST = ['/', '/videos', '/annonces'];
const PREFETCH_KEY = 'attasa_offline_prefetch';
const PREFETCH_EVERY = 20 * 60 * 1000;

function worker() {
    if (!('serviceWorker' in navigator)) return Promise.resolve(null);
    return navigator.serviceWorker.ready.then((reg) => navigator.serviceWorker.controller || reg.active).catch(() => null);
}
const send = (msg) => worker().then((w) => { if (w) w.postMessage(msg); return !!w; });

/** Vidéos autorisées selon la connexion et le choix du membre. */
function videosAllowed(mode) {
    if (mode === 'never') return false;
    const c = navigator.connection || {};
    if (c.saveData) return false;
    if (mode === 'always') return true;
    // Mode « Wi-Fi » : on ne garde des vidéos que si le navigateur dit clairement que la connexion
    // n'est pas facturée au mégaoctet. Dans le doute (la plupart des téléphones ne disent rien),
    // on ne télécharge rien : c'est l'argent du membre.
    return ['wifi', 'ethernet'].includes(c.type);
}

function clean(u) {
    try {
        const url = new URL(u, location.href);
        if (!/^https?:$/.test(url.protocol)) return null;
        if (url.origin === location.origin && /^\/(build|icons|images)\//.test(url.pathname)) return null;   // déjà gérés comme fichiers statiques
        url.hash = '';
        return url.href;
    } catch { return null; }
}

export function registerOffline(Alpine) {
    const authed = !!userId();
    const active = authed || isGuestPage();   // membre connecté OU visiteur sur une page publique
    const prefs = read();

    Alpine.store('offline', {
        enabled: prefs.enabled,
        videos: prefs.videos,
        online: navigator.onLine,
        supported: 'serviceWorker' in navigator && 'caches' in window,
        pages: 0, media: 0, sizeMb: 0, minutesLeft: null,
        ttlMinutes: TTL_MIN,

        async refresh() {
            if (!this.supported) return;
            try {
                const pc = await caches.open(PAGES);
                this.pages = (await pc.keys()).length;
                const mc = await caches.open(META);
                const hit = await mc.match('/__media-index');
                const idx = hit ? await hit.json() : {};
                const items = Object.values(idx);
                this.media = items.length;
                this.sizeMb = Math.round(items.reduce((a, m) => a + (m.size || 0), 0) / 1048576 * 10) / 10;
                const key = new URL(location.href); key.searchParams.delete('source'); key.hash = '';
                const page = await pc.match(key.href, { ignoreVary: true });
                const ts = page && Number(page.headers.get('x-attasa-cached-at'));
                const ttl = page && page.headers.get('x-attasa-seen') === '1' ? TTL_SEEN_MIN : TTL_MIN;
                this.minutesLeft = ts ? Math.max(0, Math.round(ttl - (Date.now() - ts) / 60000)) : null;
            } catch { /* cache indisponible */ }
        },
        async setEnabled(v) {
            this.enabled = !!v; write({ ...read(), enabled: this.enabled });
            await send({ type: 'settings', enabled: this.enabled, videos: this.videos });
            if (this.enabled) scan(document); else { this.pages = this.media = this.sizeMb = 0; }
            setTimeout(() => this.refresh(), 800);
        },
        setVideos(mode) { this.videos = mode; write({ ...read(), videos: mode }); send({ type: 'settings', enabled: this.enabled, videos: mode }); if (mode !== 'never') scan(document); },
        async clear() { await send({ type: 'clear' }); this.pages = this.media = this.sizeMb = 0; this.minutesLeft = null; setTimeout(() => this.refresh(), 800); },
    });
    const store = () => Alpine.store('offline');

    window.addEventListener('online',  () => { store().online = true; if (active) { scan(document); prefetch(); setTimeout(() => store().refresh(), 1500); } });
    window.addEventListener('offline', () => { store().online = false; store().refresh(); });

    // ── Écritures impossibles sans réseau : message clair plutôt qu'une erreur obscure ──
    const nativeFetch = window.fetch.bind(window);
    window.fetch = (input, init) => {
        const method = String(init?.method || (input instanceof Request ? input.method : 'GET')).toUpperCase();
        if (method !== 'GET' && method !== 'HEAD' && !navigator.onLine) {
            const target = new URL(input instanceof Request ? input.url : String(input), location.href);
            if (target.origin === location.origin) {
                window.toast?.(trad('Vous êtes hors ligne : cette action nécessite une connexion.'), 'error');
                return Promise.reject(Object.assign(new TypeError(trad('Hors ligne')), { handled: true }));
            }
        }
        return nativeFetch(input, init);
    };
    document.addEventListener('submit', (e) => {
        if (navigator.onLine) return;
        const f = e.target;
        // data-offline-ok : formulaire géré par la file d'attente (publication, commentaire) — il s'occupe lui-même du hors ligne
        if (f.closest?.('[data-offline-ok]')) return;
        const method = String(f.getAttribute?.('method') || 'GET').toUpperCase();
        if (method !== 'GET') { e.preventDefault(); window.toast?.(trad('Vous êtes hors ligne : cette action nécessite une connexion.'), 'error'); }
    }, true);

    // ── Préchargement des grandes sections (au plus toutes les 20 min, jamais en économie de données) ──
    function prefetch(force = false) {
        const st = store();
        // Mode économie de données du compte, ou du navigateur : on ne précharge rien.
        if (!active || !st.enabled || !navigator.onLine || (navigator.connection || {}).saveData || window.attasaEconomie?.()) return;     // mode économie : rien en avance
        if (document.body?.dataset.econo === '1') return;
        const last = Number(localStorage.getItem(PREFETCH_KEY) || 0);
        if (!force && Date.now() - last < PREFETCH_EVERY) return;
        localStorage.setItem(PREFETCH_KEY, String(Date.now()));
        send({ type: 'prefetch', paths: authed ? SECTIONS_MEMBER : SECTIONS_GUEST, videos: videosAllowed(st.videos) });
    }

    // ── Stories : leurs médias ne sont pas dans la page tant qu'on ne les ouvre pas, on les garde dès l'affichage du fil ──
    window.addEventListener('offline-precache', (e) => {
        const st = store();
        if (!active || !st.enabled || !navigator.onLine) return;
        const vids = videosAllowed(st.videos);
        const items = [];
        for (const it of (e.detail || [])) { const c = clean(it.url); if (c && (it.kind !== 'video' || vids)) items.push({ url: c, kind: it.kind }); }
        if (items.length) send({ type: 'precache', items });
    });

    const seen = new Set();
    let timer = null;
    if (!('serviceWorker' in navigator)) return;

    // ── Compte : tout est vidé à la déconnexion, au changement de compte ou si la session a expiré ──
    document.addEventListener('submit', (e) => {
        try { if (/\/logout\/?$/.test(new URL(e.target.action, location.href).pathname)) { send({ type: 'clear' }); window.AttasaFile?.vider(); localStorage.removeItem(USER_KEY); } } catch {}
    }, true);

    window.addEventListener('load', async () => {
        if (!authed) {
            // Ancien membre déconnecté : on vide ce qui lui appartenait (jamais de contenu privé résiduel)
            if (navigator.onLine && localStorage.getItem(USER_KEY)) { await send({ type: 'clear' }); localStorage.removeItem(USER_KEY); }
            if (!active) return;
        } else {
            if (localStorage.getItem(USER_KEY) && localStorage.getItem(USER_KEY) !== userId()) await send({ type: 'clear' });
            localStorage.setItem(USER_KEY, userId());
        }
        await send({ type: 'settings', enabled: store().enabled, videos: store().videos });
        await send({ type: 'maintain' });
        // Fichiers de l'interface de CETTE page (utile à la toute première visite, avant que le service worker ne contrôle la page)
        const urls = performance.getEntriesByType('resource').map((r) => r.name).filter((n) => { try { return new URL(n).origin === location.origin; } catch { return false; } });
        await send({ type: 'assets', urls });
        if (store().enabled && navigator.onLine) { scan(document); prefetch(); }
        setTimeout(() => store().refresh(), 1500);
    });

    // ── Repérage des médias (au chargement puis à chaque ajout : défilement infini, commentaires…) ──
    function scan(root) {
        const st = store();
        if (!active || !st.enabled || !navigator.onLine) return;
        const items = [];
        const add = (u, kind, portion) => { const c = clean(u); if (c && !seen.has(c)) { seen.add(c); items.push({ url: c, kind, seen: kind === 'image', ...(portion ? { portion } : {}) }); } };
        const vids = videosAllowed(st.videos);
        // Les images sont gardées par le service worker au moment où elles s'affichent. Seule la toute première visite
        // (il n'est pas encore aux commandes) demande de les lui signaler.
        if (!navigator.serviceWorker.controller) root.querySelectorAll('img[src]').forEach((el, i) => { if (i < 60) add(el.getAttribute('src'), 'image'); });
        root.querySelectorAll('video').forEach((v, i) => {
            if (v.poster) add(v.poster, 'image');
            const src = v.getAttribute('src') || v.querySelector('source[src]')?.getAttribute('src');
            // Nouvelle vidéo jamais lancée : on garde 60 % de son début (assez pour la regarder hors ligne)
            if (src && vids && i < 12) add(src, 'video', 0.72);
        });
        // Audios de l'écran : petits fichiers, gardés en entier
        root.querySelectorAll('audio').forEach((a, i) => {
            const src = a.getAttribute('src') || a.querySelector('source[src]')?.getAttribute('src');
            if (src && i < 12) add(src, 'audio');
        });
        if (items.length) send({ type: 'precache', items });
    }
    // Vidéo ou audio réellement lancé : gardé 7 jours. Ce qui est lu est déjà conservé au passage ; là où la connexion
    // n'est pas comptée (ou sur choix du membre), le reste du fichier est aussi récupéré.
    const played = new Set();
    document.addEventListener('play', (e) => {
        const v = e.target;
        const isVideo = v instanceof HTMLVideoElement;
        const isAudio = !isVideo && v instanceof HTMLAudioElement;
        if ((!isVideo && !isAudio) || !active || !navigator.onLine) return;
        const st = store();
        if (!st.enabled) return;
        const src = v.currentSrc || v.getAttribute('src') || '';
        const c = src && !src.startsWith('blob:') ? clean(src) : null;
        if (!c || played.has(c)) return;
        played.add(c);
        send({ type: 'seen', url: c });
        if (isVideo && !videosAllowed(st.videos)) return;
        const items = [{ url: c, kind: isVideo ? 'video' : 'audio', seen: true }];
        if (isVideo && v.poster) { const p = clean(v.poster); if (p) items.push({ url: p, kind: 'image', seen: true }); }
        send({ type: 'precache', items });
        setTimeout(() => store().refresh(), 4000);
    }, true);
    const schedule = () => { clearTimeout(timer); timer = setTimeout(() => { scan(document); store().refresh(); }, 1800); };
    window.addEventListener('load', () => {
        if (!active) return;
        new MutationObserver((muts) => { if (muts.some((m) => m.addedNodes.length)) schedule(); }).observe(document.body, { childList: true, subtree: true });
    });
    // Toutes les 20 min, l'écran ouvert prolonge la validité de ce qu'il affiche
    setInterval(() => { if (active && navigator.onLine) { seen.clear(); scan(document); prefetch(true); } }, 20 * 60 * 1000);
}
