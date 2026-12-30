/**
 * Studio de l'hôte : photo ou vidéo en arrière-plan (image seule, jamais de son), son ou vidéo diffusés dans le live
 * (image et son). Les fichiers restent sur le téléphone. Le son passe par un graphe Web Audio : il est publié vers les
 * spectateurs (piste « studio »), mêlé à la rediffusion, et rejoué à l'hôte par un lecteur audio ordinaire — le même chemin
 * que les voix des invités, car sur téléphone la sortie directe Web Audio reste souvent muette (mode silencieux de l'iPhone,
 * Android en « communication » pendant que le micro est ouvert).
 */
import { level } from './live-sound';
const EXT = { image: /\.(jpe?g|png|webp|gif|avif|bmp|heic|heif)$/i, video: /\.(mp4|m4v|mov|webm|mkv|3gp)$/i, audio: /\.(mp3|m4a|aac|wav|ogg|oga|opus|flac|amr|weba)$/i };

export function mediaKind(file) {
    const t = String(file?.type || '');
    for (const k of ['image', 'video', 'audio']) if (t.startsWith(k + '/')) return k;
    return ['image', 'video', 'audio'].find((k) => EXT[k].test(file?.name || '')) || null;
}

/** Photo redressée et ramenée à 1920 points : une photo de 50 millions de pixels ne tient pas en mémoire. */
async function loadPhoto(file) {
    const bitmap = await createImageBitmap(file);
    const scale = Math.min(1, 1920 / Math.max(bitmap.width, bitmap.height));
    const c = document.createElement('canvas');
    c.width = Math.max(1, Math.round(bitmap.width * scale)); c.height = Math.max(1, Math.round(bitmap.height * scale));
    c.getContext('2d').drawImage(bitmap, 0, 0, c.width, c.height);
    bitmap.close?.();
    return c;
}

function loadElement(tag, file) {
    const el = document.createElement(tag);
    el.preload = 'auto'; el.playsInline = true;
    const url = URL.createObjectURL(file);
    return new Promise((ok, ko) => {
        const fail = () => { URL.revokeObjectURL(url); ko(new Error('media')); };
        const t = setTimeout(fail, 20000);
        el.onloadedmetadata = () => { clearTimeout(t); ok({ el, url }); };
        el.onerror = () => { clearTimeout(t); fail(); };
        el.src = url;
    });
}

export class LiveMedia {
    constructor(onChange) { this.onChange = onChange; this.ac = null; this.dest = null; this.bus = null; this.speaker = null; this.analyser = null; this.player = null; this.monitorOn = true; this.visual = null; this.audio = null; }

    /** À appeler pendant un appui : les navigateurs n'autorisent le son qu'après un geste. */
    unlock() {
        if (!this.ac) {
            const AC = window.AudioContext || window.webkitAudioContext;
            if (!AC) return false;
            this.ac = new AC(); this.dest = this.ac.createMediaStreamDestination();
            // Tout le studio passe par un même bus : vers les spectateurs, vers le vumètre et (au choix) le haut-parleur de l'hôte
            this.bus = this.ac.createGain(); this.analyser = this.ac.createAnalyser(); this.analyser.fftSize = 512;
            this.speaker = this.ac.createGain(); this.speaker.gain.value = this.monitorOn ? 1 : 0;
            this.bus.connect(this.dest); this.bus.connect(this.analyser);
            this.bus.connect(this.speaker);
            const retour = this.ac.createMediaStreamDestination();
            this.speaker.connect(retour);
            this.player = document.createElement('audio');
            this.player.srcObject = retour.stream;
        }
        if (this.ac.state !== 'running') this.ac.resume().catch(() => {});
        this.hear();
        return true;
    }

    /** (Re)lance le retour son de l'hôte ; si le lecteur est refusé, sortie directe Web Audio. */
    hear() {
        const player = this.player;
        if (!player || !player.paused) return;
        player.play().catch((e) => {
            if (this.player !== player || e?.name !== 'NotAllowedError' || !this.speaker) return;
            console.warn('Retour son', e);
            try { this.speaker.disconnect(); this.speaker.connect(this.ac.destination); this.player = null; } catch {}
        });
    }

    get track() { return this.dest?.stream.getAudioTracks()[0] || null; }

    /** `from` : 'fond' (arrière-plan : en boucle, toujours muet) ou 'studio' (vidéo diffusée : image et son). */
    async openVisual(file, from) {
        const kind = mediaKind(file);
        if (kind === 'image') {
            const el = await loadPhoto(file);
            this.remove('visual', true);
            this.visual = { kind: 'photo', el, name: file.name, from, mode: 'derriere' };
            this.onChange();
            return this.visual;
        }
        const { el, url } = await loadElement('video', file);
        if (!el.videoWidth) { URL.revokeObjectURL(url); throw new Error('media'); }
        this.remove('visual', true);
        el.loop = from === 'fond';
        // Posée dans la page (invisible) : certains téléphones ne décodent pas l'image d'une vidéo restée hors de la page
        el.setAttribute('aria-hidden', 'true'); el.setAttribute('data-studio-video', '');
        el.style.cssText = 'position:fixed;left:0;bottom:0;width:2px;height:2px;opacity:0.01;pointer-events:none';
        document.documentElement.appendChild(el);
        this.visual = { kind: 'video', el, url, name: file.name, from, mode: from === 'fond' ? 'derriere' : 'plein', sound: from !== 'fond', volume: 1 };
        await this.start(this.visual);
        return this.visual;
    }

    async openAudio(file) {
        const { el, url } = await loadElement('audio', file);
        this.remove('audio', true);
        this.audio = { kind: 'audio', el, url, name: file.name, from: 'studio', sound: true, volume: 1 };
        await this.start(this.audio);
        return this.audio;
    }

    async start(item) {
        // Une vidéo d'arrière-plan n'a jamais de son : muette, elle démarre sans condition sur tous les téléphones
        if (item.from === 'fond') item.el.muted = true;
        else if (this.unlock()) {
            item.source = this.ac.createMediaElementSource(item.el);
            item.gain = this.ac.createGain();
            item.source.connect(item.gain);
            item.gain.connect(this.bus);
            this.apply(item);
        } else item.el.muted = true;
        ['play', 'pause', 'ended'].forEach((ev) => item.el.addEventListener(ev, () => this.onChange()));
        await item.el.play().catch(() => {});        // refusé : le bouton « Lecture » le relancera
        this.onChange();
    }

    /** L'hôte veut-il entendre lui-même le son diffusé ? (Les spectateurs l'entendent dans les deux cas.) */
    setMonitor(on) { this.monitorOn = !!on; if (this.speaker) this.speaker.gain.value = this.monitorOn ? 1 : 0; }
    level() { return this.analyser ? level(this.analyser) : 0; }

    apply(item) { if (item?.gain) item.gain.gain.value = item.sound ? item.volume : 0; }
    playing(item) { return !!item && item.kind !== 'photo' && !item.el.paused && !item.el.ended; }
    emits(item) { return this.playing(item) && !!item.gain && item.sound && item.volume > 0; }

    /** Un son sort-il vers les spectateurs ? */
    get audible() { return this.emits(this.visual) || this.emits(this.audio); }
    toggle(slot) {
        const item = this[slot]; if (!item || item.kind === 'photo') return;
        if (this.playing(item)) item.el.pause();
        else { this.unlock(); item.el.play().catch(() => {}); }
    }

    restart(slot) { const item = this[slot]; if (!item || item.kind === 'photo') return; item.el.currentTime = 0; this.unlock(); item.el.play().catch(() => {}); }

    set(slot, key, value) {
        const item = this[slot]; if (!item || (key === 'sound' && item.from === 'fond')) return;
        if (key === 'loop') item.el.loop = !!value;
        else item[key] = key === 'volume' ? Math.min(1, Math.max(0, Number(value) || 0)) : value;
        if (key === 'sound' && value) this.unlock();
        this.apply(item);
        this.onChange();
    }

    /** Reprise du micro : plus aucun son du studio ne sort (la vidéo continue en silence, la musique est mise en pause). */
    silence() {
        if (this.visual?.kind === 'video') { this.visual.sound = false; this.apply(this.visual); }
        this.audio?.el.pause();
        this.onChange();
    }

    remove(slot, quiet = false) {
        const item = this[slot]; if (!item) return;
        this[slot] = null;
        if (item.kind !== 'photo') { item.el.pause(); item.source?.disconnect(); item.gain?.disconnect(); item.el.removeAttribute('src'); item.el.load(); item.el.remove(); }
        if (item.url) URL.revokeObjectURL(item.url);
        if (!quiet) this.onChange();
    }

    /** Ce que l'écran affiche (les éléments eux-mêmes ne passent pas par la réactivité d'Alpine). */
    snapshot() {
        const view = (i) => i && { kind: i.kind, name: i.name, from: i.from, mode: i.mode, sound: !!i.sound, volume: i.volume ?? 1, loop: !!i.el.loop, playing: this.playing(i) };
        return { visual: view(this.visual), audio: view(this.audio) };
    }

    close() {
        this.remove('visual', true); this.remove('audio', true);
        if (this.player) { this.player.pause(); this.player.srcObject = null; this.player = null; }
        try { this.ac?.close(); } catch {}
        this.ac = null; this.dest = null; this.bus = null; this.speaker = null; this.analyser = null;
    }
}
