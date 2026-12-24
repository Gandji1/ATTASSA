/* Course de voitures : circuit vu du dessus, caméra qui suit la voiture.
   Seul : 3 pilotes ordinateur. À deux : chaque navigateur pilote sa voiture et envoie sa position à l'autre (12 fois par seconde). */
import { fit, clamp, wrapPi, fmt, beep, Pad } from './gamekit.js';

const W = 170;                       // largeur de la piste
const CTRL = [[-600, 0], [-200, 0], [300, -5], [800, -120], [1300, -330], [1900, -330], [2350, -80], [2480, 380], [2230, 740], [1750, 820], [1400, 1080], [1450, 1480], [950, 1700], [350, 1560], [-100, 1250], [-380, 850], [-520, 450]];

/** Circuit : courbe de Catmull-Rom fermée, rééchantillonnée tous les ~24 unités. */
function buildTrack() {
    const per = 24, raw = [];
    for (let i = 0; i < CTRL.length; i++) {
        const p0 = CTRL[(i - 1 + CTRL.length) % CTRL.length], p1 = CTRL[i], p2 = CTRL[(i + 1) % CTRL.length], p3 = CTRL[(i + 2) % CTRL.length];
        for (let k = 0; k < per; k++) {
            const t = k / per, t2 = t * t, t3 = t2 * t;
            raw.push([0, 1].map((a) => 0.5 * ((2 * p1[a]) + (-p0[a] + p2[a]) * t + (2 * p0[a] - 5 * p1[a] + 4 * p2[a] - p3[a]) * t2 + (-p0[a] + 3 * p1[a] - 3 * p2[a] + p3[a]) * t3)));
        }
    }
    const cum = [0];
    for (let i = 1; i <= raw.length; i++) cum.push(cum[i - 1] + Math.hypot(raw[i % raw.length][0] - raw[i - 1][0], raw[i % raw.length][1] - raw[i - 1][1]));
    const L = cum[raw.length], N = Math.round(L / 24), pts = [];
    let j = 0;
    for (let k = 0; k < N; k++) {
        const s = (k / N) * L;
        while (cum[j + 1] < s) j++;
        const f = (s - cum[j]) / (cum[j + 1] - cum[j]), a = raw[j], b = raw[(j + 1) % raw.length];
        pts.push({ x: a[0] + (b[0] - a[0]) * f, y: a[1] + (b[1] - a[1]) * f });
    }
    // La ligne de départ est au milieu de la grande ligne droite (et non dans un virage)
    let s0 = 0, best = Infinity;
    pts.forEach((p, i) => { const d = (p.x - 60) ** 2 + (p.y + 3) ** 2; if (d < best) { best = d; s0 = i; } });
    pts.push(...pts.splice(0, s0));
    pts.forEach((p, i) => {
        const a = pts[(i - 1 + N) % N], b = pts[(i + 1) % N], d = Math.hypot(b.x - a.x, b.y - a.y) || 1;
        p.tx = (b.x - a.x) / d; p.ty = (b.y - a.y) / d; p.nx = -p.ty; p.ny = p.tx; p.ang = Math.atan2(p.ty, p.tx);
    });
    return { pts, N, L };
}

const DIFF = { easy: 0.74, normal: 0.86, hard: 0.97 };
const COLORS = ['#ef4444', '#3b82f6', '#22c55e', '#f59e0b'];

export function startRace(o) {
    const { canvas } = o, c = canvas.getContext('2d'), net = o.net || null;
    const T = buildTrack(), P = T.pts, N = T.N, laps = o.laps || 3;
    const pad = new Pad(canvas);
    pad.bind('left', ['ArrowLeft', 'KeyA', 'KeyQ']); pad.bind('right', ['ArrowRight', 'KeyD']);
    pad.bind('gas', ['ArrowUp', 'KeyW', 'KeyZ']); pad.bind('brake', ['ArrowDown', 'KeyS', 'Space']);

    // Décor : arbres semés autour de la piste (graine fixe : le même pour les deux joueurs)
    let seed = 7; const rnd = () => (seed = (seed * 16807) % 2147483647) / 2147483647;
    const trees = [];
    for (let i = 0; i < 260; i++) {
        const p = P[Math.floor(rnd() * N)], side = rnd() < 0.5 ? -1 : 1, d = W / 2 + 70 + rnd() * 420;
        trees.push({ x: p.x + p.nx * d * side, y: p.y + p.ny * d * side, r: 18 + rnd() * 26 });
    }

    const mk = (i, name, human, color) => {
        const idx = (N - 3 - i * 3 + N) % N, side = i % 2 ? 1 : -1, p = P[idx];
        return { i, name, human, color, x: p.x + p.nx * side * W * 0.2, y: p.y + p.ny * side * W * 0.2, a: p.ang, vx: 0, vy: 0, vf: 0, idx, prog: -(N - idx), best: null,
            finished: null, onGrass: false, lane: (rnd() - 0.5) * W * 0.45, skill: 1, tx: 0, ty: 0, ta: 0 };
    };
    const cars = [];
    const mySlot = net && !net.isHost ? 1 : 0;
    if (net) {
        const me = mk(mySlot, o.myName || 'Moi', true, COLORS[mySlot]), op = mk(1 - mySlot, o.opName || 'Ami', false, COLORS[1 - mySlot]);
        op.remote = true; cars.push(me, op); me.me = true;
    } else {
        const me = mk(0, o.myName || 'Moi', true, COLORS[0]); me.me = true; cars.push(me);
        const sk = DIFF[o.difficulty] || DIFF.normal;
        ['Léo', 'Moussa', 'Awa'].forEach((n, k) => { const a = mk(k + 1, n, false, ['#3b82f6', '#22c55e', '#f59e0b'][k]); a.skill = sk * (0.93 + 0.07 * (k % 3) / 2 + (k === 0 ? 0.04 : 0)); cars.push(a); });
    }
    const me = cars.find((x) => x.me);

    let state = net ? 'wait' : 'count', t0 = performance.now(), raceStart = 0, countAt = performance.now(), last = performance.now(), raf = 0, done = false, sendT = 0, readyT = 0, ended = false;
    let opFinish = null, myFinish = null, resultSent = false;

    // ─── Réseau ──────────────────────────────────────────────────────────────
    if (net) {
        net.on('st', (d) => { const op = cars.find((x) => x.remote); if (!op) return; op.tx = d.x; op.ty = d.y; op.ta = d.a; op.vf = d.v; op.prog = d.p; op.lap = d.l; if (!op.seen) { op.x = d.x; op.y = d.y; op.a = d.a; op.seen = true; } });
        net.on('ready', () => { if (net.isHost && state === 'wait') { net.send('go', {}); begin(); } else if (net.isHost && state !== 'wait') net.send('go', {}); });
        net.on('go', () => { if (state === 'wait') begin(); });
        net.on('fin', (d) => { opFinish = d.t; });
    }
    function begin() { state = 'count'; countAt = performance.now(); }

    // ─── Physique ────────────────────────────────────────────────────────────
    function nearest(car) {
        let best = car.idx, bd = Infinity;
        for (let k = -28; k <= 28; k++) {
            const i = (car.idx + k + N * 4) % N, d = (P[i].x - car.x) ** 2 + (P[i].y - car.y) ** 2;
            if (d < bd) { bd = d; best = i; }
        }
        let dlt = best - car.idx; if (dlt < -N / 2) dlt += N; else if (dlt > N / 2) dlt -= N;
        car.idx = best; car.prog += dlt; car.dist = Math.sqrt(bd);
    }

    function step(car, ctl, dt) {
        const gras = (car.dist || 0) > W / 2;
        car.onGrass = gras;
        const maxV = gras ? 230 : 560 * (car.human ? 1 : car.skill);
        let fx = Math.cos(car.a), fy = Math.sin(car.a);
        let vf = car.vx * fx + car.vy * fy, vl = -car.vx * fy + car.vy * fx;
        if (ctl.gas) vf += (vf > maxV ? -400 : 430 * (1 - Math.max(0, vf) / maxV) + 40) * dt;
        if (ctl.brake) vf -= (vf > 0 ? 780 : 360) * dt;
        vf = Math.max(vf, -150);
        vf *= 1 - (gras ? 2.4 : 0.35) * dt;
        const steer = clamp(ctl.steer, -1, 1);
        car.a += steer * 2.7 * clamp(Math.abs(vf) / 170, 0, 1) * Math.sign(vf || 1) * (1 - 0.3 * clamp(Math.abs(vf) / 560, 0, 1)) * dt;
        vl *= Math.exp(-6.2 * dt);
        fx = Math.cos(car.a); fy = Math.sin(car.a);
        car.vx = fx * vf - fy * vl; car.vy = fy * vf + fx * vl; car.vf = vf;
        car.x += car.vx * dt; car.y += car.vy * dt;
        nearest(car);
        // Barrière invisible loin de la piste : on est ramené doucement
        if (car.dist > W * 1.15) { const p = P[car.idx]; car.x += (p.x - car.x) * 0.08; car.y += (p.y - car.y) * 0.08; car.vx *= 0.9; car.vy *= 0.9; }
    }

    function aiControl(car) {
        const look = 9 + Math.floor(Math.abs(car.vf) / 45), p = P[(car.idx + look) % N];
        const tx = p.x + p.nx * car.lane, ty = p.y + p.ny * car.lane;
        const diff = wrapPi(Math.atan2(ty - car.y, tx - car.x) - car.a);
        const a1 = P[(car.idx + 6) % N].ang, a2 = P[(car.idx + 26) % N].ang, curve = Math.abs(wrapPi(a2 - a1));
        const target = 560 * car.skill * (1 - clamp(curve * 1.25, 0, 0.62));
        return { steer: clamp(diff * 2.4, -1, 1), gas: car.vf < target, brake: car.vf > target + 70 };
    }

    function collide() {
        for (let i = 0; i < cars.length; i++) for (let j = i + 1; j < cars.length; j++) {
            const a = cars[i], b = cars[j], dx = b.x - a.x, dy = b.y - a.y, d = Math.hypot(dx, dy);
            if (d > 0 && d < 40) {
                const nx = dx / d, ny = dy / d, push = (40 - d) / 2;
                if (!a.remote) { a.x -= nx * push; a.y -= ny * push; a.vx -= nx * 30; a.vy -= ny * 30; }
                if (!b.remote) { b.x += nx * push; b.y += ny * push; b.vx += nx * 30; b.vy += ny * 30; }
            }
        }
    }

    function update(dt) {
        const now = performance.now();
        if (state === 'count') {
            const n = 3 - Math.floor((now - countAt) / 900);
            if (n !== o._lastN) { o._lastN = n; if (n > 0) beep(440, 0.15); }
            if (n <= 0) { state = 'run'; raceStart = now; beep(880, 0.4); }
        }
        const running = state === 'run';
        for (const car of cars) {
            if (car.remote) {   // voiture de l'ami : on la rapproche de la dernière position reçue
                if (car.seen) { car.x += (car.tx - car.x) * 0.3; car.y += (car.ty - car.y) * 0.3; car.a += wrapPi(car.ta - car.a) * 0.3; nearest(car); }
                continue;
            }
            if (car.finished) { step(car, { steer: 0, gas: false, brake: true }, dt); continue; }
            let ctl = { steer: 0, gas: false, brake: false };
            if (running) {
                if (car.me) ctl = { steer: (pad.down('right') ? 1 : 0) - (pad.down('left') ? 1 : 0), gas: pad.down('gas') || o.auto, brake: pad.down('brake') };
                else ctl = aiControl(car);
            }
            if (state === 'wait' || state === 'count') { car.vx = car.vy = 0; continue; }
            step(car, ctl, dt);
            if (!car.finished && car.prog >= laps * N) {
                car.finished = now - raceStart; if (car.me) { myFinish = car.finished; beep(660, 0.5, 'triangle'); if (net) net.send('fin', { t: myFinish }); finish(); }
            }
        }
        collide();
        if (net && now - sendT > 80 && (state === 'run' || state === 'count')) {
            sendT = now; net.send('st', { x: Math.round(me.x), y: Math.round(me.y), a: +me.a.toFixed(3), v: Math.round(me.vf), p: +me.prog.toFixed(1) });
        }
        if (net && state === 'wait' && now - readyT > 900 && !net.isHost) { readyT = now; net.send('ready', {}); }
        if (net && myFinish != null && opFinish == null && !ended && now - raceStart - myFinish > 25000) finish(true);
    }

    function ranking() {
        const arr = cars.slice().sort((a, b) => {
            const fa = a.remote ? (opFinish != null ? opFinish : null) : a.finished, fb = b.remote ? (opFinish != null ? opFinish : null) : b.finished;
            if (fa != null && fb != null) return fa - fb;
            if (fa != null) return -1; if (fb != null) return 1;
            return b.prog - a.prog;
        });
        return arr;
    }

    function finish(timeout = false) {
        if (ended) return; ended = true;
        const rank = ranking().indexOf(me) + 1;
        o.onFinish && o.onFinish({ time_ms: Math.round(myFinish), rank, total: cars.length, timeout, opponentMs: opFinish });
    }

    // ─── Dessin ──────────────────────────────────────────────────────────────
    function drawCar(car) {
        c.save(); c.translate(car.x, car.y); c.rotate(car.a);
        c.fillStyle = 'rgba(0,0,0,.25)'; c.beginPath(); c.ellipse(4, 5, 28, 14, 0, 0, 7); c.fill();
        c.fillStyle = '#111'; [[-14, -13], [-14, 9], [13, -13], [13, 9]].forEach(([x, y]) => c.fillRect(x - 5, y, 10, 5));
        c.fillStyle = car.color; c.beginPath(); c.roundRect(-24, -11, 48, 22, 7); c.fill();
        c.fillStyle = 'rgba(255,255,255,.85)'; c.fillRect(-6, -8, 4, 16);   // bande
        c.fillStyle = '#0f172a'; c.beginPath(); c.roundRect(2, -8, 12, 16, 3); c.fill();   // pare-brise
        c.fillStyle = '#fde047'; c.fillRect(22, -9, 3, 5); c.fillRect(22, 4, 3, 5);
        c.restore();
    }

    function render() {
        const { w, h, dpr } = fit(canvas);
        c.setTransform(dpr, 0, 0, dpr, 0, 0);
        c.fillStyle = '#3d8b3d'; c.fillRect(0, 0, w, h);
        const portrait = h > w, zoom = clamp(Math.min(w, h) / 620, 0.55, 1.25) * (1 - clamp(Math.abs(me.vf) / 560, 0, 1) * 0.18);
        c.save();
        c.translate(w / 2, h * (portrait ? 0.68 : 0.64));
        c.scale(zoom, zoom); c.rotate(-me.a - Math.PI / 2); c.translate(-me.x, -me.y);
        // arbres
        const R = (Math.hypot(w, h) / zoom) / 2 + 80;
        c.fillStyle = '#2f7a2f';
        for (const t of trees) if ((t.x - me.x) ** 2 + (t.y - me.y) ** 2 < R * R) { c.beginPath(); c.arc(t.x, t.y, t.r, 0, 7); c.fill(); c.fillStyle = '#2b6f2b'; c.beginPath(); c.arc(t.x - 4, t.y - 4, t.r * 0.6, 0, 7); c.fill(); c.fillStyle = '#2f7a2f'; }
        // piste : bordure rouge/blanc, asphalte, ligne centrale
        c.lineJoin = 'round'; c.lineCap = 'round';
        const path = () => { c.beginPath(); P.forEach((p, i) => (i ? c.lineTo(p.x, p.y) : c.moveTo(p.x, p.y))); c.closePath(); };
        path(); c.strokeStyle = '#f8fafc'; c.lineWidth = W + 26; c.stroke();
        path(); c.strokeStyle = '#dc2626'; c.lineWidth = W + 26; c.setLineDash([44, 44]); c.stroke(); c.setLineDash([]);
        path(); c.strokeStyle = '#3f3f46'; c.lineWidth = W; c.stroke();
        path(); c.strokeStyle = 'rgba(255,255,255,.55)'; c.lineWidth = 5; c.setLineDash([36, 40]); c.stroke(); c.setLineDash([]);
        // ligne de départ
        const s = P[0]; c.save(); c.translate(s.x, s.y); c.rotate(s.ang);
        for (let k = 0; k < 8; k++) for (let m = 0; m < 2; m++) { c.fillStyle = (k + m) % 2 ? '#fff' : '#111'; c.fillRect(m * 14 - 14, -W / 2 + k * (W / 8), 14, W / 8); }
        c.restore();
        cars.slice().sort((a, b) => (a.me ? 1 : 0) - (b.me ? 1 : 0)).forEach(drawCar);
        c.restore();

        // HUD
        const rank = ranking(), pos = rank.indexOf(me) + 1, lap = clamp(Math.floor(me.prog / N) + 1, 1, laps);
        const t = state === 'run' ? (me.finished ?? performance.now() - raceStart) : 0;
        c.fillStyle = 'rgba(0,0,0,.45)'; c.beginPath(); c.roundRect(10, 10, 170, 84, 12); c.fill();
        c.fillStyle = '#fff'; c.font = 'bold 26px sans-serif'; c.textAlign = 'left'; c.textBaseline = 'alphabetic';
        c.fillText(`${pos}/${cars.length}`, 22, 42);
        c.font = '600 15px sans-serif'; c.fillText(`Tour ${lap}/${laps}`, 22, 64); c.fillText(fmt(t), 22, 84);
        const kmh = Math.round(Math.abs(me.vf) * 0.36);
        c.textAlign = 'right'; c.font = 'bold 22px sans-serif'; c.fillStyle = 'rgba(0,0,0,.45)'; c.beginPath(); c.roundRect(w - 120, 10, 110, 38, 12); c.fill();
        c.fillStyle = '#fff'; c.fillText(`${kmh} km/h`, w - 20, 37);
        // mini-carte
        const mw = 110, mh = 80, ox = w - mw - 12, oy = 56;
        let minx = Infinity, maxx = -Infinity, miny = Infinity, maxy = -Infinity; P.forEach((p) => { minx = Math.min(minx, p.x); maxx = Math.max(maxx, p.x); miny = Math.min(miny, p.y); maxy = Math.max(maxy, p.y); });
        const k = Math.min((mw - 10) / (maxx - minx), (mh - 10) / (maxy - miny));
        c.fillStyle = 'rgba(0,0,0,.4)'; c.beginPath(); c.roundRect(ox, oy, mw, mh, 10); c.fill();
        c.beginPath(); P.forEach((p, i) => { const x = ox + 5 + (p.x - minx) * k, y = oy + 5 + (p.y - miny) * k; i ? c.lineTo(x, y) : c.moveTo(x, y); }); c.closePath();
        c.strokeStyle = '#e5e7eb'; c.lineWidth = 3; c.stroke();
        cars.forEach((car) => { c.fillStyle = car.color; c.beginPath(); c.arc(ox + 5 + (car.x - minx) * k, oy + 5 + (car.y - miny) * k, car.me ? 4 : 3, 0, 7); c.fill(); });

        // compte à rebours / attente / arrivée
        c.textAlign = 'center';
        if (state === 'wait') { banner(c, w, h, trad('En attente de ton ami…'), ''); }
        if (state === 'count') {
            const n = 3 - Math.floor((performance.now() - countAt) / 900);
            c.fillStyle = '#fff'; c.font = 'bold 120px sans-serif'; c.strokeStyle = '#000'; c.lineWidth = 8; c.strokeText(n > 0 ? String(n) : 'GO!', w / 2, h * 0.38); c.fillText(n > 0 ? String(n) : 'GO!', w / 2, h * 0.38);
        }
        if (me.finished != null) {
            const r = rank.indexOf(me) + 1;
            banner(c, w, h, r === 1 ? '🏆 Victoire !' : `🏁 ${r}${r === 1 ? 'er' : 'e'} place`, `Temps ${fmt(me.finished)}` + (net ? (opFinish != null ? ` · ami ${fmt(opFinish)}` : trad(' · en attente de ton ami…')) : ''));
        }
        // boutons tactiles
        const b = Math.max(34, Math.min(46, Math.min(w, h) * 0.1)), pad2 = 14;
        pad.setButtons([
            { id: 'left', x: pad2 + b, y: h - pad2 - b, r: b, label: '◀', color: '#fff' },
            { id: 'right', x: pad2 + b * 3.3, y: h - pad2 - b, r: b, label: '▶', color: '#fff' },
            { id: 'brake', x: w - pad2 - b * 3.3, y: h - pad2 - b, r: b * 0.85, label: '■', sub: 'Frein', color: '#f87171' },
            { id: 'gas', x: w - pad2 - b, y: h - pad2 - b * 1.2, r: b * 1.15, label: '▲', sub: 'Gaz', color: '#4ade80' },
        ]);
        pad.draw(c);
    }

    function banner(c, w, h, a, b) {
        c.fillStyle = 'rgba(0,0,0,.6)'; c.beginPath(); c.roundRect(w / 2 - 170, h * 0.28, 340, b ? 100 : 70, 16); c.fill();
        c.fillStyle = '#fff'; c.font = 'bold 28px sans-serif'; c.textAlign = 'center'; c.fillText(a, w / 2, h * 0.28 + 42);
        if (b) { c.font = '600 16px sans-serif'; c.fillText(b, w / 2, h * 0.28 + 74); }
    }

    function frame(now) {
        if (done) return;
        let dt = Math.min(0.05, (now - last) / 1000); last = now;
        // pas fixe de 1/60 s pour une physique identique sur tous les appareils
        let acc = dt; while (acc > 0) { const s = Math.min(acc, 1 / 60); update(s); acc -= s; }
        render();
        raf = requestAnimationFrame(frame);
    }
    if (!net) { begin(); }
    raf = requestAnimationFrame(frame);
    window.__game = { state: () => ({ state, prog: me.prog, lap: Math.floor(me.prog / N) + 1, vf: me.vf, x: me.x, y: me.y, finished: me.finished, cars: cars.map((x) => ({ n: x.name, p: x.prog, f: x.finished })), N, laps }), pad };

    return {
        destroy() { done = true; cancelAnimationFrame(raf); pad.destroy(); },
        myTime: () => myFinish,
        opponentTime: () => opFinish,
    };
}
