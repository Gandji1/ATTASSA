/**
 * Caméra de l'hôte, légère et stable.
 *
 * La vidéo brute de la caméra est recadrée en portrait (9:16) dans un petit canvas (540×960, 24 images/s) puis le flux du canvas
 * est publié dans LiveKit. Une seule piste est publiée pendant tout le live : retourner la caméra, zoomer, miroiter ou
 * changer de filtre ne change que ce qui est dessiné, sans jamais republier (donc sans coupure ni saccade chez les spectateurs).
 *
 *  - zoom : matériel (`track.applyConstraints({ advanced: [{ zoom }] })`) quand la caméra le permet, sinon recadrage numérique ;
 *  - miroir : inversion horizontale de l'image envoyée (activé par défaut sur la caméra avant) ;
 *  - filtres : `ctx.filter` n'est appliqué que si un filtre est choisi (coûteux sinon) ;
 *  - dessin synchronisé sur les images de la caméra (`requestVideoFrameCallback`) pour éviter de redessiner pour rien.
 */
export const FILTERS = {
    none:    { label: 'Normal',   emoji: '🙂', css: '' },
    glow:    { label: 'Éclat',    emoji: '✨', css: 'brightness(1.08) contrast(.94) saturate(1.12) blur(.5px)' },
    warm:    { label: 'Chaud',    emoji: '🌅', css: 'sepia(.25) saturate(1.3) hue-rotate(-8deg) brightness(1.05)' },
    cool:    { label: 'Froid',    emoji: '🧊', css: 'saturate(1.1) hue-rotate(14deg) brightness(1.03) contrast(1.05)' },
    pop:     { label: 'Pop',      emoji: '🎨', css: 'saturate(1.8) contrast(1.15)' },
    vintage: { label: 'Vintage',  emoji: '📼', css: 'sepia(.55) contrast(.95) brightness(1.05) saturate(1.2)' },
    dream:   { label: 'Rêve',     emoji: '🦄', css: 'brightness(1.1) saturate(1.3) hue-rotate(-20deg) blur(.7px)' },
    bw:      { label: 'Noir&blanc', emoji: '🎞️', css: 'grayscale(1) contrast(1.15)' },
};

/** Réglages vidéo envoyés à LiveKit : assez léger pour tenir sur la 4G, assez net pour un écran de téléphone. */
export const PUBLISH_VIDEO = {
    width: 540, height: 960, fps: 24,
    encoding: { maxBitrate: 1_100_000, maxFramerate: 24 },
};

export const ZOOM_MAX = 5;

/** Le canvas + captureStream sont-ils disponibles ? (nécessaire pour le zoom numérique, le miroir et le flux stable) */
export function cameraPipelineSupported() {
    return typeof document !== 'undefined' && typeof HTMLCanvasElement !== 'undefined'
        && typeof HTMLCanvasElement.prototype.captureStream === 'function';
}

/** `ctx.filter` (absent de Safari) : sans lui, seul le filtre « Normal » est proposé. */
export function filtersSupported() {
    return cameraPipelineSupported() && 'filter' in CanvasRenderingContext2D.prototype;
}

export class FilteredCamera {
    constructor({ facing = 'user', filter = 'none', mirror = null, zoom = 1, width = PUBLISH_VIDEO.width, height = PUBLISH_VIDEO.height, fps = PUBLISH_VIDEO.fps, source = null } = {}) {
        this.facing = facing; this.filter = filter; this.w = width; this.h = height; this.fps = fps;
        this.mirror = mirror === null ? facing === 'user' : !!mirror;   // miroir : par défaut sur la caméra avant seulement
        this.zoom = 1; this.wantedZoom = Math.max(1, zoom);
        this.hwZoom = null;            // { min, max, step } si le zoom matériel est disponible
        this.source = source;          // flux déjà ouvert (tests : canvas.captureStream())
        this.stream = null; this.out = null; this._watch = null; this._vfc = null; this._stopped = false; this._lastDraw = 0;
        this.canvas = document.createElement('canvas');
        this.canvas.width = width; this.canvas.height = height;
        this.ctx = this.canvas.getContext('2d', { alpha: false, desynchronized: true });
        this.video = document.createElement('video');
        this.video.muted = true; this.video.playsInline = true; this.video.autoplay = true;
    }

    async openStream() {
        if (this.source) return this.source;
        // 960×540 suffit pour recadrer en 540×960 : une capture plus lourde fait ramer les téléphones d'entrée de gamme
        const base = { width: { ideal: 960 }, height: { ideal: 540 }, frameRate: { ideal: this.fps, max: 30 } };
        try {
            return await navigator.mediaDevices.getUserMedia({ video: { ...base, facingMode: { ideal: this.facing } }, audio: false });
        } catch (e) {
            if (e?.name === 'NotAllowedError' || e?.name === 'SecurityError') throw e;
            return await navigator.mediaDevices.getUserMedia({ video: true, audio: false });   // repli : n'importe quelle caméra
        }
    }

    async start() {
        this._stopped = false;
        this.stream = await this.openStream();
        await this.attach();
        this.loop();
        return this;
    }

    /** Branche le flux caméra courant sur la vidéo cachée et détecte le zoom matériel. */
    async attach() {
        this.video.srcObject = this.stream;
        await this.video.play().catch(() => {});
        this.detectHardwareZoom();
        this.setZoom(this.wantedZoom);
        this.draw();
    }

    detectHardwareZoom() {
        this.hwZoom = null;
        const t = this.stream?.getVideoTracks?.()[0];
        try {
            const cap = t?.getCapabilities?.();
            if (cap && cap.zoom && cap.zoom.max > cap.zoom.min) this.hwZoom = { min: cap.zoom.min, max: cap.zoom.max, step: cap.zoom.step || 0.1 };
        } catch { /* certains navigateurs lèvent une exception : on retombe sur le zoom numérique */ }
    }

    /** Facteur de zoom 1…ZOOM_MAX. Zoom matériel si possible (image plus nette), sinon recadrage numérique. */
    setZoom(z) {
        z = Math.min(ZOOM_MAX, Math.max(1, Number(z) || 1));
        this.zoom = z; this.wantedZoom = z;
        const t = this.stream?.getVideoTracks?.()[0];
        if (this.hwZoom && t?.applyConstraints) {
            const v = Math.min(this.hwZoom.max, Math.max(this.hwZoom.min, this.hwZoom.min + (z - 1) * (this.hwZoom.max - this.hwZoom.min) / (ZOOM_MAX - 1)));
            t.applyConstraints({ advanced: [{ zoom: v }] }).catch(() => { this.hwZoom = null; });
        }
        return z;
    }

    setFilter(key) { this.filter = FILTERS[key] ? key : 'none'; }
    setMirror(on) { this.mirror = !!on; }

    // ── dessin ──────────────────────────────────────────────────────
    loop() {
        if (this._stopped) return;
        const v = this.video;
        if (typeof v.requestVideoFrameCallback === 'function') {
            const tick = () => { if (this._stopped) return; this.draw(); this._vfc = v.requestVideoFrameCallback(tick); };
            this._vfc = v.requestVideoFrameCallback(tick);
        }
        // Veille : si le navigateur ne signale pas les images de la caméra (ou pas en arrière-plan), on dessine à intervalle régulier
        this._watch = setInterval(() => { if (performance.now() - this._lastDraw > 150) this.draw(); }, 100);
    }

    draw() {
        const v = this.video;
        if (!v.videoWidth) return;
        const now = performance.now();
        if (now - this._lastDraw < 1000 / (this.fps + 4)) return;   // pas plus d'images que nécessaire
        this._lastDraw = now;
        const { ctx, w, h } = this;
        // recadrage « cover » vers le portrait ; zoom numérique = fenêtre source plus petite (si le matériel ne zoome pas)
        const digital = this.hwZoom ? 1 : this.zoom;
        const scale = Math.max(w / v.videoWidth, h / v.videoHeight) * digital;
        const dw = v.videoWidth * scale, dh = v.videoHeight * scale;
        const css = FILTERS[this.filter]?.css || '';
        ctx.filter = css || 'none';
        if (this.mirror) { ctx.save(); ctx.translate(w, 0); ctx.scale(-1, 1); }
        ctx.drawImage(v, (w - dw) / 2, (h - dh) / 2, dw, dh);
        if (this.mirror) ctx.restore();
        if (css) ctx.filter = 'none';
    }

    /** Piste vidéo à publier (flux du canvas). */
    get track() {
        if (!this.out) this.out = this.canvas.captureStream(this.fps);
        const t = this.out.getVideoTracks()[0];
        try { t.contentHint = 'motion'; } catch { /* facultatif */ }
        return t;
    }

    /** Avant ⇄ arrière sans toucher à la piste publiée : seul le flux dessiné change. */
    async flip() {
        if (this.source) return this.facing;
        const next = this.facing === 'user' ? 'environment' : 'user';
        const old = this.stream;
        const wanted = this.facing;
        this.facing = next;
        try {
            const s = await this.openStream();
            old?.getTracks().forEach(t => t.stop());
            this.stream = s;
            this.mirror = next === 'user';     // l'arrière n'est jamais en miroir par défaut (le texte reste lisible)
            this.wantedZoom = 1;
            await this.attach();
        } catch (e) {
            this.facing = wanted;              // échec (un seul objectif, refus…) : on garde la caméra actuelle
            throw e;
        }
        return this.facing;
    }

    snapshot(w = 360, h = 640, quality = 0.8) {
        const c = document.createElement('canvas'); c.width = w; c.height = h;
        c.getContext('2d').drawImage(this.canvas, 0, 0, w, h);
        return new Promise(res => c.toBlob(res, 'image/jpeg', quality));
    }

    stop() {
        this._stopped = true;
        clearInterval(this._watch);
        if (this._vfc && this.video.cancelVideoFrameCallback) this.video.cancelVideoFrameCallback(this._vfc);
        if (!this.source) this.stream?.getTracks().forEach(t => t.stop());
        this.out?.getTracks().forEach(t => t.stop());
        this.video.srcObject = null;
        this.out = null; this.stream = null;
    }
}

/** Capture d'une vignette portrait depuis un élément <video> (recadrage « cover »). */
export function videoSnapshot(video, w = 360, h = 640, quality = 0.8) {
    if (!video || !video.videoWidth) return Promise.resolve(null);
    const c = document.createElement('canvas'); c.width = w; c.height = h;
    const scale = Math.max(w / video.videoWidth, h / video.videoHeight);
    const dw = video.videoWidth * scale, dh = video.videoHeight * scale;
    c.getContext('2d').drawImage(video, (w - dw) / 2, (h - dh) / 2, dw, dh);
    return new Promise(res => c.toBlob(res, 'image/jpeg', quality));
}
