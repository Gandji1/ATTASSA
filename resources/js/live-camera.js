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
 *  - arrière-plan (studio) : une photo ou une vidéo derrière la personne, ou à la place de la caméra, sur la même piste.
 */
import { loadCutout } from './live-cutout';

export const FILTERS = {
    none:    { label: trad('Normal'),   emoji: '🙂', css: '' },
    glow:    { label: 'Éclat',    emoji: '✨', css: 'brightness(1.08) contrast(.94) saturate(1.12) blur(.5px)' },
    warm:    { label: 'Chaud',    emoji: '🌅', css: 'sepia(.25) saturate(1.3) hue-rotate(-8deg) brightness(1.05)' },
    cool:    { label: 'Froid',    emoji: '🧊', css: 'saturate(1.1) hue-rotate(14deg) brightness(1.03) contrast(1.05)' },
    pop:     { label: 'Pop',      emoji: '🎨', css: 'saturate(1.8) contrast(1.15)' },
    vintage: { label: 'Vintage',  emoji: '📼', css: 'sepia(.55) contrast(.95) brightness(1.05) saturate(1.2)' },
    dream:   { label: 'Rêve',     emoji: '🦄', css: 'brightness(1.1) saturate(1.3) hue-rotate(-20deg) blur(.7px)' },
    bw:      { label: 'Noir&blanc', emoji: '🎞️', css: 'grayscale(1) contrast(1.15)' },
};

/**
 * Réglages vidéo envoyés à LiveKit. 540×960 à 30 images/s : net sur un écran de téléphone, et tenable par un appareil modeste
 * sur un réseau mobile (le 720p saturait le processeur et l'envoi : image saccadée, puis floue).
 */
export const PUBLISH_VIDEO = { width: 540, height: 960, fps: 30, encoding: { maxBitrate: 900_000, maxFramerate: 30 } };

/** Le navigateur encode-t-il en H.264 ? Ce format est traité par la puce du téléphone : bien moins de calcul que le VP8. */
export function h264Supported() {
    try { return !!RTCRtpSender.getCapabilities?.('video')?.codecs.some(c => c.mimeType.toLowerCase() === 'video/h264'); } catch { return false; }
}

/** Options de publication de la caméra (hôte et invités). `VideoPreset` vient de livekit-client, chargé à la demande. */
export function publishOptions(VideoPreset) {
    const h264 = h264Supported();
    return {
        simulcast: true,
        // Copies réduites pour les spectateurs au réseau faible ; sans H.264, une seule (le VP8 coûte trop cher à calculer)
        videoSimulcastLayers: h264
            ? [new VideoPreset(180, 320, 120_000, 15), new VideoPreset(360, 640, 350_000, 24)]   // tailles habituelles : le serveur choisit d'après la hauteur
            : [new VideoPreset(270, 480, 250_000, 20)],
        // Sans H.264 le calcul est fait par le téléphone lui-même : moins d'images, sinon tout saccade
        videoEncoding: h264 ? PUBLISH_VIDEO.encoding : { maxBitrate: 700_000, maxFramerate: 24 },
        degradationPreference: 'maintain-framerate',     // réseau faible : on perd de la netteté, pas le mouvement
        ...(h264 ? { videoCodec: 'h264', backupCodec: false } : {}),
    };
}

/**
 * Sur téléphone, livekit éteint toute piste « caméra » restée 5 s en arrière-plan (le temps de choisir un fichier dans le
 * studio) et ne la rallume que s'il a ouvert la caméra lui-même. La nôtre vient d'un canvas : elle restait noire jusqu'à la
 * fin du live, chez l'animateur comme chez les spectateurs. On la laisse allumée, sauf si elle a été coupée exprès.
 */
export function keepAlight(track) {
    const base = track.handleAppVisibilityChanged?.bind(track);
    if (base) track.handleAppVisibilityChanged = async () => { await base(); track.mediaStreamTrack.enabled = !track.isMuted; };
    return track;
}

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
        this.dual = false; this.swapped = false;      // mode « deux caméras » : la seconde en incrustation, touche pour échanger
        this.stream2 = null; this.facing2 = null;
        this.video2 = document.createElement('video');
        this.video2.muted = true; this.video2.playsInline = true; this.video2.autoplay = true;
        this.stream = null; this.out = null; this._watch = null; this._vfc = null; this._stopped = false; this._lastDraw = 0;
        this.backdrop = null;          // { el, mode: 'derriere' | 'petit' | 'plein' } : image ou vidéo du studio
        this.noPerson = false;         // caméra « coupée » : la personne n'est plus dessinée, seul le fond du studio part
        this.cutout = null;
        this.canvas = document.createElement('canvas');
        this.canvas.width = width; this.canvas.height = height;
        this.ctx = this.canvas.getContext('2d', { alpha: false });
        this.video = document.createElement('video');
        this.video.muted = true; this.video.playsInline = true; this.video.autoplay = true;
    }

    /**
     * Ouvre la caméra demandée. `strict` (retournement, seconde caméra) : on ne retombe JAMAIS sur « n'importe quelle caméra »,
     * sinon le navigateur rouvre la caméra avant et le bouton « Retourner » semble ne rien faire.
     */
    async openStream(facing = this.facing, strict = false) {
        if (this.source) return this.source;
        // Téléphone : 720p suffit pour une sortie 540×960 (tourné en portrait, il donne 720×1280). Capturer en 1080p faisait
        // travailler l'appareil pour rien. Ordinateur (webcam horizontale) : plus large, pour garder la netteté au recadrage.
        const telephone = !!window.matchMedia?.('(pointer: coarse)').matches;
        const base = { width: { ideal: telephone ? 1280 : Math.round(this.h * 16 / 9) }, height: { ideal: telephone ? 720 : this.h * 9 / 16 }, frameRate: { ideal: this.fps, max: 30 } };
        const md = navigator.mediaDevices;
        const tries = [{ ...base, facingMode: { exact: facing } }];
        const id = await this.deviceFor(facing);
        if (id) tries.push({ ...base, deviceId: { exact: id } });
        tries.push({ ...base, facingMode: { ideal: facing } });
        let last = null;
        for (const video of tries) {
            try {
                const s = await md.getUserMedia({ video, audio: false });
                if (strict && !this.matchesFacing(s, facing)) { s.getTracks().forEach(t => t.stop()); last = Object.assign(new Error(trad('Caméra introuvable')), { name: 'NotFoundError' }); continue; }
                return s;
            } catch (e) {
                if (e?.name === 'NotAllowedError' || e?.name === 'SecurityError') throw e;
                last = e;
            }
        }
        if (strict) throw last || Object.assign(new Error(trad('Caméra introuvable')), { name: 'NotFoundError' });
        return await md.getUserMedia({ video: true, audio: false });   // repli (ouverture initiale seulement) : n'importe quelle caméra
    }

    /** Le flux correspond-il bien à la caméra demandée ? (quand le navigateur l'indique ; sinon on fait confiance) */
    matchesFacing(stream, facing) {
        const f = stream.getVideoTracks()[0]?.getSettings?.().facingMode;
        return !f || f === facing;
    }

    /** Identifiant de la caméra avant/arrière d'après son nom (les libellés ne sont lisibles qu'après autorisation). */
    async deviceFor(facing) {
        try {
            const list = (await navigator.mediaDevices.enumerateDevices()).filter(d => d.kind === 'videoinput' && d.deviceId);
            const back = /back|rear|arri[eè]re|environment|world/i, front = /front|user|avant|selfie|facetime/i;
            return list.find(d => (facing === 'environment' ? back : front).test(d.label))?.deviceId
                || (facing === 'environment' && list.length > 1 ? list[list.length - 1].deviceId : null);
        } catch { return null; }
    }

    /** Cette machine a-t-elle au moins deux caméras ? */
    static async cameraCount() {
        try { return (await navigator.mediaDevices.enumerateDevices()).filter(d => d.kind === 'videoinput').length; } catch { return 0; }
    }

    async start() {
        this._stopped = false;
        this.stream = await this.openStream();
        await this.attach();
        this.loop();
        return this;
    }

    /** Sans caméra (absente ou refusée) : la piste ne porte que la photo ou la vidéo du studio. */
    startBlank() {
        this._stopped = false; this.noPerson = true;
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
        else {
            // Navigateur sans requestVideoFrameCallback : on suit la cadence de l'écran plutôt qu'un intervalle lent
            const raf = () => { if (this._stopped) return; this.draw(); this._raf = requestAnimationFrame(raf); };
            this._raf = requestAnimationFrame(raf);
        }
        // Veille : si la caméra ne donne pas d'images (coupée, absente, application en arrière-plan), on dessine à intervalle
        // régulier — à la cadence normale tant qu'un fond du studio doit être vu, sinon juste de quoi rester en vie
        this._watch = setInterval(() => { if (performance.now() - this._lastDraw > (this.backdrop ? 45 : 150)) this.draw(); }, 33);
    }

    draw() {
        const v = this.video;
        // La photo ou la vidéo du studio se voit que la caméra soit allumée, coupée ou absente
        const fondSeul = !!this.backdrop && (this.noPerson || !v.videoWidth || this.backdrop.mode === 'plein');
        if (!v.videoWidth && !fondSeul) return;
        // Une image dessinée par image de caméra reçue : aucun saut d'image, aucun retard ajouté
        this._lastDraw = performance.now();
        if (fondSeul) { this.drawMedia(this.backdrop.mode === 'derriere' ? 'cover' : 'contain'); this.inset = null; return; }
        if (this.noPerson) { this.ctx.fillStyle = '#000'; this.ctx.fillRect(0, 0, this.w, this.h); return; }
        if (this.backdrop) { this.drawBackdrop(); return; }
        this.drawMain(this.ctx);
        this.drawInset();
    }

    /** En mode deux caméras, la seconde peut être passée en plein cadre (« Échanger »). */
    get mainIsPrimary() { return !(this.dual && this.video2.videoWidth && this.swapped); }

    /** Caméra principale, plein cadre, avec filtre, miroir et zoom. */
    drawMain(ctx) {
        const primary = this.mainIsPrimary;
        const main = primary ? this.video : this.video2;
        const mirror = primary ? this.mirror : this.facing2 === 'user';
        // zoom numérique = fenêtre source plus petite (si le matériel ne zoome pas) ; le zoom ne concerne que la caméra principale d'origine
        const digital = primary && !this.hwZoom ? this.zoom : 1;
        const css = FILTERS[this.filter]?.css || '';
        ctx.filter = css || 'none';
        this.cover(main, 0, 0, this.w, this.h, digital, mirror, ctx);
        if (css) ctx.filter = 'none';
    }

    /** Mode deux caméras : l'autre caméra en incrustation. */
    drawInset() {
        if (!(this.dual && this.video2.videoWidth)) { this.inset = null; return; }
        const primary = this.mainIsPrimary;
        const small = primary ? this.video2 : this.video;
        const mirror = primary ? this.facing2 === 'user' : this.mirror;
        this.inset = this.window(small, mirror);
    }

    /** Petite fenêtre aux coins arrondis en haut à gauche ; renvoie sa place (en fractions de l'image). */
    window(vid, mirror, zoom = 1, css = '') {
        const { ctx, w, h } = this;
        const iw = Math.round(w * 0.34), ih = Math.round(iw * 16 / 9), x = 18, y = Math.round(h * 0.14);
        const shape = () => { ctx.beginPath(); ctx.roundRect ? ctx.roundRect(x, y, iw, ih, 18) : ctx.rect(x, y, iw, ih); };
        ctx.save(); shape(); ctx.clip();
        if (css) ctx.filter = css;
        this.cover(vid, x, y, iw, ih, zoom, mirror);
        ctx.restore();
        ctx.save(); ctx.lineWidth = 4; ctx.strokeStyle = '#fff'; shape(); ctx.stroke(); ctx.restore();
        return { x: x / w, y: y / h, w: iw / w, h: ih / h };
    }

    // ── arrière-plan (studio) ───────────────────────────────────────
    setBackdrop(backdrop) {
        // Un masque ancien ne correspond plus à la personne : on en attend un neuf
        if (this.cutout && backdrop?.mode !== this.backdrop?.mode) this.cutout.ready = false;
        this.backdrop = backdrop;
        if (!this._stopped) this.draw();
    }

    /** Prépare le détourage (quelques Mo la première fois). Rejette si l'appareil ne sait pas le faire. */
    async prepareCutout() {
        if (this.cutout) return;
        const segment = await loadCutout();
        const canvas = (w, h, alpha) => { const c = document.createElement('canvas'); c.width = w; c.height = h; return [c, c.getContext('2d', { alpha })]; };
        // Image analysée et masque : au tiers de la taille. Le calcul est plus léger et l'agrandissement adoucit le bord.
        const [small, smallCtx] = canvas(Math.round(this.w / 3), Math.round(this.h / 3), false);
        const [mask, maskCtx] = canvas(small.width, small.height, true);
        const [person, personCtx] = canvas(this.w, this.h, true);     // la personne seule
        smallCtx.setTransform(small.width / this.w, 0, 0, small.height / this.h, 0, 0);
        this.cutout = { segment, small, smallCtx, mask, maskCtx, person, personCtx, ready: false, busy: 0, next: 0 };
        // Premier passage à vide : s'il échoue (carte graphique refusée…), on le saura tout de suite
        await segment(small);
    }

    /**
     * Nouveau découpage, au rythme que l'appareil supporte : après chaque calcul on lui laisse au moins autant de temps
     * pour dessiner. L'image, elle, ne l'attend jamais : la caméra reste à sa cadence.
     */
    refreshMask(c) {
        const t = performance.now();
        if ((c.busy && t - c.busy < 3000) || t < c.next) return;
        c.busy = t;
        this.drawMain(c.smallCtx);
        c.segment(c.small).then((result) => {
            const end = performance.now();
            c.busy = 0; c.next = end + Math.max(33, end - t);
            if (this._stopped || !result) return;
            c.maskCtx.globalCompositeOperation = 'copy';
            c.maskCtx.drawImage(result, 0, 0, c.mask.width, c.mask.height);
            c.ready = true;
        }).catch((e) => { c.busy = 0; this.cutout = null; this.onCutoutError?.(e); });
    }

    /** Photo ou vidéo du studio : « cover » derrière la personne, « contain » (rien de coupé) quand elle est montrée. */
    drawMedia(fit) {
        const { ctx, w, h } = this;
        const el = this.backdrop.el;
        const sw = el.videoWidth || el.width, sh = el.videoHeight || el.height;
        ctx.fillStyle = '#000'; ctx.fillRect(0, 0, w, h);
        if (!sw || !sh || (el.videoWidth && el.readyState < 2)) return;
        const scale = (fit === 'cover' ? Math.max : Math.min)(w / sw, h / sh);
        ctx.drawImage(el, (w - sw * scale) / 2, (h - sh * scale) / 2, sw * scale, sh * scale);
    }

    drawBackdrop() {
        const mode = this.backdrop.mode;
        if (mode === 'petit') {
            this.drawMedia('contain');
            this.window(this.video, this.mirror, this.hwZoom ? 1 : this.zoom, FILTERS[this.filter]?.css || '');
            this.inset = null;
            return;
        }
        const c = this.cutout;
        if (c) this.refreshMask(c);
        if (!c?.ready) { this.drawMain(this.ctx); this.drawInset(); return; }   // le détourage se prépare : la caméra reste visible
        // L'image actuelle de la personne, découpée avec le dernier masque connu, posée sur le fond
        const p = c.personCtx;
        p.globalCompositeOperation = 'copy';
        p.drawImage(c.mask, 0, 0, this.w, this.h);
        p.globalCompositeOperation = 'source-in';
        this.drawMain(p);
        p.globalCompositeOperation = 'source-over';
        this.drawMedia('cover');
        this.ctx.drawImage(c.person, 0, 0);
        this.drawInset();
    }

    /** Dessine une vidéo recadrée « cover » dans le rectangle (x, y, rw, rh), éventuellement en miroir. */
    cover(vid, x, y, rw, rh, zoom = 1, mirror = false, ctx = this.ctx) {
        if (!vid.videoWidth) return;
        const scale = Math.max(rw / vid.videoWidth, rh / vid.videoHeight) * zoom;
        const dw = vid.videoWidth * scale, dh = vid.videoHeight * scale;
        if (mirror) { ctx.save(); ctx.translate(x * 2 + rw, 0); ctx.scale(-1, 1); }
        ctx.drawImage(vid, x + (rw - dw) / 2, y + (rh - dh) / 2, dw, dh);
        if (mirror) ctx.restore();
    }

    /** Active/désactive la seconde caméra (incrustation). Lève une erreur si l'appareil ne peut pas ouvrir les deux en même temps. */
    async setDual(on) {
        if (this.source) { this.dual = false; return false; }
        if (!on) {
            this.stream2?.getTracks().forEach(t => t.stop());
            this.stream2 = null; this.video2.srcObject = null; this.dual = false; this.swapped = false; this.inset = null;
            return false;
        }
        const other = this.facing === 'user' ? 'environment' : 'user';
        const s = await this.openStream(other, true);     // échec = l'appareil n'autorise qu'une caméra à la fois
        this.stream2 = s; this.facing2 = other;
        this.video2.srcObject = s;
        await this.video2.play().catch(() => {});
        this.dual = true; this.swapped = false;
        return true;
    }

    /** En mode deux caméras : échange la caméra plein cadre et l'incrustation. */
    swap() { if (this.dual) this.swapped = !this.swapped; return this.swapped; }

    /** Piste vidéo à publier (flux du canvas). */
    get track() {
        // Sans cadence imposée : une image est émise dès qu'elle est dessinée (le plus bas retard possible)
        if (!this.out) this.out = this.canvas.captureStream();
        const t = this.out.getVideoTracks()[0];
        try { t.contentHint = 'motion'; } catch { /* facultatif */ }
        return t;
    }

    /** Avant ⇄ arrière sans toucher à la piste publiée : seul le flux dessiné change. En mode deux caméras : échange simplement les deux. */
    /** Le téléphone a fermé la caméra pendant qu'on était ailleurs : on la rouvre, la piste diffusée reste la même. */
    async revive() {
        const t = this.stream?.getVideoTracks?.()[0];
        // Le téléphone a pu mettre la vidéo cachée en pause pendant l'absence : sans elle, l'image resterait figée
        for (const v of [this.video, this.video2]) if (v.srcObject && v.paused) v.play().catch(() => {});
        if (this.source || this._stopped || (t && t.readyState !== 'ended')) return false;
        this.stream = await this.openStream(this.facing, false);
        await this.attach();
        return true;
    }

    async flip() {
        if (this.source) return this.facing;
        if (this.dual) { this.swap(); return this.swapped ? this.facing2 : this.facing; }
        const next = this.facing === 'user' ? 'environment' : 'user';
        const old = this.stream, wanted = this.facing;
        // La plupart des téléphones n'ouvrent pas une seconde caméra tant que la première est active : on libère d'abord l'ancienne
        old?.getTracks().forEach(t => t.stop());
        this.facing = next;
        try {
            const s = await this.openStream(next, true);
            this.stream = s;
            this.mirror = next === 'user';     // l'arrière n'est jamais en miroir par défaut (le texte reste lisible)
            this.wantedZoom = 1;
            await this.attach();
        } catch (e) {
            this.facing = wanted;              // échec (un seul objectif, refus…) : on rouvre la caméra précédente
            try { this.stream = await this.openStream(wanted, false); await this.attach(); } catch { /* l'appelant affichera l'erreur */ }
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
        if (this._raf) cancelAnimationFrame(this._raf);
        if (this._vfc && this.video.cancelVideoFrameCallback) this.video.cancelVideoFrameCallback(this._vfc);
        if (!this.source) this.stream?.getTracks().forEach(t => t.stop());
        this.out?.getTracks().forEach(t => t.stop());
        this.stream2?.getTracks().forEach(t => t.stop());
        this.video.srcObject = null; this.video2.srcObject = null; this.stream2 = null; this.dual = false;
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
