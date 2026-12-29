/**
 * Détourage de la personne devant la caméra (MediaPipe, licence Apache 2.0), pour mettre une photo ou une vidéo derrière elle.
 * Tout se passe sur le téléphone : aucune image n'est envoyée ailleurs. Les fichiers (public/detourage, environ 6 Mo)
 * ne sont téléchargés que par l'hôte qui choisit un arrière-plan, puis gardés par le navigateur.
 */
let loading = null;

const script = (src) => new Promise((ok, ko) => {
    const s = document.createElement('script');
    s.src = src; s.onload = ok; s.onerror = () => { s.remove(); ko(new Error('script')); };
    document.head.appendChild(s);
});

/** Renvoie une fonction `masque(image) → Promise<masque>` ; rejette si l'appareil ne sait pas le faire. */
export function loadCutout() {
    loading ??= (async () => {
        if (!window.SelfieSegmentation) await script('/detourage/selfie_segmentation.js');
        const seg = new window.SelfieSegmentation({ locateFile: (f) => '/detourage/' + f });
        seg.setOptions({ modelSelection: 0, selfieMode: false });
        let mask = null;
        seg.onResults((r) => { mask = r.segmentationMask; });
        await seg.initialize();
        return async (image) => { await seg.send({ image }); return mask; };
    })().catch((e) => { loading = null; throw e; });
    return loading;
}
