/* Football d'arcade, 3 contre 3 (gardien + 2 joueurs), vu du dessus.
   Chaque joueur humain dirige le joueur de champ le plus proche du ballon ; les autres sont menés par l'ordinateur.
   Seul : l'adversaire est l'ordinateur. À deux : l'ordinateur de l'hôte fait tourner tout le match et envoie l'image
   15 fois par seconde ; l'invité envoie ses commandes (direction, sprint, tir). */
import { fit, clamp, beep, Pad } from './gamekit.js';

const PW = 1000, PH = 620, GW = 190, GD = 38, PR = 15, BR = 9;      // terrain, largeur et profondeur des buts, rayons
const GY1 = (PH - GW) / 2, GY2 = (PH + GW) / 2;
const DIFF = { easy: 0.7, normal: 0.84, hard: 0.97 };

const home = (team) => {
    const s = team === 0 ? 1 : -1, X = (x) => (team === 0 ? x : PW - x);
    return [{ x: X(46), y: PH / 2 }, { x: X(330), y: PH * 0.32 }, { x: X(330), y: PH * 0.68 }];
};

export class FootSim {
    constructor({ minutes = 3, skill = DIFF.normal, aiTeams = [1] } = {}) {
        this.minutes = minutes; this.skill = skill; this.aiTeams = aiTeams;
        this.score = [0, 0]; this.time = minutes * 60; this.state = 'count'; this.stateT = 2.2; this.clock = 0;
        this.players = [];
        for (let t = 0; t < 2; t++) home(t).forEach((h, i) => this.players.push({ team: t, idx: i, gk: i === 0, x: h.x, y: h.y, vx: 0, vy: 0, fx: t === 0 ? 1 : -1, fy: 0, home: h, kickCd: 0 }));
        this.ball = { x: PW / 2, y: PH / 2, vx: 0, vy: 0 };
        this.active = [1, 1]; this.lock = [0, 0];
        this.lastGoal = null; this.events = [];
    }
    team(t) { return this.players.filter((p) => p.team === t); }
    reset(kickTeam) {
        this.players.forEach((p) => { p.x = p.home.x; p.y = p.home.y; p.vx = p.vy = 0; });
        Object.assign(this.ball, { x: PW / 2, y: PH / 2, vx: 0, vy: 0 });
        this.state = 'count'; this.stateT = 1.6;
    }

    /** inputs[t] = { dx, dy, sprint, shoot (0..1 puissance, 0 = pas de tir), sw } ou null si l'ordinateur mène cette équipe */
    step(dt, inputs) {
        this.clock += dt; this.events.length = 0;
        const b = this.ball;
        if (this.state === 'count') { this.stateT -= dt; if (this.stateT <= 0) this.state = 'play'; }
        else if (this.state === 'goal') { this.stateT -= dt; if (this.stateT <= 0) this.reset(); }
        else if (this.state === 'ended') { /* match terminé */ }
        const play = this.state === 'play';
        if (play) { this.time -= dt; if (this.time <= 0) { this.time = 0; this.state = 'ended'; this.events.push('end'); } }

        for (let t = 0; t < 2; t++) {
            const inp = inputs[t], team = this.team(t);
            // joueur actif : le plus proche du ballon, avec un petit délai pour éviter les changements nerveux
            const field = team.filter((p) => !p.gk);
            if (inp && inp.sw && this.clock > this.lock[t]) { this.active[t] = this.active[t] === 1 ? 2 : 1; this.lock[t] = this.clock + 1.4; }
            else if (this.clock > this.lock[t]) {
                const near = field.reduce((a, p) => (Math.hypot(p.x - b.x, p.y - b.y) < Math.hypot(a.x - b.x, a.y - b.y) - 30 ? p : a), field.find((p) => p.idx === this.active[t]));
                if (near.idx !== this.active[t]) { this.active[t] = near.idx; this.lock[t] = this.clock + 0.5; }
            }
            for (const p of team) {
                p.kickCd = Math.max(0, p.kickCd - dt);
                const human = inp && !p.gk && p.idx === this.active[t];
                let want;
                if (!play) want = { x: 0, y: 0, sp: 0 };
                else if (human) { const m = Math.hypot(inp.dx, inp.dy); want = { x: m > 1 ? inp.dx / m : inp.dx, y: m > 1 ? inp.dy / m : inp.dy, sp: inp.sprint ? 1 : 0 }; }
                else want = this.ai(p, t);
                const sp = (p.gk ? 150 : 175) * (human ? 1 : (this.aiTeams.includes(t) || !inp ? this.skill : 0.92)) * (want.sp ? 1.32 : 1);
                p.vx += (want.x * sp - p.vx) * Math.min(1, dt * 9); p.vy += (want.y * sp - p.vy) * Math.min(1, dt * 9);
                p.x = clamp(p.x + p.vx * dt, PR, PW - PR); p.y = clamp(p.y + p.vy * dt, PR, PH - PR);
                if (Math.hypot(p.vx, p.vy) > 20) { p.fx = p.vx; p.fy = p.vy; const m = Math.hypot(p.fx, p.fy); p.fx /= m; p.fy /= m; }
                if (human && play && inp.shoot > 0) this.kick(p, inp.shoot, inp.dx || inp.dy ? { x: inp.dx, y: inp.dy } : null);
                if (want.shoot && play) this.kick(p, want.shoot, want.aim);
            }
        }
        // contacts joueur ↔ joueur (on s'écarte) et joueur ↔ ballon (dribble)
        for (let i = 0; i < this.players.length; i++) for (let j = i + 1; j < this.players.length; j++) {
            const a = this.players[i], c = this.players[j], dx = c.x - a.x, dy = c.y - a.y, d = Math.hypot(dx, dy);
            if (d > 0 && d < PR * 2) { const k = (PR * 2 - d) / 2 / d; a.x -= dx * k; a.y -= dy * k; c.x += dx * k; c.y += dy * k; }
        }
        for (const p of this.players) {
            const dx = b.x - p.x, dy = b.y - p.y, d = Math.hypot(dx, dy);
            if (d < PR + BR && d > 0) {
                const nx = dx / d, ny = dy / d, vn = (b.vx - p.vx) * nx + (b.vy - p.vy) * ny;
                b.x = p.x + nx * (PR + BR); b.y = p.y + ny * (PR + BR);
                if (vn < 0) { b.vx -= 1.55 * vn * nx; b.vy -= 1.55 * vn * ny; }
                b.vx += p.vx * 0.22; b.vy += p.vy * 0.22;
            }
        }
        // ballon
        const f = Math.pow(0.46, dt);
        b.x += b.vx * dt; b.y += b.vy * dt; b.vx *= f; b.vy *= f;
        const inMouth = b.y > GY1 + 4 && b.y < GY2 - 4;
        if (b.y < BR) { b.y = BR; b.vy = Math.abs(b.vy) * 0.8; } else if (b.y > PH - BR) { b.y = PH - BR; b.vy = -Math.abs(b.vy) * 0.8; }
        if (this.state === 'play') {
            if (b.x < -BR && inMouth) this.goal(1); else if (b.x > PW + BR && inMouth) this.goal(0);
        }
        if (this.state !== 'goal') {
            if (b.x < BR && !inMouth) { b.x = BR; b.vx = Math.abs(b.vx) * 0.8; } else if (b.x > PW - BR && !inMouth) { b.x = PW - BR; b.vx = -Math.abs(b.vx) * 0.8; }
        } else {   // le ballon reste dans le filet
            if (b.x < -GD + BR) { b.x = -GD + BR; b.vx = 0; } else if (b.x > PW + GD - BR) { b.x = PW + GD - BR; b.vx = 0; }
            b.y = clamp(b.y, GY1 + BR, GY2 - BR);
        }
    }

    goal(team) {
        this.score[team]++; this.state = 'goal'; this.stateT = 2.4; this.lastGoal = team; this.events.push('goal');
    }

    kick(p, power, aim) {
        if (p.kickCd > 0) return false;
        const b = this.ball, d = Math.hypot(b.x - p.x, b.y - p.y);
        if (d > PR + BR + 16) return false;
        let ax = aim ? aim.x : p.fx, ay = aim ? aim.y : p.fy; const m = Math.hypot(ax, ay) || 1; ax /= m; ay /= m;
        const pw = 250 + 480 * clamp(power, 0.15, 1);
        b.vx = ax * pw + p.vx * 0.25; b.vy = ay * pw + p.vy * 0.25;
        p.kickCd = 0.32; this.events.push('kick');
        return true;
    }

    /** Comportement de l'ordinateur pour un joueur : renvoie { x, y, sp, shoot, aim }. */
    ai(p, t) {
        const b = this.ball, dir = t === 0 ? 1 : -1, goalX = t === 0 ? PW : 0, ownX = t === 0 ? 0 : PW;
        const go = (tx, ty, sp = 0, slow = 24) => { const dx = tx - p.x, dy = ty - p.y, d = Math.hypot(dx, dy); if (d < 3) return { x: 0, y: 0, sp }; const k = Math.min(1, d / slow); return { x: dx / d * k, y: dy / d * k, sp }; };
        if (p.gk) {
            // gardien : suit le ballon sur sa ligne, sort et dégage quand il arrive
            const gx = t === 0 ? 46 : PW - 46, ty = clamp(b.y * 0.8 + PH * 0.1, GY1 + 14, GY2 - 14);
            const dball = Math.hypot(b.x - p.x, b.y - p.y);
            if (dball < 120 && Math.abs(b.x - ownX) < 190) {
                const r = go(b.x, b.y, 1);
                if (dball < PR + BR + 10) { r.shoot = 0.7; r.aim = { x: dir, y: (p.y < PH / 2 ? 0.6 : -0.6) }; }
                return r;
            }
            return go(gx, ty, 0, 14);
        }
        const field = this.team(t).filter((q) => !q.gk);
        const humanActive = this.aiTeams.includes(t) ? -1 : this.active[t];
        const free = field.filter((q) => q.idx !== humanActive);
        const chaser = free.reduce((a, q) => (Math.hypot(q.x - b.x, q.y - b.y) < Math.hypot(a.x - b.x, a.y - b.y) ? q : a), free[0] || p);
        if (chaser === p) {
            const dist = Math.hypot(b.x - p.x, b.y - p.y);
            const nearGoal = Math.abs(goalX - p.x);
            if (dist < PR + BR + 14) {
                // au ballon : tirer si on est assez près du but, sinon conduire vers le but adverse
                const ty = (p.y < PH / 2 ? GY2 - 26 : GY1 + 26), ax = goalX - b.x, ay = ty - b.y;
                const keeper = this.team(1 - t)[0], aimY = Math.abs(keeper.y - GY1 - 20) > Math.abs(keeper.y - GY2 + 20) ? GY1 + 26 : GY2 - 26;
                if (nearGoal < 330 && this.clock % 1 < 0.9) return { x: Math.sign(ax) * 0.3, y: 0, sp: 1, shoot: 0.9 * this.skill + 0.1, aim: { x: ax, y: aimY - b.y + (Math.random() - 0.5) * 38 * (1.1 - this.skill) } };
                const r = go(goalX, PH / 2 + (p.y - PH / 2) * 0.4, 1); return r;
            }
            // vers le ballon (légèrement devant)
            return go(b.x + b.vx * 0.18, b.y + b.vy * 0.18, dist > 120 ? 1 : 0, 10);
        }
        // coéquipier : se place entre le ballon et son but, ou en soutien devant quand on attaque
        const attacking = (b.x - PW / 2) * dir > -60;
        const tx = clamp(attacking ? b.x + dir * 150 : b.x - dir * 120, 80, PW - 80), ty = p.home.y + (b.y - PH / 2) * 0.35;
        return go(tx, ty, 0, 30);
    }
}

/* ───────────────────────────── Jeu complet (rendu, commandes, réseau) ───────────────────────────── */
export function startFootball(o) {
    const { canvas } = o, c = canvas.getContext('2d'), net = o.net || null;
    const isGuest = !!net && !net.isHost, myTeam = isGuest ? 1 : 0;
    const sim = new FootSim({ minutes: o.minutes || 3, skill: DIFF[o.difficulty] || DIFF.normal, aiTeams: net ? [] : [1] });
    const pad = new Pad(canvas, { stick: true });
    pad.bind('sprint', ['ShiftLeft', 'ShiftRight']); pad.bind('shoot', ['Space', 'KeyX']); pad.bind('switch', ['KeyE', 'KeyQ', 'Tab']);
    pad.bind('left', ['ArrowLeft', 'KeyA']); pad.bind('right', ['ArrowRight', 'KeyD']); pad.bind('up', ['ArrowUp', 'KeyW', 'KeyZ']); pad.bind('down', ['ArrowDown', 'KeyS']);

    let raf = 0, done = false, last = performance.now(), sendT = 0, readyT = 0, started = !net, remoteInput = { dx: 0, dy: 0, sprint: 0, shoot: 0, sw: 0 }, ended = false, snap = null, disp = null;
    let state = net ? 'wait' : 'play', flash = 0, flashTxt = '', evq = [], lastSum = 0, endedSeen = false;

    // ─── Réseau ──────────────────────────────────────────────────────────────
    if (net) {
        if (net.isHost) {
            net.on('inp', (d) => { remoteInput = { dx: d.dx || 0, dy: d.dy || 0, sprint: d.sp ? 1 : 0, shoot: remoteInput.shoot || 0, sw: remoteInput.sw || 0 }; if (d.sh) remoteInput.shoot = d.sh; if (d.sw) remoteInput.sw = 1; });
            net.on('ready', () => { net.send('go', {}); started = true; state = 'play'; });
        } else {
            net.on('go', () => { started = true; state = 'play'; });
            net.on('snap', (d) => { snap = d; if (!disp) disp = JSON.parse(JSON.stringify(d)); });
        }
    }

    function encode() {
        const r = (v) => Math.round(v * 10) / 10;
        return { t: r(sim.time), s: sim.score, st: sim.state, sT: r(sim.stateT), ac: sim.active, lg: sim.lastGoal,
            b: [r(sim.ball.x), r(sim.ball.y), r(sim.ball.vx), r(sim.ball.vy)], p: sim.players.map((p) => [r(p.x), r(p.y), r(p.fx), r(p.fy)]), ev: evq.slice(0, 8) };
    }

    // ─── Commandes locales ───────────────────────────────────────────────────
    let charge = 0, flip = false, rot = 0;
    function readInput() {
        const v = pad.vector();
        let sx = v.x + ((pad.down('right') ? 1 : 0) - (pad.down('left') ? 1 : 0)), sy = v.y + ((pad.down('down') ? 1 : 0) - (pad.down('up') ? 1 : 0));
        // repère écran → repère terrain (le terrain peut être tourné : écran vertical, ou vue de l'invité)
        const cs = Math.cos(-rot), sn = Math.sin(-rot);
        let dx = sx * cs - sy * sn, dy = sx * sn + sy * cs;
        const m = Math.hypot(dx, dy); if (m > 1) { dx /= m; dy /= m; }
        const sw = pad.pressed('switch');
        // tir : on maintient pour charger, on relâche pour tirer (un simple appui = tir moyen)
        const rel = pad.released('shoot');
        let shoot = 0;
        if (rel != null) shoot = clamp(0.3 + rel / 700, 0.3, 1);
        return { dx, dy, sprint: pad.down('sprint') ? 1 : 0, shoot, sw: sw ? 1 : 0 };
    }

    // ─── Boucle ──────────────────────────────────────────────────────────────
    let acc = 0;
    function frame(now) {
        if (done) return;
        const dt = Math.min(0.05, (now - last) / 1000); last = now;
        const mine = readInput();
        if (net && isGuest) {
            // invité : n'envoie que ses commandes, reçoit l'image du match
            if (mine.shoot) { net.send('inp', { dx: +mine.dx.toFixed(2), dy: +mine.dy.toFixed(2), sp: mine.sprint, sh: mine.shoot }); }
            else if (mine.sw) net.send('inp', { dx: +mine.dx.toFixed(2), dy: +mine.dy.toFixed(2), sp: mine.sprint, sw: 1 });
            if (now - sendT > 66) { sendT = now; net.send('inp', { dx: +mine.dx.toFixed(2), dy: +mine.dy.toFixed(2), sp: mine.sprint }); }
            if (!started && now - readyT > 900) { readyT = now; net.send('ready', {}); }
            if (snap && disp) applySnap(dt);
        } else {
            if (state === 'play' || !net) {
                acc += dt; let n = 0;
                const inputs = [mine, null];
                if (net) { inputs[1] = remoteInput; }
                while (acc >= 1 / 60 && n++ < 6) {
                    sim.step(1 / 60, inputs); acc -= 1 / 60;
                    inputs[0] = { ...inputs[0], shoot: 0, sw: 0 };
                    if (net) { remoteInput.shoot = 0; remoteInput.sw = 0; inputs[1] = remoteInput; }
                    for (const ev of sim.events) { onEvent(ev); evq.push(ev); }
                }
                if (net && now - sendT > 66) { sendT = now; net.send('snap', encode()); evq = []; }
            }
        }
        render();
        raf = requestAnimationFrame(frame);
    }

    function onEvent(ev) {
        if (ev === 'goal') { beep(660, 0.12, 'triangle'); setTimeout(() => beep(880, 0.3, 'triangle'), 130); flash = 2.2; flashTxt = 'BUT !'; }
        else if (ev === 'kick') beep(200, 0.06, 'square', 0.04);
        else if (ev === 'end') finishMatch();
    }

    function applySnap(dt) {
        const k = Math.min(1, dt * 14);
        disp.b[0] += (snap.b[0] - disp.b[0]) * k; disp.b[1] += (snap.b[1] - disp.b[1]) * k;
        snap.p.forEach((p, i) => { const d = disp.p[i]; d[0] += (p[0] - d[0]) * k; d[1] += (p[1] - d[1]) * k; d[2] = p[2]; d[3] = p[3]; });
        for (const ev of snap.ev || []) if (ev === 'kick') onEvent('kick');
        snap.ev = [];
        const sum = snap.s[0] + snap.s[1];
        if (sum !== lastSum) { lastSum = sum; onEvent('goal'); }
        disp.s = snap.s; disp.t = snap.t; disp.st = snap.st; disp.ac = snap.ac; disp.lg = snap.lg; disp.sT = snap.sT;
        if (snap.st === 'ended' && !endedSeen) { endedSeen = true; sim.time = 0; sim.score = snap.s.slice(); sim.state = 'ended'; onEvent('end'); }
    }

    function finishMatch() {
        if (ended) return; ended = true;
        const s = isGuest && disp ? disp.s : sim.score, mineFor = s[myTeam], against = s[1 - myTeam];
        o.onFinish && o.onFinish({ goals_for: mineFor, goals_against: against, won: mineFor > against, draw: mineFor === against });
    }

    // ─── Dessin ──────────────────────────────────────────────────────────────
    function view() {
        const f = isGuest && disp ? disp : null;
        return {
            ball: f ? { x: f.b[0], y: f.b[1] } : sim.ball,
            players: sim.players.map((p, i) => f ? { ...p, x: f.p[i][0], y: f.p[i][1], fx: f.p[i][2], fy: f.p[i][3] } : p),
            score: f ? f.s : sim.score, time: f ? f.t : sim.time, st: f ? f.st : sim.state, active: f ? f.ac : sim.active, stT: f ? f.sT : sim.stateT, lg: f ? f.lg : sim.lastGoal,
        };
    }

    function render() {
        const { w, h, dpr } = fit(canvas);
        c.setTransform(dpr, 0, 0, dpr, 0, 0);
        c.fillStyle = '#14532d'; c.fillRect(0, 0, w, h);
        const portrait = h > w;
        rot = (portrait ? -Math.PI / 2 : 0) + (isGuest ? Math.PI : 0);
        const vw = portrait ? PH + 2 * GD + 40 : PW + 2 * GD + 40, vh = portrait ? PW + 2 * GD + 40 : PH + 2 * GD + 40;
        const top = portrait ? 70 : 62, bot = portrait ? 150 : 20;
        const sc = Math.min(w / vw, (h - top - bot) / vh);
        const V = view();
        c.save(); c.translate(w / 2, top + (h - top - bot) / 2); c.scale(sc, sc); c.rotate(rot); c.translate(-PW / 2, -PH / 2);
        // pelouse
        for (let i = 0; i < 10; i++) { c.fillStyle = i % 2 ? '#2f8f46' : '#34a04e'; c.fillRect(i * PW / 10, 0, PW / 10, PH); }
        c.strokeStyle = 'rgba(255,255,255,.85)'; c.lineWidth = 4;
        c.strokeRect(2, 2, PW - 4, PH - 4);
        c.beginPath(); c.moveTo(PW / 2, 0); c.lineTo(PW / 2, PH); c.stroke();
        c.beginPath(); c.arc(PW / 2, PH / 2, 70, 0, 7); c.stroke();
        c.strokeRect(2, PH / 2 - 150, 130, 300); c.strokeRect(PW - 132, PH / 2 - 150, 130, 300);
        c.strokeRect(2, PH / 2 - 70, 50, 140); c.strokeRect(PW - 52, PH / 2 - 70, 50, 140);
        // buts
        for (const side of [0, 1]) {
            const x = side ? PW : -GD; c.fillStyle = 'rgba(255,255,255,.18)'; c.fillRect(x, GY1, GD, GW);
            c.strokeStyle = '#fff'; c.lineWidth = 6; c.strokeRect(x, GY1, GD, GW);
            c.strokeStyle = 'rgba(255,255,255,.3)'; c.lineWidth = 1;
            for (let k = 1; k < 6; k++) { c.beginPath(); c.moveTo(x, GY1 + k * GW / 6); c.lineTo(x + GD, GY1 + k * GW / 6); c.stroke(); }
        }
        // joueurs
        const colors = [['#ef4444', '#fecaca'], ['#3b82f6', '#bfdbfe']];
        const order = V.players.slice().sort((a, b) => a.y - b.y);
        for (const p of order) {
            const [col, light] = colors[p.team], human = !p.gk && V.active[p.team] === p.idx && (p.team === myTeam || net);
            c.fillStyle = 'rgba(0,0,0,.25)'; c.beginPath(); c.ellipse(p.x + 3, p.y + 5, PR, PR * 0.7, 0, 0, 7); c.fill();
            if (human) { c.strokeStyle = p.team === myTeam ? '#fde047' : 'rgba(255,255,255,.6)'; c.lineWidth = 4; c.beginPath(); c.arc(p.x, p.y, PR + 6, 0, 7); c.stroke(); }
            c.fillStyle = p.gk ? '#facc15' : col; c.beginPath(); c.arc(p.x, p.y, PR, 0, 7); c.fill();
            c.fillStyle = p.gk ? '#a16207' : light; c.beginPath(); c.arc(p.x + p.fx * 5, p.y + p.fy * 5, 7, 0, 7); c.fill();   // tête, orientée vers l'avant
        }
        // ballon
        c.fillStyle = 'rgba(0,0,0,.3)'; c.beginPath(); c.ellipse(V.ball.x + 3, V.ball.y + 4, BR, BR * 0.7, 0, 0, 7); c.fill();
        c.fillStyle = '#fff'; c.beginPath(); c.arc(V.ball.x, V.ball.y, BR, 0, 7); c.fill();
        c.strokeStyle = '#111'; c.lineWidth = 2; c.beginPath(); c.arc(V.ball.x, V.ball.y, BR, 0, 7); c.stroke();
        c.fillStyle = '#111'; c.beginPath(); c.arc(V.ball.x, V.ball.y, 3.2, 0, 7); c.fill();
        c.restore();

        // tableau d'affichage
        const mm = String(Math.floor(V.time / 60)).padStart(2, '0'), ss = String(Math.floor(V.time % 60)).padStart(2, '0');
        c.fillStyle = 'rgba(0,0,0,.6)'; c.beginPath(); c.roundRect(w / 2 - 110, 8, 220, 46, 14); c.fill();
        c.textAlign = 'center'; c.fillStyle = '#fff'; c.font = 'bold 28px sans-serif'; c.textBaseline = 'alphabetic';
        const sL = isGuest ? V.score[1] : V.score[0], sR = isGuest ? V.score[0] : V.score[1];
        c.fillStyle = isGuest ? '#93c5fd' : '#fca5a5'; c.fillText(String(sL), w / 2 - 70, 42);
        c.fillStyle = isGuest ? '#fca5a5' : '#93c5fd'; c.fillText(String(sR), w / 2 + 70, 42);
        c.fillStyle = '#fff'; c.font = 'bold 20px sans-serif'; c.fillText(`${mm}:${ss}`, w / 2, 40);
        c.font = '600 12px sans-serif'; c.fillStyle = 'rgba(255,255,255,.8)';
        c.textAlign = 'left'; c.fillText(o.myName || 'Moi', w / 2 - 108, 66); c.textAlign = 'right'; c.fillText(net ? (o.opName || 'Ami') : 'Ordinateur', w / 2 + 108, 66);

        c.textAlign = 'center';
        if (state === 'wait') banner(trad('En attente de ton ami…'), '');
        else if (V.st === 'count') banner('Coup d\'envoi !', 'Prépare-toi');
        if (V.st === 'goal') banner('⚽ BUT !', `${V.score[0]} - ${V.score[1]}`);
        if (V.st === 'ended') {
            const m = V.score[myTeam], t = V.score[1 - myTeam];
            banner(m > t ? '🏆 Victoire !' : m === t ? '🤝 Match nul' : 'Défaite', `${m} - ${t}`);
        }

        // boutons
        const b = Math.max(34, Math.min(48, Math.min(w, h) * 0.1)), m2 = 14;
        pad.setButtons([
            { id: 'shoot', x: w - m2 - b * 1.2, y: h - m2 - b * 1.4, r: b * 1.2, label: '⚽', sub: 'TIR', color: '#fbbf24' },
            { id: 'sprint', x: w - m2 - b * 3.6, y: h - m2 - b * 0.9, r: b * 0.8, label: '⚡', sub: 'Sprint', color: '#60a5fa' },
            { id: 'switch', x: w - m2 - b * 0.9, y: h - m2 - b * 3.6, r: b * 0.75, label: '⇄', sub: 'Joueur', color: '#e5e7eb' },
        ]);
        pad.draw(c);
        if (!pad.stick.on && 'ontouchstart' in window) { c.fillStyle = 'rgba(255,255,255,.35)'; c.font = '600 13px sans-serif'; c.textAlign = 'left'; c.fillText(trad('Glisse le doigt ici pour courir'), 20, h - 30); }
    }

    function banner(a, b) {
        const { width: w, height: h } = { width: canvas.getBoundingClientRect().width, height: canvas.getBoundingClientRect().height };
        c.fillStyle = 'rgba(0,0,0,.62)'; c.beginPath(); c.roundRect(w / 2 - 170, h * 0.3, 340, b ? 100 : 70, 16); c.fill();
        c.fillStyle = '#fff'; c.font = 'bold 30px sans-serif'; c.textAlign = 'center'; c.fillText(a, w / 2, h * 0.3 + 44);
        if (b) { c.font = '600 18px sans-serif'; c.fillText(b, w / 2, h * 0.3 + 76); }
    }

    raf = requestAnimationFrame(frame);
    window.__game = { sim, pad, state: () => ({ score: sim.score.slice(), time: sim.time, st: sim.state, ball: { ...sim.ball }, active: sim.active.slice(), guest: isGuest, p: sim.players.map((p) => ({ x: p.x, y: p.y })) }), snap: () => disp };

    return { destroy() { done = true; cancelAnimationFrame(raf); pad.destroy(); } };
}
