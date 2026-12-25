/* ── Temps réellement regardé / écouté ────────────────────────────────────────────────────────
 *
 * Mesure le temps où une vidéo ou un audio joue vraiment : lecture en cours, onglet visible.
 * Rien n'est compté quand la lecture est en pause, quand l'onglet passe en arrière-plan, ni quand
 * la personne a simplement fait défiler la publication.
 *
 * L'envoi part toutes les vingt secondes, et une dernière fois quand on quitte la page
 * (sendBeacon, qui survit à la fermeture). Léger : un seul petit message pour tous les lecteurs.
 *
 * Un lecteur est suivi dès qu'il porte data-watch-post="<id de la publication>".
 */

const INTERVALLE = 20000;      // envoi toutes les 20 s
const MAX_PAS = 30;            // un saut de plus de 30 s (avance rapide, reprise) ne compte pas

const attente = new Map();     // id de publication → { seconds, debut }
let minuterie = null;

const ajouter = (id, secondes, debut) => {
    const e = attente.get(id) || { seconds: 0, debut: false };
    e.seconds += secondes;
    e.debut = e.debut || debut;
    attente.set(id, e);
};

function paquet() {
    const temps = [];
    attente.forEach((v, post_id) => {
        const s = Math.round(v.seconds);
        if (s > 0 || v.debut) temps.push({ post_id, seconds: Math.min(s, 900), debut: v.debut });
    });
    attente.clear();
    return temps;
}

function envoyer({ balise = false } = {}) {
    const temps = paquet();
    if (! temps.length) return;
    const corps = JSON.stringify({ temps, _token: window.csrfToken });
    if (balise && navigator.sendBeacon) {
        navigator.sendBeacon('/temps-de-lecture', new Blob([corps], { type: 'application/json' }));
        return;
    }
    fetch('/temps-de-lecture', {
        method: 'POST', keepalive: true, body: corps,
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': window.csrfToken },
    }).catch(() => { /* hors ligne : ce temps-là est perdu, sans conséquence */ });
}

function suivre(media) {
    const id = parseInt(media.dataset.watchPost || '', 10);
    if (! id || media.dataset.watchSuivi) return;
    media.dataset.watchSuivi = '1';

    let dernier = null;   // horodatage de la dernière mesure, tant que ça joue

    const demarrer = () => { dernier = performance.now(); };
    const mesurer = () => {
        if (dernier === null) return;
        const maintenant = performance.now();
        const ecoule = (maintenant - dernier) / 1000;
        dernier = maintenant;
        if (ecoule > 0 && ecoule <= MAX_PAS && ! media.paused && ! media.ended && document.visibilityState === 'visible') {
            ajouter(id, ecoule, false);
        }
    };
    const arreter = () => { mesurer(); dernier = null; };

    media.addEventListener('play', () => { ajouter(id, 0, true); demarrer(); });
    media.addEventListener('playing', demarrer);
    media.addEventListener('timeupdate', mesurer);
    media.addEventListener('pause', arreter);
    media.addEventListener('ended', arreter);
    media.addEventListener('waiting', arreter);
    media.addEventListener('emptied', arreter);
}

function balayer(racine) {
    const sel = 'video[data-watch-post], audio[data-watch-post]';
    if (racine.matches?.(sel)) suivre(racine);
    racine.querySelectorAll?.(sel).forEach(suivre);
}

export function registerWatchTime() {
    balayer(document.body);
    new MutationObserver((ms) => ms.forEach((m) => m.addedNodes.forEach((n) => n.nodeType === 1 && balayer(n))))
        .observe(document.body, { childList: true, subtree: true });

    minuterie = setInterval(() => envoyer(), INTERVALLE);
    document.addEventListener('visibilitychange', () => { if (document.visibilityState === 'hidden') envoyer({ balise: true }); });
    window.addEventListener('pagehide', () => { clearInterval(minuterie); envoyer({ balise: true }); });
}
