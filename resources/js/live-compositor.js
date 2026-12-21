/**
 * Composition de la rediffusion quand des invités sont sur scène : image (grille comme celle des spectateurs)
 * et son (micro de l'hôte + voix des invités) assemblés dans le navigateur de l'hôte, puis enregistrés par LiveRecorder.
 */

/** Cases de la grille pour n participants (même logique que l'écran des spectateurs : 1 plein écran, 2 haut/bas, 3-4 en 2×2). */
export function gridCells(n, W, H) {
    if (n <= 1) return [[0, 0, W, H]];
    if (n === 2) return [[0, 0, W, H / 2], [0, H / 2, W, H / 2]];
    const w = W / 2, h = H / 2;
    return [[0, 0, w, h], [w, 0, w, h], [0, h, w, h], [w, h, w, h]].slice(0, Math.min(n, 4));
}

/** Dessine `src` (canvas ou vidéo) dans la case, recadré comme « object-fit: cover ». */
function drawCover(ctx, src, [x, y, w, h]) {
    const sw = src.videoWidth || src.width, sh = src.videoHeight || src.height;
    if (!sw || !sh) return;
    const k = Math.max(w / sw, h / sh);
    const cw = w / k, ch = h / k;
    ctx.drawImage(src, (sw - cw) / 2, (sh - ch) / 2, cw, ch, x, y, w, h);
}

export class LiveCompositor {
    /** @param getHost () => canvas|video de l'hôte ; @param getGuests () => vidéos prêtes des invités */
    constructor({ getHost, getGuests, width = 540, height = 960, fps = 24 }) {
        this.getHost = getHost; this.getGuests = getGuests; this.W = width; this.H = height; this.fps = fps;
        this.canvas = document.createElement('canvas'); this.canvas.width = width; this.canvas.height = height;
        this.ctx = this.canvas.getContext('2d', { alpha: false });
        this.timer = null; this.track = null;
    }

    start() {
        this.stop();
        this.draw();
        this.timer = setInterval(() => this.draw(), 1000 / this.fps);
        this.track = this.canvas.captureStream(this.fps).getVideoTracks()[0];
        return this.track;
    }

    draw() {
        const { ctx, W, H } = this;
        ctx.fillStyle = '#000'; ctx.fillRect(0, 0, W, H);
        const sources = [this.getHost(), ...this.getGuests()].filter(Boolean);
        const cells = gridCells(sources.length, W, H);
        sources.slice(0, cells.length).forEach((s, i) => {
            ctx.save(); ctx.beginPath(); ctx.rect(...cells[i]); ctx.clip();
            try { drawCover(ctx, s, cells[i]); } catch { /* image pas encore prête */ }
            ctx.restore();
        });
        // Fines séparations entre les cases
        if (sources.length > 1) {
            ctx.fillStyle = 'rgba(0,0,0,.85)';
            if (sources.length === 2) ctx.fillRect(0, H / 2 - 1, W, 2);
            else { ctx.fillRect(W / 2 - 1, 0, 2, H); ctx.fillRect(0, H / 2 - 1, W, 2); }
        }
    }

    stop() {
        clearInterval(this.timer); this.timer = null;
        this.track?.stop(); this.track = null;
    }
}

/** Mélangeur audio : micro de l'hôte + voix des invités → une seule piste. Rien n'est renvoyé vers les haut-parleurs. */
export class LiveMixer {
    constructor() { this.ctx = null; this.dest = null; this.mic = null; this.remote = new Map(); }

    /** Prépare le contexte audio ; renvoie true s'il tourne (un navigateur peut l'exiger après un geste de l'utilisateur). */
    async ensure() {
        if (!this.ctx) {
            const AC = window.AudioContext || window.webkitAudioContext;
            if (!AC) return false;
            this.ctx = new AC(); this.dest = this.ctx.createMediaStreamDestination();
        }
        if (this.ctx.state !== 'running') await Promise.race([this.ctx.resume().catch(() => {}), new Promise(r => setTimeout(r, 600))]);
        return this.running;
    }

    get running() { return !!this.ctx && this.ctx.state === 'running'; }
    get track() { return this.dest?.stream.getAudioTracks()[0] || null; }

    setMic(track) {
        this.mic?.source.disconnect(); this.mic = null;
        if (track && this.ctx) { const source = this.ctx.createMediaStreamSource(new MediaStream([track])); source.connect(this.dest); this.mic = { track, source }; }
    }

    setRemote(id, track) {
        this.remote.get(id)?.source.disconnect(); this.remote.delete(id);
        if (track && this.ctx) { const source = this.ctx.createMediaStreamSource(new MediaStream([track])); source.connect(this.dest); this.remote.set(id, { track, source }); }
    }

    close() { try { this.ctx?.close(); } catch {} this.ctx = null; this.dest = null; this.mic = null; this.remote.clear(); }
}
