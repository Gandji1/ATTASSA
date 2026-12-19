/**
 * Fil en direct : les publications (ou annonces) des autres arrivent sans recharger la page.
 *  • instantané : le serveur diffuse « il y a du nouveau » (canal privé « feed », sans contenu), puis ce navigateur demande
 *    au serveur ce qu'il a le droit de voir ;
 *  • secours : contrôle toutes les ~45 s quand l'onglet est visible, et dès que l'application revient au premier plan,
 *    que la connexion revient ou que la page est restaurée.
 * Comportement façon Facebook : si je lis en haut de page, les nouveautés s'insèrent ; si je lis plus bas, une pastille
 * « ↑ N nouvelles publications » apparaît et ne déplace jamais ce que je lis.
 */
export function registerLiveFeed() {
    window.initLiveFeed = function (cfg) {
        const list = document.querySelector(cfg.list);
        if (!list || list.dataset.liveFeed) return;
        list.dataset.liveFeed = '1';
        const isListing = cfg.kind === 'listing';
        const me = String(window.authUserId || '');
        const noun = isListing ? ['nouvelle annonce', 'nouvelles annonces'] : ['nouvelle publication', 'nouvelles publications'];
        let since = cfg.now || Math.floor(Date.now() / 1000);
        let pending = [];
        let pendingCount = 0;
        let busy = false, lastCheck = 0, timer = null, pendingLatest = 0;

        const idsInDom = () => [...list.querySelectorAll(isListing ? '[data-listing-id]' : 'article[id^="post-"]')]
            .map((el) => parseInt(isListing ? el.dataset.listingId : el.id.replace('post-', ''), 10)).filter(Number.isFinite);
        let latest = Math.max(cfg.after || 0, ...idsInDom(), 0);

        // ── pastille ──
        const pill = document.createElement('button');
        pill.type = 'button';
        pill.className = 'live-pill';
        pill.hidden = true;
        pill.setAttribute('aria-live', 'polite');
        document.body.appendChild(pill);
        const showPill = (n) => { pill.textContent = `↑ ${n} ${n > 1 ? noun[1] : noun[0]}`; pill.hidden = false; };
        const atTop = () => window.scrollY < 140;

        // ── insertion ──
        async function flushPosts() {
            if (!pending.length) return;
            const have = new Set(idsInDom());
            if (!have.size) list.innerHTML = ''; // retire le message « aucune publication »
            const frag = document.createDocumentFragment();
            pending.forEach((p) => {
                if (have.has(p.id)) return;
                const tpl = document.createElement('div');
                tpl.innerHTML = p.html || '';
                const el = tpl.firstElementChild;
                if (!el) return;
                el.classList.add('live-new');
                frag.appendChild(el);
                latest = Math.max(latest, p.id);
                have.add(p.id);
            });
            pending = []; pendingCount = 0; pill.hidden = true;
            list.insertBefore(frag, list.firstElementChild);
            if (window.Alpine?.initTree) { /* Alpine observe déjà les ajouts au DOM */ }
        }

        async function refreshListings() {
            pill.hidden = true; pendingCount = 0;
            try {
                const res = await fetch(location.href, { headers: { Accept: 'text/html' }, credentials: 'same-origin' });
                const doc = new DOMParser().parseFromString(await res.text(), 'text/html');
                const fresh = doc.querySelector(cfg.list);
                if (fresh) { list.innerHTML = fresh.innerHTML; list.classList.add('live-new'); setTimeout(() => list.classList.remove('live-new'), 1500); }
                latest = Math.max(latest, pendingLatest, ...idsInDom(), 0);
            } catch (e) { /* hors ligne : on réessaiera */ }
        }

        const flush = () => (isListing ? refreshListings() : flushPosts());

        pill.addEventListener('click', async () => {
            await flush();
            const top = list.getBoundingClientRect().top + window.scrollY - 90;
            window.scrollTo({ top: Math.max(0, top), behavior: 'smooth' });
        });

        // ── contrôle auprès du serveur ──
        async function check(force = false) {
            if (busy || document.hidden) return;
            const now = Date.now();
            if (!force && now - lastCheck < 6000) return;
            busy = true; lastCheck = now;
            try {
                let url;
                if (isListing) {
                    const q = new URLSearchParams(location.search); q.set('after', String(latest));
                    url = `${cfg.url}?${q}`;
                } else {
                    const q = new URLSearchParams({ after: String(latest), since: String(since) });
                    if (cfg.scope) q.set('scope', cfg.scope);
                    url = `${cfg.url}?${q}`;
                }
                const res = await fetch(url, { headers: { Accept: 'application/json' }, credentials: 'same-origin', cache: 'no-store' });
                if (!res.ok) return;
                const d = await res.json();
                if (isListing) {
                    if ((d.count || 0) > 0) { pendingCount = d.count; pendingLatest = d.latest_id || 0; if (atTop() && cfg.auto !== false) await flush(); else showPill(d.count); }
                } else {
                    if (d.now) since = d.now;
                    const have = new Set([...idsInDom(), ...pending.map((p) => p.id)]);
                    (d.items || []).forEach((p) => { if (!have.has(p.id)) pending.unshift(p); });
                    pending.sort((a, b) => b.id - a.id);
                    pendingCount = pending.length;
                    if (pendingCount) { if (atTop() && cfg.auto !== false) await flush(); else showPill(pendingCount); }
                }
            } catch (e) { /* réseau coupé : le prochain contrôle réessaiera */ }
            finally { busy = false; }
        }

        // Quand je remonte tout en haut avec des nouveautés en attente, elles s'insèrent d'elles-mêmes.
        let scrollT = null;
        window.addEventListener('scroll', () => {
            if (!pendingCount || !atTop()) return;
            clearTimeout(scrollT); scrollT = setTimeout(() => { if (atTop() && pendingCount) flush(); }, 400);
        }, { passive: true });

        // ── déclencheurs ──
        const soon = () => { clearTimeout(timer); timer = setTimeout(() => check(true), Math.random() * 2000); }; // étale les demandes si beaucoup de monde est connecté
        const wire = () => {
            if (!window.Echo) return false;
            try {
                window.Echo.private('feed').listen('.FeedUpdated', (e) => {
                    if (!e || e.kind !== cfg.kind) return;
                    if (String(e.author_id) === me) return;
                    if (cfg.scope && e.scope !== cfg.scope) return;
                    soon();
                });
                window.Echo.connector?.pusher?.connection?.bind('connected', () => check(true));
                return true;
            } catch (err) { return false; }
        };
        wire();
        document.addEventListener('visibilitychange', () => { if (!document.hidden) check(true); });
        window.addEventListener('focus', () => check());
        window.addEventListener('online', () => check(true));
        window.addEventListener('pageshow', (e) => { if (e.persisted) check(true); });
        const poll = (cfg.poll ?? 45) * 1000;
        if (poll > 0) setInterval(() => check(), poll);
        // Un contrôle juste après l'ouverture : rattrape ce qui est paru entre la génération de la page et son affichage.
        setTimeout(() => check(true), 2500);
    };
}
