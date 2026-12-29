/**
 * Enregistrement du live pour la rediffusion.
 *
 * Le navigateur de l'hôte enregistre exactement ce qu'il diffuse (image de la caméra avec filtres, zoom, miroir + son du micro)
 * et envoie le résultat au serveur par petits morceaux de ~5 s ; le serveur les assemble en MP4 à la fin du live.
 * Si l'onglet se ferme, ce qui est déjà parti est conservé. Un « segment » est une session d'enregistrement
 * (un nouveau segment démarre si l'hôte doit se reconnecter).
 */
export const recorderSupported = () => typeof window.MediaRecorder === 'function';

// H.264 d'abord (encodé par la puce du téléphone), puis VP8. Le VP9, très lourd à calculer pendant un direct, en dernier.
// Le serveur refait de toute façon un MP4 à la fin du live.
const MIMES = ['video/mp4;codecs=avc1.42E01F,mp4a.40.2', 'video/mp4;codecs=avc1.42E01F,opus', 'video/webm;codecs=h264,opus', 'video/webm;codecs=vp8,opus', 'video/webm', 'video/mp4', 'video/webm;codecs=vp9,opus'];
const supportedMimes = () => MIMES.filter(m => { try { return MediaRecorder.isTypeSupported(m); } catch { return false; } });

export class LiveRecorder {
    /** @param hold () => true quand le réseau faiblit : le direct passe alors avant l'envoi de la rediffusion */
    constructor({ url, csrf, onState, hold }) {
        this.url = url; this.csrf = csrf; this.onState = onState || (() => {}); this.hold = hold || (() => false);
        this.seg = -1; this.seq = 0; this.queue = []; this.sending = false; this.closing = false;
        this.rec = null; this.mimes = [...supportedMimes(), '']; this.mime = this.mimes[0]; this.lost = 0; this.sent = 0; this.dead = false;
    }

    get active() { return !!this.rec && this.rec.state !== 'inactive'; }

    /** Démarre un nouveau segment avec les pistes données (vidéo + audio). */
    start(videoTrack, audioTrack) {
        if (this.dead) return false;
        const tracks = [videoTrack, audioTrack].filter(t => t && t.readyState === 'live');
        if (!tracks.length || !videoTrack) { this.onState('error'); return false; }
        this.seg++; this.seq = 0;
        const seg = this.seg;
        // Un format annoncé comme géré peut échouer sur certains appareils : on essaie alors le suivant
        while (this.mimes.length) {
            this.mime = this.mimes[0];
            try {
                const opts = { videoBitsPerSecond: 450000, audioBitsPerSecond: 48000 };
                if (this.mime) opts.mimeType = this.mime;
                const rec = new MediaRecorder(new MediaStream(tracks), opts);
                rec.ondataavailable = (e) => { if (e.data && e.data.size) this.enqueue(seg, this.seq++, e.data); };
                rec.onerror = () => {
                    if (this.rec !== rec || this.mimes.length < 2) { this.onState('error'); return; }
                    this.mimes.shift(); this.start(videoTrack, audioTrack);
                };
                rec.start(5000);
                this.rec = rec;
                this.onState('rec');
                return true;
            } catch (e) {
                if (this.mimes.length < 2) break;
                this.mimes.shift();
            }
        }
        this.onState('error');
        return false;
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
                // Réseau faible : on laisse la place au direct, sans dépasser deux minutes de retard
                if (this.hold() && !this.closing && this.queue.length < 24) { await new Promise(r => setTimeout(r, 3000)); continue; }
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
        this.closing = true;
        await this.stopSegment();
        const until = Date.now() + 45000;
        while ((this.queue.length || this.sending) && Date.now() < until && !this.dead) {
            this.pump(); await new Promise(res => setTimeout(res, 300));
        }
        this.onState('off');
        return { sent: this.sent, lost: this.lost + this.queue.length };
    }
}
