/*
 * Découpage de la personne sur un fil à part : le calcul (MediaPipe, licence Apache 2.0) ne bloque plus l'affichage,
 * la caméra reste donc fluide même sur un téléphone modeste. Reçoit une petite image, renvoie son masque.
 */
'use strict';
self.exports = {};
let segmenter = null;
let canvas = null;
let ctx = null;

async function prepare() {
    importScripts('./vision.js');
    const { ImageSegmenter } = self.exports;
    const files = { wasmLoaderPath: './vision_wasm_internal.js', wasmBinaryPath: './vision_wasm_internal.wasm' };
    const options = (delegate) => ({
        baseOptions: { modelAssetPath: './selfie.tflite', delegate },
        runningMode: 'VIDEO', outputConfidenceMasks: true, outputCategoryMask: false,
        canvas: new OffscreenCanvas(1, 1),
    });
    try { segmenter = await ImageSegmenter.createFromOptions(files, options('GPU')); }
    catch { segmenter = await ImageSegmenter.createFromOptions(files, options('CPU')); }
}

let last = 0;
function cut(image) {
    let out = null;
    last = Math.max(last + 1, Math.round(performance.now()));   // l'horodatage doit toujours avancer
    segmenter.segmentForVideo(image, last, (result) => {
        const mask = result.confidenceMasks[0];
        const { width, height } = mask;
        const confidence = mask.getAsFloat32Array();
        if (!canvas || canvas.width !== width || canvas.height !== height) {
            canvas = new OffscreenCanvas(width, height);
            ctx = canvas.getContext('2d');
        }
        const pixels = ctx.createImageData(width, height);
        for (let i = 0, j = 3; i < confidence.length; i++, j += 4) pixels.data[j] = confidence[i] * 255;
        ctx.putImageData(pixels, 0, 0);
        out = canvas.transferToImageBitmap();
    });
    return out;
}

self.onmessage = async ({ data }) => {
    try {
        if (data.type === 'prepare') {
            await prepare();
            self.postMessage({ type: 'ready' });
        } else {
            const mask = cut(data.image);
            data.image.close();
            self.postMessage({ type: 'mask', mask }, mask ? [mask] : []);
        }
    } catch (e) {
        self.postMessage({ type: 'error', message: String((e && e.message) || e) });
    }
};
