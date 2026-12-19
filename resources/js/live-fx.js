/** Effets visuels des lives : cœurs flottants, confettis, éclats d'emojis. Tout est en DOM/canvas, sans dépendance. */

const rand = (a, b) => a + Math.random() * (b - a);
const HEART_COLORS = ['#ff2d55', '#ff5c8a', '#ff8fab', '#ffb703', '#a855f7', '#22d3ee', '#fb7185'];
const MAX_HEARTS = 60;

/** Un cœur (ou un emoji) qui monte en ondulant depuis (x, y) en pixels dans `layer`. */
export function floatHeart(layer, x, y, emoji = '❤️') {
    if (!layer || layer.childElementCount > MAX_HEARTS) return;
    const el = document.createElement('span');
    el.className = 'lv-heart';
    const size = rand(22, 40);
    const dx = rand(-70, 70), rise = rand(180, 340), rot = rand(-35, 35);
    let extra = '';
    if (emoji === '❤️') {
        // vrai cœur vectoriel (net sur tous les écrans, couleurs variées) plutôt que l'emoji de la police
        const c = HEART_COLORS[Math.floor(Math.random() * HEART_COLORS.length)];
        el.innerHTML = '<svg viewBox="0 0 24 24" aria-hidden="true"><path d="M12 21.5 3.6 13.2A5.6 5.6 0 0 1 11.5 5.3l.5.5.5-.5a5.6 5.6 0 0 1 7.9 7.9Z"/></svg>';
        extra = `color:${c};filter:drop-shadow(0 2px 6px ${c}88);`;
    } else { el.textContent = emoji; }
    el.style.cssText = `left:${x}px;top:${y}px;font-size:${size}px;--dx:${dx}px;--rise:${rise}px;--rot:${rot}deg;--dur:${rand(1.6, 2.6)}s;` + extra;
    layer.appendChild(el);
    el.addEventListener('animationend', () => el.remove(), { once: true });
}

/** Rafale de `n` cœurs depuis la zone du bouton (coin bas droit). */
export function heartBurst(layer, n, fromRight = true, emoji = '❤️') {
    if (!layer) return;
    const r = layer.getBoundingClientRect();
    const x0 = fromRight ? r.width - 44 : r.width / 2, y0 = r.height - 130;
    for (let i = 0; i < n; i++) setTimeout(() => floatHeart(layer, x0 + rand(-18, 18), y0 + rand(-10, 10), emoji), i * 55);
}

/** Éclat d'emojis qui rayonnent autour d'un point (carte de cadeau). */
export function emojiBurst(layer, x, y, emoji, n = 10) {
    if (!layer) return;
    for (let i = 0; i < n; i++) {
        const el = document.createElement('span');
        el.className = 'lv-spark';
        const a = (Math.PI * 2 * i) / n + rand(-0.2, 0.2), d = rand(60, 130);
        el.textContent = emoji;
        el.style.cssText = `left:${x}px;top:${y}px;--tx:${Math.cos(a) * d}px;--ty:${Math.sin(a) * d}px;font-size:${rand(16, 28)}px`;
        layer.appendChild(el);
        el.addEventListener('animationend', () => el.remove(), { once: true });
    }
}

/** Confettis sur un canvas plein cadre ; le canvas se vide et se met en pause tout seul. */
export function confetti(canvas, { count = 140, x = 0.5, y = 0.35, spread = 1 } = {}) {
    if (!canvas) return;
    const ctx = canvas.getContext('2d');
    const w = canvas.width = canvas.clientWidth, h = canvas.height = canvas.clientHeight;
    const colors = ['#ff2d55', '#ffb703', '#22d3ee', '#a855f7', '#4ade80', '#fff'];
    const parts = Array.from({ length: count }, () => ({
        x: x * w, y: y * h, vx: rand(-7, 7) * spread, vy: rand(-12, -3), g: rand(0.18, 0.32),
        s: rand(5, 10), r: rand(0, 6.28), vr: rand(-0.3, 0.3), c: colors[Math.floor(Math.random() * colors.length)], life: rand(80, 150),
    }));
    if (canvas._raf) cancelAnimationFrame(canvas._raf);
    const tick = () => {
        ctx.clearRect(0, 0, w, h);
        let alive = 0;
        for (const p of parts) {
            if (p.life-- <= 0 || p.y > h + 20) continue;
            alive++;
            p.vy += p.g; p.x += p.vx; p.y += p.vy; p.r += p.vr; p.vx *= 0.99;
            ctx.save(); ctx.translate(p.x, p.y); ctx.rotate(p.r);
            ctx.globalAlpha = Math.min(1, p.life / 40);
            ctx.fillStyle = p.c; ctx.fillRect(-p.s / 2, -p.s / 4, p.s, p.s / 2);
            ctx.restore();
        }
        if (alive) canvas._raf = requestAnimationFrame(tick); else { ctx.clearRect(0, 0, w, h); canvas._raf = null; }
    };
    canvas._raf = requestAnimationFrame(tick);
}
