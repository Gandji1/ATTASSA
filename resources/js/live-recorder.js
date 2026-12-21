/**
 * Enregistrement du live pour la rediffusion.
 *
 * Le navigateur de l'hôte enregistre exactement ce qu'il diffuse (image de la caméra avec filtres, zoom, miroir + son du micro)
 * et envoie le résultat au serveur par petits morceaux de ~5 s ; le serveur les assemble en MP4 à la fin du live.
 * Si l'onglet se ferme, ce qui est déjà parti est conservé. Un « segment » est une session d'enregistrement
 * (un nouveau segment démarre si l'hôte doit se reconnecter).
 */
export const recorderSupported = () => typeof window.MediaRecorder === 'function';

const MIMES = ['video/webm;codecs=vp9,opus', 'video/webm;codecs=vp8,opus', 'video/webm', 'video/mp4'];
const pickMime = () => MIMES.find(m => { try { return MediaRecorder.isTypeSupported(m); } catch { return false; } }) || '';

export class LiveRecorder {
    constructor({ url, csrf, onState }) {
        this.url = url; this.csrf = csrf; this.onState = onState || (() => {});
        this.seg = -1; this.seq = 0; this.queue = []; this.sending = false;
        this.rec = null; this.mime = pickMime(); this.lost = 0; this.sent = 0; this.dead = false;
    }

    get active() { return !!this.rec && this.rec.state !== 'inactive'; }

    /** Démarre un nouveau segment avec les pistes données (vidéo + audio). */
    start(videoTrack, audioTrack) {
        if (this.dead) return false;
        const tracks = [videoTrack, audioTrack].filter(t => t && t.readyState === 'live');
        if (!tracks.length || !videoTrack) { this.onState('error'); return false; }
        this.seg++; this.seq = 0;
        try {
            const opts = { videoBitsPerSecond: 900000, audioBitsPerSecond: 64000 };
            if (this.mime) opts.mimeType = this.mime;
            this.rec = new MediaRecorder(new MediaStream(tracks), opts);
        } catch (e) { this.onState('error'); return false; }
        const seg = this.seg;
        this.rec.ondataavailable = (e) => { if (e.data && e.data.size) this.enqueue(seg, this.seq++, e.data); };
        this.rec.onerror = () => this.onState('error');
        this.rec.start(5000);
        this.onState('rec');
        return true;
    }

    enqueue(seg, seq, blob) {
        this.queue.push({ seg, seq, blob, tries: 0 });
        // Réseau coupé longtemps : on borne la mémoire (10 min de retard), les plus anciens morceaux sont abandonnés
        while (this.queue.length > 120) { this.queue.shift(); this.lost++; }
        this.pump();
    }

    async pump() {
        if (this.sending) return;
        this.sending = true;
        try {
            while (this.queue.length && !this.dead) {
                const it = this.queue[0];
                if (await this.upload(it)) { this.queue.shift(); this.sent++; this.onState(this.queue.length > 6 ? 'warn' : 'rec'); continue; }
                this.onState('warn');
                if (++it.tries >= 5) { this.queue.shift(); this.lost++; continue; }
                await new Promise(r => setTimeout(r, 2000 * it.tries));
            }
        } finally { this.sending = false; }
    }

    async upload(it) {
        const fd = new FormData();
        fd.append('chunk', it.blob, 'c.part'); fd.append('seg', it.seg); fd.append('seq', it.seq); fd.append('mime', this.mime || '');
        try {
            const r = await fetch(this.url, { method: 'POST', headers: { 'X-CSRF-TOKEN': this.csrf, Accept: 'application/json' }, body: fd, credentials: 'same-origin' });
            if (r.status === 409 || r.status === 403) { this.dead = true; return true; }   // enregistrement clos côté serveur : inutile d'insister
            return r.ok;
        } catch { return false; }
    }

    /** Arrête seulement l'enregistreur en cours (le dernier morceau part dans la file). */
    async stopSegment() {
        const r = this.rec;
        if (r && r.state !== 'inactive') {
            await new Promise(res => { r.addEventListener('stop', res, { once: true }); try { r.requestData(); r.stop(); } catch { res(); } });
        }
    }

    /** Nouvelles pistes (reconnexion de l'hôte) : on clôt le segment et on en ouvre un autre. */
    async restart(videoTrack, audioTrack) { await this.stopSegment(); return this.start(videoTrack, audioTrack); }

    /** Arrête et attend que tout soit parti (délai maximal : ~45 s). */
    async stop() {
        await this.stopSegment();
        const until = Date.now() + 45000;
        while ((this.queue.length || this.sending) && Date.now() < until && !this.dead) {
            this.pump(); await new Promise(res => setTimeout(res, 300));
        }
        this.onState('off');
        return { sent: this.sent, lost: this.lost + this.queue.length };
    }
}
