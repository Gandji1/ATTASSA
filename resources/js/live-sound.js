/**
 * Son des lives : réglages du micro, volume du micro et niveaux du mixeur.
 *
 * Deux façons de capter le micro :
 *  - « tout » (musique et ambiance) : on entend aussi le son joué par un autre appareil à côté, qu'un filtre anti-bruit
 *    prendrait pour du bruit. L'anti-écho ne sert que lorsque ce téléphone joue lui-même quelque chose (un invité, le
 *    studio) ; le reste du temps il abîmerait la musique ;
 *  - « voix » : la voix seule, les bruits autour sont réduits.
 */
export function micCapture(mode, hearsOthers) {
    const voix = mode === 'voix';
    return { echoCancellation: voix || !!hearsOthers, noiseSuppression: voix, voiceIsolation: voix, autoGainControl: true };
}

/** Contexte audio commun au volume du micro et aux vumètres. */
export class SoundDesk {
    constructor() { this.ac = null; this.meters = new Map(); this.onResume = null; }

    /** À appeler pendant un appui : les navigateurs n'autorisent le son qu'après un geste. */
    unlock() {
        if (!this.ac) {
            const AC = window.AudioContext || window.webkitAudioContext;
            if (!AC) return false;
            this.ac = new AC();
            // Appel téléphonique, écran verrouillé… : le système suspend le son, on le relance dès que possible
            this.onResume = () => { if (this.ac && this.ac.state !== 'running' && this.ac.state !== 'closed') this.ac.resume().catch(() => {}); };
            this.ac.onstatechange = this.onResume;
            ['pointerup', 'touchend', 'visibilitychange'].forEach((ev) => document.addEventListener(ev, this.onResume, { passive: true }));
        }
        if (this.ac.state !== 'running') this.ac.resume().catch(() => {});
        return true;
    }

    get running() { return !!this.ac && this.ac.state === 'running'; }

    /** Niveau (0 à 1) d'une piste, pour le vumètre. */
    meter(key, track) {
        let m = this.meters.get(key);
        if (m && m.track !== track) { m.source.disconnect(); this.meters.delete(key); m = null; }
        if (!track || !this.ac) return 0;
        if (!m) {
            const source = this.ac.createMediaStreamSource(new MediaStream([track]));
            const analyser = this.ac.createAnalyser();
            analyser.fftSize = 512;
            source.connect(analyser);
            m = { track, source, analyser };
            this.meters.set(key, m);
        }
        return level(m.analyser);
    }

    close() {
        if (this.onResume) ['pointerup', 'touchend', 'visibilitychange'].forEach((ev) => document.removeEventListener(ev, this.onResume));
        this.meters.clear();
        try { this.ac?.close(); } catch {}
        this.ac = null;
    }
}

export function level(analyser) {
    const data = new Uint8Array(analyser.fftSize);
    analyser.getByteTimeDomainData(data);
    let sum = 0;
    for (const v of data) sum += ((v - 128) / 128) ** 2;
    return Math.min(1, Math.sqrt(sum / data.length) * 4);
}

/** Volume du micro (LiveKit « processor ») : gain puis limiteur, pour monter le son sans le faire saturer. */
export class MicVolume {
    constructor(volume) { this.name = 'attasa-volume'; this.volume = volume; this.processedTrack = undefined; }

    async init({ track, audioContext }) {
        this.source = audioContext.createMediaStreamSource(new MediaStream([track]));
        this.gain = audioContext.createGain();
        this.gain.gain.value = this.volume;
        this.limit = audioContext.createDynamicsCompressor();
        this.limit.threshold.value = -3; this.limit.knee.value = 0; this.limit.ratio.value = 20;
        this.limit.attack.value = 0.003; this.limit.release.value = 0.1;
        this.dest = audioContext.createMediaStreamDestination();
        this.source.connect(this.gain); this.gain.connect(this.limit); this.limit.connect(this.dest);
        this.processedTrack = this.dest.stream.getAudioTracks()[0];
    }

    set(volume) { this.volume = volume; if (this.gain) this.gain.gain.value = volume; }
    async restart(options) { await this.destroy(); await this.init(options); }

    async destroy() {
        this.source?.disconnect(); this.gain?.disconnect(); this.limit?.disconnect();
        this.processedTrack?.stop();
        this.source = this.gain = this.limit = this.dest = this.processedTrack = undefined;
    }
}
