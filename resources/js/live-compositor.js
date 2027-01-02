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
    /**
     * @param getHost () => canvas|video de l'hôte ; @param getGuests () => vidéos prêtes des invités
     * @param getBattle () => null | { hostName, oppName, clock, pct, hostScore, oppScore, result } : duel affiché comme chez les spectateurs
     */
    constructor({ getHost, getGuests, getBattle, getScreen, width = 540, height = 960, fps = 20 }) {
        this.getScreen = getScreen || (() => null);
        this.getHost = getHost; this.getGuests = getGuests; this.getBattle = getBattle || (() => null); this.W = width; this.H = height; this.fps = fps;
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
        const ecran = this.getScreen();
        if (ecran?.videoWidth) { this.drawScreen(ecran, sources.slice(0, 4)); return; }
        const battle = sources.length === 2 ? this.getBattle() : null;
        if (battle) { this.drawBattle(sources, battle); return; }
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

    /** Écran partagé : entier en haut (sans rien rogner), les caméras côte à côte dessous. */
    drawScreen(ecran, sources) {
        const { ctx, W, H } = this;
        const haut = sources.length ? Math.round(H * 0.62) : H;
        const k = Math.min(W / ecran.videoWidth, haut / ecran.videoHeight);
        const w = ecran.videoWidth * k, h = ecran.videoHeight * k;
        try { ctx.drawImage(ecran, (W - w) / 2, (haut - h) / 2, w, h); } catch { /* pas encore prête */ }
        sources.forEach((s, i) => {
            const cellule = [i * W / sources.length, haut, W / sources.length, H - haut];
            ctx.save(); ctx.beginPath(); ctx.rect(...cellule); ctx.clip();
            try { drawCover(ctx, s, cellule); } catch { /* pas encore prête */ }
            ctx.restore();
        });
    }

    /** Duel : les deux caméras côte à côte dans une bande centrale, barre de score et chrono au-dessus (comme l'écran des spectateurs). */
    drawBattle([host, opp], b) {
        const { ctx, W, H } = this;
        const top = Math.round(H * 0.17), h = Math.round(H * 0.46), w = W / 2;
        [[host, 0], [opp, w]].forEach(([src, x]) => {
            ctx.save(); ctx.beginPath(); ctx.rect(x, top, w, h); ctx.clip();
            try { drawCover(ctx, src, [x, top, w, h]); } catch { /* pas encore prête */ }
            ctx.restore();
        });
        ctx.fillStyle = '#ef4444'; ctx.fillRect(w - 2, top, 2, h);
        ctx.fillStyle = '#3b82f6'; ctx.fillRect(w, top, 2, h);

        const shadow = (fn) => { ctx.save(); ctx.shadowColor = '#000'; ctx.shadowBlur = 4; fn(); ctx.restore(); };
        const clip = (t, n) => (t.length > n ? t.slice(0, n - 1) + '…' : t);
        ctx.fillStyle = '#fff'; ctx.font = '700 17px system-ui, sans-serif'; ctx.textBaseline = 'middle';
        const y = top - 78;
        shadow(() => { ctx.textAlign = 'left'; ctx.fillText(clip(b.hostName, 14), 14, y); ctx.textAlign = 'right'; ctx.fillText(clip(b.oppName, 14), W - 14, y); });
        // Chrono (pastille centrale)
        ctx.font = '700 20px system-ui, sans-serif'; ctx.textAlign = 'center';
        const tw = ctx.measureText(b.clock).width + 26;
        ctx.fillStyle = 'rgba(0,0,0,.65)'; ctx.beginPath(); ctx.roundRect(W / 2 - tw / 2, y - 16, tw, 32, 16); ctx.fill();
        ctx.fillStyle = '#fff'; ctx.fillText(b.clock, W / 2, y + 1);
        // Barre de score
        const bx = 14, bw = W - 28, by = y + 26, bh = 14, hw = Math.round(bw * b.pct / 100);
        ctx.save(); ctx.beginPath(); ctx.roundRect(bx, by, bw, bh, 7); ctx.clip();
        let g = ctx.createLinearGradient(bx, 0, bx + hw, 0); g.addColorStop(0, '#ef4444'); g.addColorStop(1, '#f97316'); ctx.fillStyle = g; ctx.fillRect(bx, by, hw, bh);
        g = ctx.createLinearGradient(bx + hw, 0, bx + bw, 0); g.addColorStop(0, '#38bdf8'); g.addColorStop(1, '#3b82f6'); ctx.fillStyle = g; ctx.fillRect(bx + hw, by, bw - hw, bh);
        ctx.restore();
        // Scores
        ctx.font = '800 20px system-ui, sans-serif'; ctx.fillStyle = '#fff';
        shadow(() => { ctx.textAlign = 'left'; ctx.fillText(String(b.hostScore), 14, by + bh + 22); ctx.textAlign = 'right'; ctx.fillText(String(b.oppScore), W - 14, by + bh + 22); });
        if (b.result) {
            ctx.font = '800 26px system-ui, sans-serif'; ctx.textAlign = 'center'; ctx.fillStyle = '#fde047';
            shadow(() => ctx.fillText(b.result, W / 2, top + h + 46));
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
