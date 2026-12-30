/**
 * Détourage de la personne devant la caméra (MediaPipe, licence Apache 2.0), pour mettre une photo ou une vidéo derrière elle.
 * Tout se passe sur le téléphone : aucune image n'est envoyée ailleurs. Les fichiers (public/detourage, environ 4 Mo
 * compressés) ne sont téléchargés que par l'hôte qui choisit un arrière-plan, puis gardés par le navigateur.
 */
let loading = null;

const script = (src) => new Promise((ok, ko) => {
    const s = document.createElement('script');
    s.src = src; s.onload = ok; s.onerror = () => { s.remove(); ko(new Error('script')); };
    document.head.appendChild(s);
});

/**
 * Découpage sur un fil à part : le calcul ne bloque jamais l'affichage. La première version bloquait le navigateur
 * environ 50 ms à chaque masque, d'où une image saccadée dès qu'on mettait un arrière-plan.
 */
function onThread() {
    if (typeof Worker !== 'function' || typeof OffscreenCanvas !== 'function' || typeof createImageBitmap !== 'function') return Promise.reject(new Error('fil'));
    return new Promise((ok, ko) => {
        const worker = new Worker('/detourage/v2/fil.js');
        let waiting = null, mask = null;
        const fail = (message) => {
            clearTimeout(tooLong); worker.terminate(); loading = null;
            const error = new Error(message);
            waiting?.ko(error); waiting = null; ko(error);
        };
        const tooLong = setTimeout(() => fail('trop long'), 180000);
        worker.onerror = () => fail('fil');
        worker.onmessage = ({ data }) => {
            if (data.type === 'error') return fail(data.message);
            if (data.type === 'ready') {
                clearTimeout(tooLong);
                return ok(async (image) => {
                    const bitmap = await createImageBitmap(image);
                    return new Promise((done, failed) => { waiting = { ok: done, ko: failed }; worker.postMessage({ type: 'cut', image: bitmap }, [bitmap]); });
                });
            }
            mask?.close?.(); mask = data.mask;
            waiting?.ok(mask); waiting = null;
        };
        worker.postMessage({ type: 'prepare' });
    });
}

/** Ancienne méthode, sur le fil principal : secours des navigateurs qui ne savent pas découper à part. */
async function onPage() {
    if (!window.SelfieSegmentation) await script('/detourage/selfie_segmentation.js');
    const seg = new window.SelfieSegmentation({ locateFile: (f) => '/detourage/' + f });
    seg.setOptions({ modelSelection: 0, selfieMode: false });
    let mask = null;
    seg.onResults((r) => { mask = r.segmentationMask; });
    await seg.initialize();
    return async (image) => { await seg.send({ image }); return mask; };
}

/** Renvoie une fonction `masque(image) → Promise<masque>` ; rejette si l'appareil ne sait pas le faire. */
export function loadCutout() {
    loading ??= onThread().catch(onPage).catch((e) => { loading = null; throw e; });
    return loading;
}
