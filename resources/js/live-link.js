/**
 * Un live ne doit pas s'éteindre tout seul. Sur un téléphone, la connexion tombe dès que l'écran s'éteint, qu'on passe
 * à une autre application ou que le réseau change : sans reprise automatique, l'animateur croyait être en direct alors
 * que plus personne ne l'entendait. Ce module reprend la connexion et garde l'écran allumé pendant le live.
 */

/** Fins de connexion voulues (valeurs de DisconnectReason chez LiveKit) : on ne les contrarie pas. */
export const COUPURE = { DOUBLON: 2, RETIRE: 4, FINI: 5 };

/**
 * @param isLive      () => true tant que le live est en cours et qu'on veut y être
 * @param isUp        () => true si la connexion est établie ou en train de s'établir
 * @param reconnect   () => Promise : quitte puis rejoint
 * @param publisher   () => true si cette personne émet (animateur, invité)
 * @param heal        () => Promise : au retour sur l'application, rouvre ce que le téléphone a fermé (caméra, micro)
 * @param onState     (enCours) => affiche ou retire « Reconnexion… »
 */
export function liveLink({ isLive, isUp, reconnect, publisher = () => false, heal, onState }) {
    let timer = null, tries = 0, busy = false, lock = null, stopped = false;

    const awake = async () => {
        if (stopped || document.hidden || !isLive() || (lock && !lock.released)) return;
        try { lock = await navigator.wakeLock?.request('screen'); } catch { /* refusé (batterie faible…) */ }
    };

    const done = () => { tries = 0; onState?.(false); awake(); };

    const attempt = async () => {
        clearTimeout(timer); timer = null;
        if (stopped || busy || !isLive()) return;
        if (isUp()) return done();
        onState?.(true);
        // Caméra et micro ne s'ouvrent pas en arrière-plan, et rien ne passe sans réseau : le retour relancera
        if ((publisher() && document.hidden) || navigator.onLine === false) return;
        busy = true;
        try { await reconnect(); } catch { /* nouvel essai plus bas */ } finally { busy = false; }
        if (stopped) return;
        if (isUp() || !isLive()) return done();
        onState?.(true);
        clearTimeout(timer);
        timer = setTimeout(attempt, Math.min(15000, 700 * 2 ** tries++));
    };

    /** La connexion est tombée. La courte attente évite de rejoindre quand la page est simplement en train de se fermer. */
    const retry = () => {
        if (stopped || busy || !isLive()) return;      // pendant un essai, c'est l'essai qui programme le suivant
        onState?.(true);
        clearTimeout(timer);
        timer = setTimeout(attempt, 600);
    };

    const back = () => {
        if (stopped || document.hidden || !isLive()) return;
        awake();
        if (isUp()) { heal?.(); return; }
        tries = 0;
        retry();
    };
    document.addEventListener('visibilitychange', back);
    window.addEventListener('online', back);
    window.addEventListener('pageshow', back);

    return {
        retry,
        awake,
        stop() {
            stopped = true; clearTimeout(timer); onState?.(false);
            lock?.release?.().catch(() => {}); lock = null;
            document.removeEventListener('visibilitychange', back);
            window.removeEventListener('online', back);
            window.removeEventListener('pageshow', back);
        },
    };
}
