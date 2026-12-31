/**
 * Un live croisé dans le fil ou dans la liste se voit et s'entend tout de suite, sans y entrer (comme sur TikTok).
 * Un seul à la fois : celui qui est à l'écran. On écoute sans être compté ni annoncé à l'animateur ; toucher la carte
 * fait entrer dans le live.
 */
const CARTES = '[data-live-preview]';

const ICONE = (on) => `<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M11 5 6 9H3v6h3l5 4V5Z" fill="currentColor"/>${on
    ? '<path d="M15.5 8.5a5 5 0 0 1 0 7M18.5 5.5a9 9 0 0 1 0 13" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>'
    : '<path d="m16 9 5 6M21 9l-5 6" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>'}</svg>`;

export function registerLivePreview() {
    // Un live peut commencer après l'ouverture de la page : on attend alors sa carte
    const demarrer = () => {
        if (!('IntersectionObserver' in window)) return;
        if (document.querySelector(CARTES)) return piloter();
        const guet = new MutationObserver(() => { if (document.querySelector(CARTES)) { guet.disconnect(); piloter(); } });
        guet.observe(document.body, { childList: true, subtree: true });
    };
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', demarrer);
    else demarrer();
}

function piloter() {
    const parts = new Map();      // carte → part visible (0 à 1), rognage du bandeau horizontal compris
    let actuel = null;            // { carte, room, bouton, sons: [], bloque }
    let vise = null, attente = null, appel = false, partie = false, audible = false;

    const sonVoulu = () => window.attasaVideoSon?.actif() ?? true;

    const annoncer = (oui) => {
        if (oui === audible) return;
        audible = oui;
        window.dispatchEvent(new CustomEvent('live-apercu-son', { detail: oui }));
    };

    const peindre = () => {
        if (!actuel?.bouton) return;
        const s = actuel, voulu = sonVoulu(), on = voulu && !s.bloque;
        s.sons.forEach((a) => { a.muted = !voulu; });
        const texte = voulu && s.bloque ? (window.trad?.('Toucher pour entendre') ?? 'Toucher pour entendre') : '';
        s.bouton.innerHTML = ICONE(on) + (texte ? `<span>${texte}</span>` : '');
        s.bouton.setAttribute('aria-label', window.trad?.(on ? 'Couper le son' : 'Activer le son') ?? 'Son');
        annoncer(on && s.sons.length > 0);
    };

    /** Le navigateur peut refuser le son tant que la personne n'a rien touché : on réessaie au premier appui. */
    const jouer = () => {
        const s = actuel;
        if (!s?.sons.length) return;
        Promise.all(s.sons.map((a) => a.play())).then(() => { s.bloque = false; }, () => { s.bloque = true; })
            .finally(() => { if (actuel === s) peindre(); });
    };

    const arreter = () => {
        clearTimeout(attente); attente = null; vise = null;
        const s = actuel; actuel = null;
        if (!s) return;
        s.room?.disconnect();
        s.carte.classList.remove('lp-on');
        s.carte.querySelectorAll('.lp-video, .lp-son, audio').forEach((e) => e.remove());
        annoncer(false);
    };

    async function ouvrir(carte) {
        const s = actuel = { carte, room: null, bouton: null, sons: [], bloque: false };
        try {
            const reponse = await fetch(`/live/${carte.dataset.livePreview}/ecoute`, {
                method: 'POST', credentials: 'same-origin', headers: { 'X-CSRF-TOKEN': window.csrfToken, Accept: 'application/json' },
            });
            if (!reponse.ok) {
                if ([403, 404, 409, 503].includes(reponse.status)) carte.dataset.lpOff = '1';   // terminé ou pas pour moi
                return;
            }
            const data = await reponse.json();
            const { Room, RoomEvent, Track } = await import('livekit-client');
            if (actuel !== s) return;
            const room = s.room = new Room({ adaptiveStream: { pixelDensity: 1 }, singlePeerConnection: false });
            // Forfait limité : la voix seule suffit pour savoir ce qui se dit, l'image reste la vignette
            const econome = !!window.attasaEconomie?.();
            const vouloir = (pub, personne) => pub.setSubscribed(
                pub.kind === Track.Kind.Audio || (!econome && personne.identity === data.host && pub.source === Track.Source.Camera));
            room.on(RoomEvent.TrackPublished, vouloir);
            room.on(RoomEvent.TrackSubscribed, (track) => {
                if (actuel !== s) return;
                const el = track.attach();
                if (track.kind === Track.Kind.Video) {
                    el.muted = true; el.playsInline = true; el.className = 'lp-video';
                    carte.querySelector('.lp-video')?.remove();
                    carte.prepend(el);
                    carte.classList.add('lp-on');
                } else {
                    el.muted = !sonVoulu();
                    carte.appendChild(el);
                    s.sons.push(el);
                    jouer();
                }
            });
            room.on(RoomEvent.TrackUnsubscribed, (track) => track.detach().forEach((el) => {
                s.sons = s.sons.filter((a) => a !== el);
                el.remove();
                if (track.kind === Track.Kind.Video) carte.classList.remove('lp-on');
            }));
            room.on(RoomEvent.Disconnected, () => { if (actuel === s) { arreter(); setTimeout(choisir, 3000); } });
            await room.connect(data.url, data.token, { autoSubscribe: false });
            if (actuel !== s) { room.disconnect(); return; }
            room.remoteParticipants.forEach((p) => p.trackPublications.forEach((pub) => vouloir(pub, p)));

            s.bouton = document.createElement('button');
            s.bouton.type = 'button';
            s.bouton.className = 'lp-son';
            s.bouton.addEventListener('click', (e) => {
                e.preventDefault(); e.stopPropagation();
                if (s.bloque) { room.startAudio().catch(() => {}); jouer(); } else window.attasaVideoSon?.basculer();
            });
            carte.appendChild(s.bouton);
            peindre();
        } catch (e) {
            console.warn('Aperçu du live', e);
            if (actuel === s) arreter();
        }
    }

    /** La première carte bien visible, dans l'ordre de la page. */
    function choisir() {
        if (partie || appel || document.hidden) return arreter();
        const carte = [...parts.keys()].filter((c) => c.isConnected && c.dataset.lpOff !== '1' && parts.get(c) >= 0.6)
            .sort((a, b) => (a.compareDocumentPosition(b) & Node.DOCUMENT_POSITION_FOLLOWING ? -1 : 1))[0] ?? null;
        if (carte === vise) return;
        arreter();                       // annule aussi une ouverture en attente, si la carte a déjà défilé
        vise = carte;
        // Court arrêt sur la carte avant d'ouvrir : un défilement rapide ne consomme rien
        if (carte) attente = setTimeout(() => ouvrir(carte), 500);
    }

    const io = new IntersectionObserver((entrees) => {
        entrees.forEach((e) => parts.set(e.target, e.intersectionRatio));
        choisir();
    }, { threshold: [0, 0.6, 1] });
    const suivre = () => document.querySelectorAll(CARTES).forEach((c) => io.observe(c));     // déjà suivie : sans effet
    suivre();
    let resuivre = null;
    new MutationObserver(() => {
        clearTimeout(resuivre);
        resuivre = setTimeout(() => {
            [...parts.keys()].forEach((c) => { if (!c.isConnected) { parts.delete(c); io.unobserve(c); } });
            suivre(); choisir();
        }, 300);
    }).observe(document.body, { childList: true, subtree: true });

    ['pointerup', 'touchend', 'click', 'keydown'].forEach((ev) => document.addEventListener(ev, () => {
        if (actuel?.bloque) { actuel.room?.startAudio().catch(() => {}); jouer(); }
    }, { capture: true, passive: true }));
    window.addEventListener('video-son', () => { peindre(); jouer(); });
    window.addEventListener('appel-visible', (e) => { appel = !!e.detail; choisir(); });
    document.addEventListener('visibilitychange', choisir);
    window.addEventListener('pagehide', () => { partie = true; arreter(); });
    window.addEventListener('pageshow', () => { partie = false; choisir(); });
}
