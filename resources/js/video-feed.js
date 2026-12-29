/* ── Lecture des vidéos dans un fil ───────────────────────────────────────────────────────────────
 *
 * Trois règles, comme sur TikTok :
 *   1. La vidéo qu'on amène à l'écran démarre toute seule, AVEC le son. Celle qu'on dépasse s'arrête et se tait.
 *   2. Elle repart là où on l'avait laissée dès qu'elle revient à l'écran, jamais à zéro.
 *   3. Une seule vidéo joue à la fois. Le bouton haut-parleur coupe ou rend le son, et ce choix est retenu
 *      d'une vidéo à l'autre et d'une page à l'autre.
 *
 * Le son au premier lancement : les navigateurs refusent le son tant que la personne n'a pas touché l'écran.
 * On démarre alors sans le son et on le rend dès le premier contact (toucher, clic ou défilement tactile).
 *
 * Le mode économie de données ne supprime pas la lecture automatique : il la rend seulement moins coûteuse
 * (rien n'est téléchargé avant que la vidéo n'arrive à l'écran, `preload="none"`, et les images sont allégées).
 *
 * Le fil (`data-video-frame`) démarre sans le son. L'environnement vidéo (`data-video-stage`) suit le même
 * réglage mais passe en plein écran, une vidéo par écran.
 */

const CLE_SON = 'attasaVideoSon';

// Le son est actif par défaut : on ne l'éteint que si la personne a appuyé sur le haut-parleur.
const sonActif = () => {
    try { return localStorage.getItem(CLE_SON) !== '0'; } catch { return true; }
};

/* ── Reprise exacte ────────────────────────────────────────────────────────────────────────────
 * Où en était chaque vidéo, retenu par adresse : si la carte est reconstruite (fil qui s'allonge,
 * retour en arrière), la vidéo ne repart pas du début.
 */
const positions = new Map();
const cle = (v) => v.currentSrc || v.src || v.dataset.src || '';
const noter = (v) => { const k = cle(v); if (k && v.currentTime > 0.5 && !v.ended) positions.set(k, v.currentTime); };
const reprendrePosition = (v) => {
    const k = cle(v), t = k ? positions.get(k) : null;
    if (!t || v.currentTime > 0.5) return;
    try { v.currentTime = t; } catch { /* flux pas encore prêt : on réessaiera au chargement */ }
};

/* ── Premier contact ───────────────────────────────────────────────────────────────────────────
 * Tant que la personne n'a rien touché, le navigateur refuse le son. On note le premier contact
 * et on rend le son à la vidéo en cours.
 */
let aTouche = false;
const premierContact = () => {
    if (aTouche) return;
    aTouche = true;
    if (!sonPermis()) return;
    videos().forEach((v) => { if (!v.paused && v.muted) v.muted = false; });
};
['pointerdown', 'touchend', 'keydown', 'click'].forEach((e) =>
    document.addEventListener(e, premierContact, { passive: true, capture: true }));
const retenirSon = (actif) => {
    try { localStorage.setItem(CLE_SON, actif ? '1' : '0'); } catch { /* navigation privée */ }
};

/**
 * Les vidéos courtes tournent en boucle, comme sur TikTok : une vidéo de trois secondes ne doit pas
 * se figer. Au-delà d'une minute, on laisse la vidéo se terminer (une boucle coûterait du forfait).
 */
const boucler = (v) => { if (v.duration && v.duration <= 60) v.loop = true; };

/** Toutes les vidéos pilotées par ce module. */
const videos = () => [...document.querySelectorAll('[data-video-frame] video, [data-video-stage] video')];

/** Applique le réglage du son partout, et prévient les boutons. */
function appliquerSon(actif) {
    retenirSon(actif);
    videos().forEach((v) => {
        // Certains navigateurs arrêtent la vidéo quand on lui rend le son : on marque qu'il faudra la relancer,
        // pour que cet arrêt ne soit pas pris pour une pause demandée par la personne.
        if (!v.paused) v.dataset.reprendre = '1';
        v.muted = !actif || liveAudible;
    });
    window.dispatchEvent(new CustomEvent('video-son', { detail: { actif } }));
    setTimeout(() => window.__attasaVideoElire?.(), 0);
}
window.attasaVideoSon = { actif: sonActif, basculer: () => appliquerSon(!sonActif()) };

/* Un live s'écoute depuis le fil : les vidéos continuent sans le son pour ne pas mêler deux voix. */
let liveAudible = false;
const sonPermis = () => sonActif() && !liveAudible;
window.addEventListener('live-apercu-son', (e) => {
    liveAudible = !!e.detail;
    videos().forEach((v) => {
        if (liveAudible) v.muted = true;
        else if (!v.paused && aTouche && sonActif()) { v.dataset.reprendre = '1'; v.muted = false; }
    });
});

/**
 * Les sons du fil. Jamais le son d'un live ou d'un appel (flux en direct, `srcObject`) : un simple défilement, par
 * exemple à l'arrivée d'un message dans le chat d'un live, le mettait en pause et plus personne n'entendait rien.
 * La musique du studio a aussi ses propres commandes.
 */
const sons = () => [...document.querySelectorAll('audio:not([data-studio-audio])')].filter((a) => !a.srcObject);

/** Arrête toutes les autres : une seule vidéo joue à la fois. */
function seule(video) {
    videos().forEach((v) => { if (v !== video && !v.paused) { v.pause(); v.dataset.reprendre = '1'; } });
    sons().forEach((a) => { if (!a.paused) a.pause(); });
}

function piloter() {
    if (!('IntersectionObserver' in window)) return;

    /** Part de la vidéo réellement à l'écran, mesurée au moment où l'on en a besoin (0 à 1). */
    function partVisible(v) {
        const r = v.getBoundingClientRect();
        if (!r.height) return 0;
        const haut = Math.max(0, Math.min(r.bottom, window.innerHeight) - Math.max(r.top, 0));
        return haut / r.height;
    }

    /**
     * Une seule vidéo joue : la plus visible, à condition d'être visible à plus de la moitié.
     * Les autres s'arrêtent et retiennent qu'il faudra reprendre là où elles en étaient.
     */
    function elire() {
        let gagnante = null, meilleure = 0;
        videos().forEach((v) => {
            if (v.dataset.auto === '0') return;          // mise en pause à la main : on la laisse tranquille
            const part = partVisible(v);
            if (part >= 0.55 && part > meilleure) { meilleure = part; gagnante = v; }
        });

        videos().forEach((v) => {
            if (v === gagnante) return;
            if (!v.paused) { noter(v); v.pause(); v.dataset.reprendre = '1'; }
        });
        sons().forEach((a) => { if (!a.paused) a.pause(); });

        if (!gagnante || !gagnante.paused) return;
        reprendrePosition(gagnante);
        gagnante.muted = !sonPermis();
        gagnante.play().then(() => { delete gagnante.dataset.reprendre; }).catch(() => {
            // Le navigateur refuse le son avant tout contact : on joue sans le son, et le son revient
            // dès que la personne touche l'écran.
            gagnante.muted = true;
            gagnante.play().then(() => { delete gagnante.dataset.reprendre; }).catch(() => {});
        });
    }

    window.__attasaVideoElire = elire;

    const io = new IntersectionObserver(() => elire(), { threshold: [0, 0.25, 0.55, 0.8, 1] });

    // Le défilement peut s'arrêter entre deux seuils : on retranche juste après, quand tout est posé.
    let repos = null;
    const auRepos = () => { clearTimeout(repos); repos = setTimeout(elire, 160); };
    window.addEventListener('scroll', auRepos, { passive: true });
    document.addEventListener('scroll', auRepos, { passive: true, capture: true });

    const surveiller = (racine) => {
        const cibles = (racine.matches?.('[data-video-frame] video, [data-video-stage] video') ? [racine] : [])
            .concat([...(racine.querySelectorAll?.('[data-video-frame] video, [data-video-stage] video') || [])]);
        cibles.forEach((v) => {
            if (v.dataset.pilote) return;
            v.dataset.pilote = '1';
            v.dataset.auto = '1';
            v.muted = !sonPermis();
            v.setAttribute('playsinline', '');
            v.addEventListener('pause', () => {
                if (v.ended) return;
                // Pause demandée par la personne (bouton du lecteur) : la vidéo ne repart pas toute seule
                if (v.dataset.reprendre !== '1') { v.dataset.auto = '0'; return; }
                // Arrêt que personne n'a demandé : certains navigateurs coupent la lecture quand on rend le son.
                // On relance, et si le navigateur s'obstine, on continue sans le son plutôt que de rester bloqué.
                const maintenant = Date.now();
                if (!v.muted && maintenant - (+v.dataset.refus || 0) < 1500) { v.muted = true; }
                else if (!v.muted) { v.dataset.refus = String(maintenant); }
                setTimeout(elire, 0);
            });
            v.addEventListener('play', () => { v.dataset.auto = '1'; if (aTouche && sonPermis()) v.muted = false; });
            v.addEventListener('timeupdate', () => noter(v));
            v.addEventListener('pause', () => noter(v));
            v.addEventListener('loadedmetadata', () => { reprendrePosition(v); boucler(v); });
            boucler(v);
            v.addEventListener('ended', () => { const k = cle(v); if (k) positions.delete(k); });
            io.observe(v);
        });
    };

    surveiller(document.body);
    new MutationObserver((ms) => ms.forEach((m) => m.addedNodes.forEach((n) => n.nodeType === 1 && surveiller(n))))
        .observe(document.body, { childList: true, subtree: true });

    // Onglet caché, écran verrouillé : rien ne continue de jouer
    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState !== 'hidden') return;
        videos().forEach((v) => { if (!v.paused) { v.pause(); v.dataset.reprendre = '1'; } });
    });

    window.addEventListener('video-son-basculer', () => appliquerSon(!sonActif()));

    // Doigt posé sur la vidéo : le rond et le petit carré s'effacent pour ne rien cacher ; ils reviennent au relâchement
    const effacer = (e) => {
        const cadre = e.target.closest?.('[data-video-frame], [data-video-stage] .video-stage-item');
        if (cadre && !e.target.closest('[data-video-rail], [data-video-original], button, .video-stage-infos')) cadre.classList.add('touche');
    };
    const remettre = () => document.querySelectorAll('.touche').forEach((c) => c.classList.remove('touche'));
    document.addEventListener('touchstart', effacer, { passive: true });
    document.addEventListener('touchend', remettre, { passive: true });
    document.addEventListener('touchcancel', remettre, { passive: true });

    // Dans l'environnement vidéo, toucher la vidéo met en pause ; toucher encore relance (façon TikTok)
    document.addEventListener('click', (e) => {
        const scene = e.target.closest?.('[data-video-stage] .video-stage-item');
        if (!scene || e.target.closest('a, button')) return;
        const v = scene.querySelector('video');
        if (!v) return;
        if (v.paused) { v.dataset.auto = '1'; v.muted = !sonPermis(); v.play().catch(() => { v.muted = true; v.play().catch(() => {}); }); }
        else { v.dataset.auto = '0'; v.pause(); }
    });
}

export function registerVideoFeed() {
    if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', piloter);
    else piloter();
}
