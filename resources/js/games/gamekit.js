/* Outils communs aux jeux d'arcade : canevas net sur tous les écrans, manette clavier + tactile, sons courts. */

/** Adapte la résolution du canevas à son affichage (écrans Retina compris) et renvoie sa taille en pixels CSS. */
export function fit(canvas) {
    const dpr = Math.min(window.devicePixelRatio || 1, 2);
    const r = canvas.getBoundingClientRect();
    const w = Math.max(200, Math.round(r.width)), h = Math.max(200, Math.round(r.height));
    if (canvas.width !== Math.round(w * dpr) || canvas.height !== Math.round(h * dpr)) {
        canvas.width = Math.round(w * dpr); canvas.height = Math.round(h * dpr);
    }
    return { w, h, dpr };
}

export const clamp = (v, a, b) => Math.max(a, Math.min(b, v));
export const wrapPi = (a) => { while (a > Math.PI) a -= 2 * Math.PI; while (a < -Math.PI) a += 2 * Math.PI; return a; };

/** 83450 → « 1:23.45 » */
export function fmt(ms) {
    if (ms == null) return '--:--.--';
    const m = Math.floor(ms / 60000), s = Math.floor(ms / 1000) % 60, c = Math.floor(ms / 10) % 100;
    return `${m}:${String(s).padStart(2, '0')}.${String(c).padStart(2, '0')}`;
}

let ctx = null;
export const sound = { on: true };
/** Petit bip (aucun fichier audio à télécharger). */
export function beep(freq = 440, dur = 0.12, type = 'square', vol = 0.06) {
    if (!sound.on) return;
    try {
        ctx = ctx || new (window.AudioContext || window.webkitAudioContext)();
        if (ctx.state === 'suspended') ctx.resume();
        const o = ctx.createOscillator(), g = ctx.createGain(), t = ctx.currentTime;
        o.type = type; o.frequency.value = freq;
        g.gain.setValueAtTime(vol, t); g.gain.exponentialRampToValueAtTime(0.0001, t + dur);
        o.connect(g); g.connect(ctx.destination); o.start(t); o.stop(t + dur + 0.02);
    } catch { /* son indisponible : le jeu continue */ }
}

/**
 * Manette : touches du clavier + boutons tactiles dessinés sur le canevas + manette virtuelle flottante.
 * Les boutons sont décrits à chaque image (leur position dépend de la taille de l'écran).
 */
export class Pad {
    constructor(canvas, { stick = false } = {}) {
        this.canvas = canvas; this.useStick = stick;
        this.keys = new Set(); this.buttons = []; this.touches = new Map();   // pointerId -> id du bouton
        this.stick = { on: false, id: null, ox: 0, oy: 0, x: 0, y: 0, R: 56 };
        this.edge = new Set();                                                  // appuis survenus depuis la dernière lecture
        this.release = new Map();                                               // id -> durée de maintien du bouton relâché
        this._held = new Map();
        this.binds = {};
        const kd = (e) => {
            if (e.repeat) { if (this._isBound(e.code)) e.preventDefault(); return; }
            this.keys.add(e.code);
            const id = this._idOf(e.code); if (id) { this.edge.add(id); this._held.set(id, performance.now()); }
            if (this._isBound(e.code)) e.preventDefault();
        };
        const ku = (e) => {
            this.keys.delete(e.code);
            const id = this._idOf(e.code);
            if (id && this._held.has(id) && !this.down(id)) { this.release.set(id, performance.now() - this._held.get(id)); this._held.delete(id); }
        };
        const pd = (e) => this._pointerDown(e), pm = (e) => this._pointerMove(e), pu = (e) => this._pointerUp(e);
        window.addEventListener('keydown', kd); window.addEventListener('keyup', ku);
        canvas.addEventListener('pointerdown', pd); canvas.addEventListener('pointermove', pm);
        canvas.addEventListener('pointerup', pu); canvas.addEventListener('pointercancel', pu);
        canvas.addEventListener('contextmenu', (e) => e.preventDefault());
        this._off = () => {
            window.removeEventListener('keydown', kd); window.removeEventListener('keyup', ku);
            canvas.removeEventListener('pointerdown', pd); canvas.removeEventListener('pointermove', pm);
            canvas.removeEventListener('pointerup', pu); canvas.removeEventListener('pointercancel', pu);
        };
    }
    bind(id, codes) { this.binds[id] = codes; }
    _idOf(code) { for (const id in this.binds) if (this.binds[id].includes(code)) return id; return null; }
    _isBound(code) { return this._idOf(code) !== null; }
    destroy() { this._off(); }

    setButtons(list) { this.buttons = list; }
    _pos(e) { const r = this.canvas.getBoundingClientRect(); return { x: e.clientX - r.left, y: e.clientY - r.top }; }
    _hit(p) { return this.buttons.find((b) => Math.hypot(p.x - b.x, p.y - b.y) <= b.r * 1.25); }

    _pointerDown(e) {
        e.preventDefault();
        try { this.canvas.setPointerCapture(e.pointerId); } catch {}
        const p = this._pos(e), b = this._hit(p);
        if (b) {
            this.touches.set(e.pointerId, b.id); this.edge.add(b.id); this._held.set(b.id, performance.now());
        } else if (this.useStick && p.x < this.canvas.getBoundingClientRect().width * 0.6 && !this.stick.on) {
            Object.assign(this.stick, { on: true, id: e.pointerId, ox: p.x, oy: p.y, x: p.x, y: p.y });
        }
    }
    _pointerMove(e) {
        if (this.stick.on && e.pointerId === this.stick.id) { const p = this._pos(e); this.stick.x = p.x; this.stick.y = p.y; }
        else if (this.touches.has(e.pointerId)) {
            const b = this._hit(this._pos(e)), old = this.touches.get(e.pointerId);
            if ((b ? b.id : null) !== old) { this._releaseId(old); if (b) { this.touches.set(e.pointerId, b.id); this.edge.add(b.id); this._held.set(b.id, performance.now()); } else this.touches.delete(e.pointerId); }
        }
    }
    _pointerUp(e) {
        if (this.stick.on && e.pointerId === this.stick.id) { this.stick.on = false; this.stick.id = null; }
        if (this.touches.has(e.pointerId)) { const id = this.touches.get(e.pointerId); this.touches.delete(e.pointerId); this._releaseId(id); }
    }
    _releaseId(id) { if (this._held.has(id) && !this.down(id)) { this.release.set(id, performance.now() - this._held.get(id)); this._held.delete(id); } }

    /** Le bouton est-il enfoncé (clavier ou doigt) ? */
    down(id) {
        for (const v of this.touches.values()) if (v === id) return true;
        return (this.binds[id] || []).some((c) => this.keys.has(c));
    }
    /** Vrai une seule fois par appui. */
    pressed(id) { const r = this.edge.has(id); this.edge.delete(id); return r; }
    /** Durée (ms) du dernier maintien si le bouton vient d'être relâché, sinon null. */
    released(id) { const r = this.release.get(id); this.release.delete(id); return r ?? null; }
    /** Direction de la manette virtuelle, de -1 à 1 sur chaque axe (en repère écran). */
    vector() {
        if (!this.stick.on) return { x: 0, y: 0 };
        const dx = this.stick.x - this.stick.ox, dy = this.stick.y - this.stick.oy, d = Math.hypot(dx, dy);
        if (d < 6) return { x: 0, y: 0 };
        const k = Math.min(1, d / this.stick.R) / d; return { x: dx * k, y: dy * k };
    }

    draw(c) {
        for (const b of this.buttons) {
            const on = this.down(b.id);
            c.save(); c.globalAlpha = on ? 0.85 : 0.5;
            c.fillStyle = b.color || '#ffffff'; c.beginPath(); c.arc(b.x, b.y, b.r, 0, Math.PI * 2); c.fill();
            c.globalAlpha = 1; c.fillStyle = b.text || '#111'; c.font = `bold ${Math.round(b.r * 0.72)}px sans-serif`; c.textAlign = 'center'; c.textBaseline = 'middle';
            c.fillText(b.label, b.x, b.y + 1);
            if (b.sub) { c.font = `600 ${Math.round(b.r * 0.28)}px sans-serif`; c.fillText(b.sub, b.x, b.y + b.r * 0.6); }
            c.restore();
        }
        if (this.stick.on) {
            c.save(); c.globalAlpha = 0.35; c.fillStyle = '#fff';
            c.beginPath(); c.arc(this.stick.ox, this.stick.oy, this.stick.R, 0, Math.PI * 2); c.fill();
            const v = this.vector(); c.globalAlpha = 0.8;
            c.beginPath(); c.arc(this.stick.ox + v.x * this.stick.R, this.stick.oy + v.y * this.stick.R, 24, 0, Math.PI * 2); c.fill(); c.restore();
        }
    }
}
