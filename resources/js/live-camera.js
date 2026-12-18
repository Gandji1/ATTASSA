/**
 * Caméra de l'hôte avec filtres : la vidéo est dessinée dans un canvas portrait (9:16) avec `ctx.filter`,
 * puis le flux du canvas est publié dans LiveKit à la place de la caméra brute.
 * Les navigateurs sans `ctx.filter` (Safari) n'ont que le filtre « Normal » : on publie alors la caméra brute.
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

export function filtersSupported() {
    return typeof document !== 'undefined'
        && 'filter' in CanvasRenderingContext2D.prototype
        && typeof HTMLCanvasElement.prototype.captureStream === 'function';
}

export class FilteredCamera {
    constructor({ facing = 'user', filter = 'none', width = 720, height = 1280, fps = 30, source = null } = {}) {
        this.facing = facing; this.filter = filter; this.w = width; this.h = height; this.fps = fps;
        this.source = source;          // flux déjà ouvert (tests : canvas.captureStream())
        this.stream = null; this.timer = null;
        this.canvas = document.createElement('canvas');
        this.canvas.width = width; this.canvas.height = height;
        this.ctx = this.canvas.getContext('2d');
        this.video = document.createElement('video');
        this.video.muted = true; this.video.playsInline = true; this.video.autoplay = true;
        this.out = null;
    }

    async start() {
        this.stream = this.source || await navigator.mediaDevices.getUserMedia({
            video: { facingMode: this.facing, width: { ideal: 1280 }, height: { ideal: 720 }, frameRate: { ideal: 30 } }, audio: false,
        });
        this.video.srcObject = this.stream;
        await this.video.play().catch(() => {});
        this.timer = setInterval(() => this.draw(), 1000 / this.fps);
        this.draw();
        return this;
    }

    setFilter(key) { this.filter = FILTERS[key] ? key : 'none'; }

    draw() {
        const v = this.video;
        if (!v.videoWidth) return;
        const { ctx, w, h } = this;
        // recadrage « cover » vers le portrait
        const scale = Math.max(w / v.videoWidth, h / v.videoHeight);
        const dw = v.videoWidth * scale, dh = v.videoHeight * scale;
        ctx.filter = FILTERS[this.filter]?.css || 'none';
        ctx.drawImage(v, (w - dw) / 2, (h - dh) / 2, dw, dh);
        ctx.filter = 'none';
    }

    /** Piste vidéo à publier (flux du canvas). */
    get track() {
        if (!this.out) this.out = this.canvas.captureStream(this.fps);
        return this.out.getVideoTracks()[0];
    }

    async flip() {
        if (this.source) return;
        this.facing = this.facing === 'user' ? 'environment' : 'user';
        this.stream?.getTracks().forEach(t => t.stop());
        this.stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: this.facing, width: { ideal: 1280 }, height: { ideal: 720 } }, audio: false });
        this.video.srcObject = this.stream;
        await this.video.play().catch(() => {});
    }

    snapshot(w = 360, h = 640, quality = 0.8) {
        const c = document.createElement('canvas'); c.width = w; c.height = h;
        c.getContext('2d').drawImage(this.canvas, 0, 0, w, h);
        return new Promise(res => c.toBlob(res, 'image/jpeg', quality));
    }

    stop() {
        clearInterval(this.timer); this.timer = null;
        if (!this.source) this.stream?.getTracks().forEach(t => t.stop());
        this.out?.getTracks().forEach(t => t.stop());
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
