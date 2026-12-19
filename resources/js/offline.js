/**
 * Mode hors ligne (membre connecté) : prépare, pendant que la connexion fonctionne, ce qui sera consultable sans réseau
 * pendant 1 h (pages, images, vidéos) — l'essentiel du travail est fait par le service worker (public/sw.js).
 *  - repère les images et vidéos affichées et demande au service worker de les garder ;
 *  - vide tout à la déconnexion, au changement de compte ou si la session a expiré ;
 *  - empêche les actions d'écriture (publier, aimer, commenter…) sans réseau, avec un message clair ;
 *  - expose le magasin Alpine « offline » (réglages, état, durée restante).
 */
const TTL_MIN = 60;
const KEY = 'attasa_offline';
const USER_KEY = 'attasa_offline_user';
const PAGES = 'attasa-offline-pages';
const META = 'attasa-offline-meta';

const read = () => { try { return { enabled: true, videos: 'wifi', ...JSON.parse(localStorage.getItem(KEY) || '{}') }; } catch { return { enabled: true, videos: 'wifi' }; } };
const write = (v) => localStorage.setItem(KEY, JSON.stringify(v));
const userId = () => document.querySelector('meta[name="auth-user-id"]')?.content || null;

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
    if (c.type) return ['wifi', 'ethernet', 'unknown', 'other'].includes(c.type);
    return !c.effectiveType || c.effectiveType === '4g';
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
                this.minutesLeft = ts ? Math.max(0, Math.round(TTL_MIN - (Date.now() - ts) / 60000)) : null;
            } catch { /* cache indisponible */ }
        },
        async setEnabled(v) {
            this.enabled = !!v; write({ ...read(), enabled: this.enabled });
            await send({ type: 'settings', enabled: this.enabled });
            if (this.enabled) scan(document); else { this.pages = this.media = this.sizeMb = 0; }
            setTimeout(() => this.refresh(), 800);
        },
        setVideos(mode) { this.videos = mode; write({ ...read(), videos: mode }); if (mode !== 'never') scan(document); },
        async clear() { await send({ type: 'clear' }); this.pages = this.media = this.sizeMb = 0; this.minutesLeft = null; setTimeout(() => this.refresh(), 800); },
    });
    const store = () => Alpine.store('offline');

    window.addEventListener('online',  () => { store().online = true; if (authed) { scan(document); setTimeout(() => store().refresh(), 1500); } });
    window.addEventListener('offline', () => { store().online = false; store().refresh(); });

    // ── Écritures impossibles sans réseau : message clair plutôt qu'une erreur obscure ──
    const nativeFetch = window.fetch.bind(window);
    window.fetch = (input, init) => {
        const method = String(init?.method || (input instanceof Request ? input.method : 'GET')).toUpperCase();
        if (method !== 'GET' && method !== 'HEAD' && !navigator.onLine) {
            const target = new URL(input instanceof Request ? input.url : String(input), location.href);
            if (target.origin === location.origin) {
                window.toast?.('Vous êtes hors ligne : cette action nécessite une connexion.', 'error');
                return Promise.reject(Object.assign(new TypeError('Hors ligne'), { handled: true }));
            }
        }
        return nativeFetch(input, init);
    };
    document.addEventListener('submit', (e) => {
        if (navigator.onLine) return;
        const f = e.target;
        const method = String(f.getAttribute?.('method') || 'GET').toUpperCase();
        if (method !== 'GET') { e.preventDefault(); window.toast?.('Vous êtes hors ligne : cette action nécessite une connexion.', 'error'); }
    }, true);

    const seen = new Set();
    let timer = null;
    if (!('serviceWorker' in navigator)) return;

    // ── Compte : tout est vidé à la déconnexion, au changement de compte ou si la session a expiré ──
    document.addEventListener('submit', (e) => {
        try { if (/\/logout\/?$/.test(new URL(e.target.action, location.href).pathname)) { send({ type: 'clear' }); localStorage.removeItem(USER_KEY); } } catch {}
    }, true);

    window.addEventListener('load', async () => {
        if (!authed) {
            if (navigator.onLine && localStorage.getItem(USER_KEY)) { await send({ type: 'clear' }); localStorage.removeItem(USER_KEY); }
            return;
        }
        if (localStorage.getItem(USER_KEY) && localStorage.getItem(USER_KEY) !== userId()) await send({ type: 'clear' });
        localStorage.setItem(USER_KEY, userId());
        await send({ type: 'settings', enabled: store().enabled });
        await send({ type: 'maintain' });
        // Fichiers de l'interface de CETTE page (utile à la toute première visite, avant que le service worker ne contrôle la page)
        const urls = performance.getEntriesByType('resource').map((r) => r.name).filter((n) => { try { return new URL(n).origin === location.origin; } catch { return false; } });
        await send({ type: 'assets', urls });
        if (store().enabled && navigator.onLine) scan(document);
        setTimeout(() => store().refresh(), 1500);
    });

    // ── Repérage des médias (au chargement puis à chaque ajout : défilement infini, commentaires…) ──
    function scan(root) {
        const st = store();
        if (!authed || !st.enabled || !navigator.onLine) return;
        const items = [];
        const add = (u, kind) => { const c = clean(u); if (c && !seen.has(c)) { seen.add(c); items.push({ url: c, kind }); } };
        const touch = (u, kind) => { const c = clean(u); if (c) items.push({ url: c, kind }); };   // déjà envoyé : le worker prolonge juste sa validité
        const vids = videosAllowed(st.videos);
        root.querySelectorAll('img[src]').forEach((el, i) => { if (i < 120) add(el.getAttribute('src'), 'image'); });
        root.querySelectorAll('video').forEach((v, i) => {
            if (v.poster) add(v.poster, 'image');
            const src = v.getAttribute('src') || v.querySelector('source[src]')?.getAttribute('src');
            if (src && vids && i < 8) add(src, 'video');
        });
        // Rafraîchit la durée de validité de ce qui est déjà conservé (cet écran est toujours consulté)
        if (!items.length) {
            root.querySelectorAll('img[src]').forEach((el, i) => { if (i < 60) touch(el.getAttribute('src'), 'image'); });
        }
        if (items.length) send({ type: 'precache', items });
    }
    const schedule = () => { clearTimeout(timer); timer = setTimeout(() => { scan(document); store().refresh(); }, 1800); };
    window.addEventListener('load', () => {
        if (!authed) return;
        new MutationObserver((muts) => { if (muts.some((m) => m.addedNodes.length)) schedule(); }).observe(document.body, { childList: true, subtree: true });
    });
    // Toutes les 20 min, l'écran ouvert prolonge la validité de ce qu'il affiche
    setInterval(() => { if (authed && navigator.onLine) { seen.clear(); scan(document); } }, 20 * 60 * 1000);
}
