/**
 * La plateforme en direct : les j'aime, commentaires, partages et vues des publications affichées bougent tout seuls,
 * sans recharger ni tirer l'écran.
 *  • instantané : le serveur annonce « cette publication a bougé » (canal privé « feed ») ; les totaux d'une publication
 *    publique sont dans l'annonce, sinon ce navigateur les demande (/posts/compteurs, règles de confidentialité appliquées) ;
 *  • secours : relevé périodique de ce qui est à l'écran (visiteurs, connexion directe coupée, vues).
 * Chaque mise à jour est relayée dans la page par l'événement « post-compteurs » {id, r, c, s, v}.
 */
export function registerDirect() {
    const aDemander = new Set();
    const alEcran = new Set();
    let minuterie = null, enCours = false, dernier = 0;

    const diffuser = (detail) => window.dispatchEvent(new CustomEvent('post-compteurs', { detail }));
    const idDe = (el) => parseInt(el.dataset.viewPost, 10);
    const affiche = (id) => !!document.querySelector(`[data-view-post="${id}"]`);

    async function relever() {
        if (enCours || !aDemander.size || document.hidden || !navigator.onLine) return;
        enCours = true;
        const ids = [...aDemander].slice(0, 40);
        ids.forEach((i) => aDemander.delete(i));
        try {
            const r = await fetch('/posts/compteurs?ids=' + ids.join(','), { headers: { Accept: 'application/json' }, credentials: 'same-origin', cache: 'no-store' });
            if (r.ok) Object.entries((await r.json()).posts || {}).forEach(([id, t]) => diffuser({ id: Number(id), ...t }));
        } catch { /* réseau coupé : le prochain relevé réessaiera */ }
        finally {
            enCours = false;
            if (aDemander.size) bientot();
        }
    }
    const bientot = (delai = 500) => { clearTimeout(minuterie); minuterie = setTimeout(relever, delai); };
    const releverEcran = () => { alEcran.forEach((el) => (el.isConnected ? aDemander.add(idDe(el)) : alEcran.delete(el))); dernier = Date.now(); bientot(50); };

    // Publications actuellement à l'écran (et un peu au-delà), y compris celles qui arrivent ensuite
    const vue = 'IntersectionObserver' in window
        ? new IntersectionObserver((es) => es.forEach((e) => (e.isIntersecting ? alEcran.add(e.target) : alEcran.delete(e.target))), { rootMargin: '300px 0px' })
        : null;
    const observer = (racine) => {
        if (!vue) return;
        if (racine.matches?.('[data-view-post]')) vue.observe(racine);
        racine.querySelectorAll?.('[data-view-post]').forEach((el) => vue.observe(el));
    };

    const connecte = () => window.Echo?.connector?.pusher?.connection?.state === 'connected';
    let branche = false;
    function brancher() {
        if (branche || !window.Echo || !window.authUserId) return;
        branche = true;
        try {
            window.Echo.private('feed').listen('.PostUpdated', (e) => {
                if (!e?.id || !affiche(e.id)) return;
                if (e.r === undefined) { aDemander.add(e.id); bientot(300 + Math.random() * 700); }
                else diffuser({ id: e.id, r: e.r, c: e.c, s: e.s });
            });
            window.Echo.private('feed').listen('.FeedUpdated', (e) => {
                if (e?.kind === 'story' || e?.kind === 'live') regionsAjour(e.kind);
            });
            // Ce qui a bougé pendant une coupure de la connexion directe
            window.Echo.connector?.pusher?.connection?.bind('connected', () => releverEcran());
        } catch { branche = false; }
    }

    // ── morceaux de page qui se rechargent seuls (stories et lives, notifications, demandes d'amis…) ──
    const regions = () => [...document.querySelectorAll('[data-direct]')];
    const attentes = new Map();
    let regionsVues = Date.now();
    const occupee = (zone) => zone.contains(document.activeElement) && /INPUT|TEXTAREA|SELECT/.test(document.activeElement.tagName)
        || !!zone.querySelector('[data-story-ouverte]');
    async function rafraichirRegion(zone) {
        if (!zone.isConnected || document.hidden || !navigator.onLine || occupee(zone)) return;
        try {
            const r = await fetch(zone.dataset.directUrl || location.href, { headers: { Accept: 'text/html' }, credentials: 'same-origin', cache: 'no-store' });
            if (!r.ok || r.redirected) return;
            const doc = new DOMParser().parseFromString(await r.text(), 'text/html');
            const neuf = doc.querySelector(`[data-direct="${zone.dataset.direct}"]`);
            if (!neuf || neuf.dataset.signature === zone.dataset.signature || occupee(zone)) return;
            zone.innerHTML = neuf.innerHTML;     // Alpine initialise de lui-même ce qui arrive
            zone.dataset.signature = neuf.dataset.signature;
        } catch { /* réseau coupé : on réessaiera */ }
    }
    /** « quand » : sorte de nouveauté (story, live, notification) ; sans argument, toutes les zones. */
    function regionsAjour(quand, delai = 800) {
        regions().filter((z) => !quand || (z.dataset.directQuand || '').split(',').includes(quand)).forEach((zone) => {
            clearTimeout(attentes.get(zone));
            attentes.set(zone, setTimeout(() => rafraichirRegion(zone), delai + Math.random() * 1500));
        });
    }

    function demarrer() {
        observer(document.body);
        new MutationObserver((ms) => ms.forEach((m) => m.addedNodes.forEach((n) => n.nodeType === 1 && observer(n))))
            .observe(document.body, { childList: true, subtree: true });
        brancher();
        document.addEventListener('visibilitychange', () => {
            if (document.hidden) return;
            releverEcran();
            if (Date.now() - regionsVues > 30000) { regionsVues = Date.now(); regionsAjour(null, 100); }
        });
        window.addEventListener('online', () => { releverEcran(); regionsAjour(null, 500); });
        window.addEventListener('attasa:notification', () => regionsAjour('notification'));
        window.addEventListener('pageshow', (e) => { if (e.persisted) releverEcran(); });
        // Page rouverte depuis la copie gardée dans l'appareil : ses chiffres peuvent dater
        setTimeout(releverEcran, 1500);
        setInterval(() => {
            brancher();
            if (document.hidden) return;
            const eco = !!window.attasaEconomie?.();
            const attente = (connecte() ? 40000 : 12000) * (eco ? 2 : 1);
            if (Date.now() - dernier >= attente) releverEcran();
        }, 4000);
    }

    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', demarrer);
    else demarrer();
}
