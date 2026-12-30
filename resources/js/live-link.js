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
        timer = setTimeout(attempt, Math.min(8000, 700 * 2 ** tries++));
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

/**
 * « Connecté » ne veut pas dire « je reçois » : il arrive que la connexion reste ouverte sans qu'aucune image ni aucun
 * son n'arrive (piste jamais reliée, réseau du téléphone qui a changé). Rien ne le signalait, la personne attendait
 * devant un écran figé. On compte les octets reçus : quand plus rien n'arrive alors que quelqu'un émet, on rejoint.
 *
 * Les essais s'espacent puis s'arrêtent : si c'est l'émetteur qui n'envoie plus rien, se reconnecter n'y change rien.
 *
 * @param room     () => la salle LiveKit en cours, ou null
 * @param onStall  () => rejoint le live
 */
export function watchReception({ room, onStall, every = 4000, patience = [12000, 45000, 120000] }) {
    let seen = -1, since = 0, stalls = 0, current = null, busy = false;

    const check = async () => {
        const r = room();
        if (busy || !r || r.state !== 'connected' || document.hidden || navigator.onLine === false) { since = 0; return; }
        if (r !== current) { current = r; seen = -1; since = 0; }
        const expected = [...r.remoteParticipants.values()].flatMap((p) => [...p.trackPublications.values()]).filter((pub) => !pub.isMuted);
        if (!expected.length) { since = 0; return; }
        busy = true;
        let bytes = 0;
        try {
            for (const pub of expected) {
                const report = await pub.track?.getRTCStatsReport?.();
                report?.forEach((s) => { if (s.type === 'inbound-rtp') bytes += s.bytesReceived || 0; });
            }
        } catch { busy = false; return; }
        busy = false;
        if (room() !== r) return;
        if (bytes > 0 && bytes !== seen) {                     // ça arrive
            if (seen >= 0) stalls = 0;
            seen = bytes; since = 0; return;
        }
        seen = bytes;
        if (!since) { since = Date.now(); return; }
        if (stalls < patience.length && Date.now() - since >= patience[stalls]) { stalls++; since = 0; onStall(); }
    };

    const timer = setInterval(check, every);
    return () => clearInterval(timer);
}
