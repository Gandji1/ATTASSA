/*
 * Micro des APPELS passé par un filtre neuronal de bruit (RNNoise), exécuté sur l'appareil : moteurs,
 * marché, ventilateur, foule sont retirés et la voix reste. Rien n'est envoyé à un service extérieur.
 * L'annulation d'écho et le réglage automatique du volume restent ceux du téléphone, appliqués avant.
 * Module chargé seulement pour un appel.
 */
import workletUrl from '@sapphi-red/web-noise-suppressor/rnnoiseWorklet.js?url';
import wasmUrl from '@sapphi-red/web-noise-suppressor/rnnoise.wasm?url';
import simdUrl from '@sapphi-red/web-noise-suppressor/rnnoise_simd.wasm?url';

let binaire;   // le filtre (150 Ko) n'est téléchargé qu'une fois

const capter = (noiseSuppression) => navigator.mediaDevices.getUserMedia({
    audio: { echoCancellation: true, noiseSuppression, autoGainControl: true, channelCount: 1, sampleRate: 48000 },
});

/** Télécharge le filtre à l'avance (pendant la sonnerie). */
export async function preparerFiltre() {
    const { loadRnnoise } = await import('@sapphi-red/web-noise-suppressor');
    binaire ??= loadRnnoise({ url: wasmUrl, simdUrl }).catch((e) => { binaire = undefined; throw e; });
    return binaire;
}

/**
 * Micro filtré : { piste, ctx, fermer(), secours() }. Lève une erreur si l'appareil ne permet pas
 * le filtrage : l'appel utilise alors le micro ordinaire.
 */
export async function microFiltre() {
    const brut = await capter(false);
    let ctx;
    try {
        ctx = new AudioContext({ sampleRate: 48000, latencyHint: 'interactive' });
        await Promise.race([ctx.resume(), new Promise((r) => setTimeout(r, 1500))]);
        if (ctx.state !== 'running') throw new Error('traitement audio bloqué');

        const { RnnoiseWorkletNode } = await import('@sapphi-red/web-noise-suppressor');
        const wasmBinary = await preparerFiltre();
        await ctx.audioWorklet.addModule(workletUrl);

        const grave = ctx.createBiquadFilter(); grave.type = 'highpass'; grave.frequency.value = 90;   // grondements et vent
        const filtre = new RnnoiseWorkletNode(ctx, { maxChannels: 1, wasmBinary });
        // Voix égalisée : les mots dits bas remontent, les éclats sont retenus (le compresseur compense lui-même le volume)
        const niveau = ctx.createDynamicsCompressor();
        niveau.threshold.value = -28; niveau.knee.value = 20; niveau.ratio.value = 3; niveau.attack.value = 0.005; niveau.release.value = 0.2;
        const sortie = ctx.createMediaStreamDestination(); sortie.channelCount = 1;
        ctx.createMediaStreamSource(brut).connect(grave).connect(filtre).connect(niveau).connect(sortie);

        let secours;
        return {
            piste: sortie.stream.getAudioTracks()[0],
            ctx,
            /** Le téléphone a suspendu le traitement : on repasse au micro ordinaire pour ne pas devenir muet. */
            async secours() { secours ??= await capter(true); return secours.getAudioTracks()[0]; },
            fermer() {
                ctx.onstatechange = null;
                try { filtre.destroy(); } catch {}
                brut.getTracks().forEach((t) => t.stop());
                secours?.getTracks().forEach((t) => t.stop());
                ctx.close().catch(() => {});
            },
        };
    } catch (e) {
        brut.getTracks().forEach((t) => t.stop());
        ctx?.close().catch(() => {});
        throw e;
    }
}
