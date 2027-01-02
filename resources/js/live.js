/**
 * Page d'un live « façon TikTok » : plein écran vertical, cœurs, cadeaux animés (combos, plein écran), objectif,
 * duels, message épinglé, mode lent, modération, glisser pour changer de live, studio de l'hôte (filtres, caméra).
 */
import { floatHeart, heartBurst, emojiBurst, confetti } from './live-fx.js';
import { LiveRecorder, recorderSupported } from './live-recorder.js';
import { LiveCompositor, LiveMixer } from './live-compositor.js';
import { FILTERS, PUBLISH_VIDEO, publishOptions, cameraPipelineSupported, filtersSupported, FilteredCamera, videoSnapshot, keepAlight } from './live-camera.js';
import { micCapture, SoundDesk, MicVolume } from './live-sound';
import { LiveMedia, mediaKind } from './live-media';
import { liveLink, watchReception, COUPURE } from './live-link';
import { lienMixin } from './live-lien.js';
import { ecranMixin, ecranNavigateur } from './live-ecran.js';

const REACTION_EMOJI = { like: '👍', love: '❤️', haha: '😂', wow: '😮', sad: '😢', angry: '😡' };

/**
 * Disposition commune (hôte, invités, visiteurs). Un cadre n'est dessiné que pour une personne réellement montée sur scène :
 * aucune place vide. Disposition n°1 (par défaut) : la personne en vedette (l'animateur au départ) occupe la moitié haute,
 * les autres se partagent le bas, en lignes qui remplissent toute la largeur. Les 8 premières personnes s'affichent, les
 * suivantes sous « Voir plus » (alors le bas défile). L'animateur met quelqu'un en vedette d'un toucher ; lui et ses
 * modérateurs ont un bouton « ⋯ » sur chaque cadre (couper micro / caméra, retirer…).
 * Renvoie { total, hidden, canExpand } : personnes sur la scène et personnes repliées.
 */
export const SQUARES_VISIBLE = 8;
export function arrangeStage(stage, { roster = [], hostId, layout = 'auto', focus = null, connected = true, showAll = false, manage = null, battleIds = null }) {
    const none = { total: 0, hidden: 0, canExpand: false };
    if (!stage) return none;
    const real = new Set([...stage.querySelectorAll('.lk-tile:not(.lk-ph)')].map(t => t.dataset.identity));
    // Quelqu'un qui vient d'accepter a tout de suite son cadre (photo), avant même que son image n'arrive.
    // Une simple invitation sans réponse ne dessine rien.
    const wanted = new Map(connected && real.size ? roster.filter(r => r.id !== hostId && r.status === 'joined').map(r => ['u' + r.id, r]) : []);
    stage.querySelectorAll('.lk-ph').forEach(t => { if (real.has(t.dataset.identity) || !wanted.has(t.dataset.identity)) t.remove(); });
    wanted.forEach((r, id) => {
        if (real.has(id) || stage.querySelector(`.lk-ph[data-identity="${id}"]`)) return;
        const t = document.createElement('div'); t.className = 'lk-tile lk-ph lk-novideo'; t.dataset.identity = id; t.dataset.ph = ''; t.dataset.name = r.name;
        const av = document.createElement('div'); av.className = 'lk-avatar';
        if (r.avatar) { const img = document.createElement('img'); img.src = r.avatar; img.alt = ''; av.appendChild(img); } else av.textContent = (r.name || '?').trim().charAt(0).toUpperCase();
        const label = document.createElement('span'); label.className = 'lk-label'; label.textContent = r.name;
        const st = document.createElement('span'); st.className = 'lk-ph-state'; st.textContent = trad('Connexion…');
        t.append(av, label, st); stage.appendChild(t);
    });

    // Bouton « ⋯ » de gestion sur chaque cadre d'une autre personne (hôte et modérateurs seulement)
    stage.querySelectorAll('.lk-tile:not(.lk-ph)').forEach(t => {
        const id = Number(String(t.dataset.identity).replace(/^u/, ''));
        const ok = manage && id && id !== manage.selfId && id !== hostId;
        let b = t.querySelector(':scope > .lk-more');
        if (ok && !b) {
            b = document.createElement('button'); b.type = 'button'; b.className = 'lk-more'; b.setAttribute('data-no-tap', ''); b.setAttribute('aria-label', 'Gérer ' + (t.dataset.name || 'ce participant')); b.textContent = '⋯';
            ['pointerdown', 'pointerup', 'touchstart'].forEach(ev => b.addEventListener(ev, (e) => e.stopPropagation()));
            b.addEventListener('click', (e) => { e.stopPropagation(); e.preventDefault(); manage.onMenu(t.dataset.identity, t.dataset.name || ''); });
            t.appendChild(b);
        } else if (!ok && b) b.remove();
    });

    const tiles = [...stage.querySelectorAll('.lk-tile')];
    if (!tiles.length) return none;
    // Match en cours : seuls les participants sont à l'écran (côte à côte à 2, en carré à 4)
    tiles.forEach(t => t.classList.remove('lk-camp-0', 'lk-camp-1', 'lk-camp-2', 'lk-camp-3'));
    if (battleIds) {
        stage.removeAttribute('data-sq'); stage.removeAttribute('data-all'); stage.style.removeProperty('--sc');
        let camps = 0;
        tiles.forEach(t => {
            const rang = battleIds.findIndex(id => 'u' + id === t.dataset.identity);
            t.classList.remove('lk-focus', 'lk-big');
            t.classList.toggle('lk-extra', rang < 0);
            if (rang >= 0) { t.classList.add('lk-camp-' + rang); t.style.order = String(rang); camps++; }
        });
        return { total: camps, hidden: 0, canExpand: false };
    }
    const idx = (t) => { const i = roster.findIndex(r => 'u' + r.id === t.dataset.identity); return i < 0 ? 500 : i; };
    const ranked = tiles.map(t => ({ t, i: idx(t) })).sort((a, b) => a.i - b.i);
    const wantFocus = 'u' + (focus || roster[0]?.id || hostId);
    const first = ranked.find(x => x.t.dataset.identity === wantFocus)?.t || ranked.find(x => x.t.dataset.identity === 'u' + hostId)?.t || ranked[0].t;

    const total = tiles.length;
    const floatMax = 4;
    // « Flottant » : la vedette plein écran + 3 petites fenêtres ; « Voir plus » montre alors tout le monde en cadres
    const floatMode = layout === 'float' && !showAll;
    const soloMode = layout === 'solo';   // l'hôte (ou la vedette) seul en plein écran
    const sq = total > 1 && !floatMode && !soloMode;
    const shown = showAll ? total : Math.min(total, SQUARES_VISIBLE);
    const eff = layout === 'float' ? 'grid' : layout === 'auto' ? 'stage' : layout;
    if (sq) {
        stage.setAttribute('data-sq', eff);
        if (eff === 'stage') {
            const n = shown - 1;   // les personnes sous la vedette
            const cols = n <= 3 ? n : n === 4 ? 2 : n <= 6 ? 3 : 4;
            stage.style.setProperty('--sc', String(cols));
            stage.style.setProperty('--sr', String(Math.min(2, Math.ceil(n / cols))));
        } else stage.style.setProperty('--sc', String(eff === 'grid' ? (shown <= 4 ? 2 : shown <= 6 ? 3 : 4) : 4));
    } else { stage.removeAttribute('data-sq'); stage.style.removeProperty('--sc'); }
    stage.toggleAttribute('data-all', !!showAll && total > SQUARES_VISIBLE);
    const others = Math.max(0, total - 1);
    const oc = layout === 'side' ? Math.max(1, Math.ceil(others / 6)) : Math.max(1, Math.min(5, others));
    stage.style.setProperty('--oc', String(oc));
    stage.style.setProperty('--orows', String(Math.max(1, Math.ceil(others / oc))));
    let k = 0, rang = 0;
    ranked.forEach(({ t }, pos) => {
        const f = t === first;
        // La vedette est toujours affichée ; les autres dans l'ordre choisi, jusqu'à la limite
        const visible = f || (++rang < shown);
        t.classList.toggle('lk-focus', f);
        t.classList.toggle('lk-extra', soloMode ? !f : (floatMode ? !(f || rang < floatMax) : !visible));
        t.classList.toggle('lk-big', sq && ((eff === 'split' && pos < 2) || (eff === 'spotlight' && f) || (eff === 'side' && f)));
        t.style.order = f ? '0' : String(1 + k);
        if (f) t.style.removeProperty('--k'); else t.style.setProperty('--k', String(k++));
    });
    return { total, hidden: floatMode ? Math.max(0, total - floatMax) : Math.max(0, total - shown), canExpand: total > SQUARES_VISIBLE || (layout === 'float' && total > floatMax) };
}

export function registerLive(Alpine, { postJson, lkOpen, lkErrorMessage }) {
    const api = async (url, method = 'GET', body = null) => {
        const r = await fetch(url, {
            method, credentials: 'same-origin',
            headers: { Accept: 'application/json', 'X-CSRF-TOKEN': window.csrfToken, ...(window.Echo?.socketId?.() ? { 'X-Socket-ID': window.Echo.socketId() } : {}), ...(body ? { 'Content-Type': 'application/json' } : {}) },
            body: body ? JSON.stringify(body) : null,
        });
        const data = await r.json().catch(() => ({}));
        return { ok: r.ok, status: r.status, data };
    };

    Alpine.data('liveRoom', (cfg) => ({
        // ── état de base ─────────────────────────────────────────────
        id: cfg.id, isHost: cfg.isHost, status: cfg.status, ready: cfg.ready, hostId: cfg.hostId, hostName: cfg.hostName,
        authId: Number(window.authUserId || 0), role: cfg.isHost ? 'host' : 'viewer',
        invite: cfg.invite, guests: cfg.guests || [], canModerate: cfg.canModerate, following: cfg.following,
        room: null, connection: 'idle', tiles: 0, audioBlocked: false, micOn: true, camOn: true, error: '', mediaProblem: '',
        recovering: false, elsewhere: false, _veille: 0, _relance: null, _link: null, _leaving: false, _off: { mic: false, cam: false },
        // ── temps réel ───────────────────────────────────────────────
        viewers: 0, likes: 0, favorites: 0, commentsCount: 0, isFavorite: !!cfg.favorite, giftsTotal: 0, goal: null, pinned: null, topGifters: [], battle: null, battleAt: 0, now: Date.now(),
        slowMode: 0, allowComments: true, allowReactions: true, muted: false, slowUntil: 0,
        layout: 'auto', layoutFocus: null, railOpen: false, stage: [], slotN: 0, hiddenN: 0, showAll: false, myLocks: { mic: false, cam: false }, pickSlot: null, slotBusy: false, folded: false, tileMenu: null, modIds: [], camBusy: false, micBusy: false, allowJoinRequests: true, invitables: [], invQuery: '', invLoading: false, _invT: null, reqBusy: false, invPicked: [], invSending: false,
        // ── chat ─────────────────────────────────────────────────────
        messages: [], chatInput: '', modTarget: null, uiHidden: false,
        // ── boutique en direct (article du Marketplace mis en avant par l'hôte) ──
        product: null, sellable: [], sellableLoaded: false, productBusy: false, productHidden: false,
        // ── cadeaux ──────────────────────────────────────────────────
        gifts: cfg.gifts || {}, balance: cfg.balance || 0, dotation: cfg.dotation || 0, panel: null, selGift: null, qty: 1, giftTo: 'host', sending: false, audience: [], audienceQuery: '', watchQuery: '', giftToUser: null, spectateurs: null, _suiviSpectateurs: null,
        cards: [], big: null, bigQueue: [], lastGift: null, comboLeft: 0, fanLevel: cfg.fanLevel || 0,
        // ── cœurs ────────────────────────────────────────────────────
        pendingLikes: 0, _likeTimer: null, _lastTap: 0, _hold: null, _burstTimer: null, _holdTimer: null, _suppressClick: false,
        // ── hôte ─────────────────────────────────────────────────────
        summary: null, ended: false, filterKey: 'none', filters: FILTERS, filtersOk: filtersSupported(), facing: 'user', camPipeline: cameraPipelineSupported(),
        mirror: true, zoom: 1, zoomOpen: false, zoomFlash: false, flipping: false, _pinch: null, dual: false, dualBusy: false, canDual: false,
        recState: 'off', recWanted: !!cfg.record, recToggling: false, recorder: null, recMode: 'solo', _recBusy: false, _soloSince: 0, _remoteAudio: new Map(), _mixOk: true, _mixWarned: false,
        media: null, studio: { visual: null, audio: null }, mediaAudible: false, voiceOver: false, _mediaPub: null, _micCut: false, _recMedia: false, _sync: null,
        micMode: localStorage.getItem('lv_mic_mode') === 'voix' ? 'voix' : 'tout', micVolume: 1, monitorOn: true, levels: { mic: 0, studio: 0 },
        _desk: null, _gain: null, _micSig: null, _micChain: null, _meter: null, _recStale: false, _recMix: false,
        cam: null, camTrack: null, countdown: 0, settingsForm: { goal_label: '', goal_amount: '', slow: 0 }, battleForm: { opponents: [], duration: 120, repeat: true }, comboTotal: 0, giftSide: null,
        // ── lien diffusé (YouTube, Facebook, vidéo, page…) : voir live-lien.js ──
        ...lienMixin(api),
        // ── partage d'écran : voir live-ecran.js ──
        ...ecranMixin(api),
        // ── navigation ───────────────────────────────────────────────
        navLock: false, touch: null,

        // ═════════════════════ cycle de vie ═════════════════════
        async init() {
            this.messages = (cfg.recent || []).map(m => ({ ...m, kind: 'msg', key: 'm' + m.id }));
            this.applySnapshot(cfg.snapshot);
            this.settingsForm = { goal_label: this.goal?.label || '', goal_amount: this.goal?.amount || '', slow: this.slowMode };
            this.listen();
            this.$nextTick(() => this.scrollChat());

            this._poll = setInterval(() => { if (!document.hidden && this.status === 'live') this.refresh(); }, 10000);
            this._tick = setInterval(() => {
                this.now = Date.now();
                if (this.comboLeft > 0) this.comboLeft--;
                if (++this._veille % 3 === 0) this.veillerSon();
                if (this.battle && this.battle.status === 'active' && this.battleLeft() <= 0 && !this._resolving) {
                    this._resolving = true; this.refresh().finally(() => setTimeout(() => { this._resolving = false; }, 3000));
                }
            }, 1000);
            this._link = window.noReactive(liveLink({
                isLive: () => this.status === 'live' && this.ready && !this._leaving && !this.elsewhere,
                isUp: () => this.connection === 'connecting' || (!!this.room && this.room.state !== 'disconnected'),
                reconnect: () => this.reconnect(),
                publisher: () => this.role !== 'viewer',
                heal: () => this.heal(),
                onState: (v) => { this.recovering = v; },
            }));
            // Invité ou spectateur connecté mais qui ne reçoit plus rien : on rejoint. Jamais l'animateur, ce serait couper tout le monde.
            this._watch = watchReception({
                room: () => (!this.isHost && this.status === 'live' ? this.room : null),
                onStall: () => { this.noteCut('fige'); this.reconnect(); },
            });
            window.addEventListener('pageshow', () => { this._leaving = false; });
            window.addEventListener('pagehide', () => {
                this._leaving = true;
                if (this.isHost) return;
                const fd = new FormData(); fd.append('_token', window.csrfToken);
                navigator.sendBeacon(`/live/${this.id}/leave`, fd);
            });
            window.addEventListener('keydown', (e) => {
                if (this.isHost || this.role === 'guest' || /input|textarea|select/i.test(e.target.tagName) || this.panel) return;
                if (e.key === 'ArrowDown') this.go('next'); else if (e.key === 'ArrowUp') this.go('prev');
            });
            if (this.status === 'live' && this.ready) await this.connect();
        },

        destroy() { this._watch?.(); this._link?.stop(); clearInterval(this._poll); clearInterval(this._tick); clearInterval(this._meter); this.lienFermer(); this.ecranArreter(); this.cam?.stop(); this.media?.close(); this._desk?.close(); },

        // ═════════════════════ état serveur ═════════════════════
        applySnapshot(s) {
            if (!s) return;
            this.viewers = s.viewers; this.likes = Math.max(this.likes, s.likes); this.giftsTotal = s.gifts_total; this.goal = s.goal;
            if (s.favorites !== undefined) this.favorites = s.favorites;
            if (s.comments !== undefined) this.commentsCount = Math.max(this.commentsCount, s.comments);
            this.pinned = s.pinned; this.topGifters = s.top_gifters || [];
            if (s.product !== undefined) this.product = s.product;
            if (s.lien !== undefined) this.lienRecevoir(s.lien);
            if (s.me_guest !== undefined && !this.isHost) {
                if (s.me_guest === 'requested' || s.me_guest === 'invited') { if (this.invite?.status !== s.me_guest) this.invite = { status: s.me_guest }; }
                else if (s.me_guest === 'joined') this.joinStage();   // temps réel manqué : ma demande a été acceptée
                else if (!s.me_guest && this.invite && ['requested', 'invited'].includes(this.invite.status)) this.invite = null;
            }
            if (Array.isArray(s.guests) && this.canModerate) this.guests = s.guests;
            if (Array.isArray(s.moderator_ids)) this.modIds = s.moderator_ids;
            if (s.me_locks !== undefined) this.myLocks = s.me_locks || { mic: false, cam: false };
            this.setLayout_(s); this.setBattle(s.battle); this.slowMode = s.slow_mode; this.allowComments = s.allow_comments; this.allowReactions = s.allow_reactions; this.muted = s.muted;
            if (s.status === 'ended' && this.status !== 'ended') this.onEnded();
        },
        /** Disposition de l'écran (choisie par l'hôte) : reçue au chargement, à chaque réglage et à chaque rafraîchissement. */
        setLayout_(d) {
            if (d.layout !== undefined) this.layout = d.layout || 'auto';
            if (d.layout_focus !== undefined) this.layoutFocus = d.layout_focus || null;
            if (Array.isArray(d.stage)) { const me = d.stage.find(p => p.id === this.authId); if (me?.locks) this.myLocks = me.locks; this.stage = d.stage; if (this.pickSlot !== null && !this.stage[this.pickSlot]) this.pickSlot = null; }
            if (d.allow_join_requests !== undefined) this.allowJoinRequests = !!d.allow_join_requests;
            this.$nextTick(() => this.applyLayout());
        },
        get effLayout() { return this.battle && this.battle.status === 'active' ? 'auto' : this.layout; },
        /** Colonnes de la grille « Auto » / « Grille » : jusqu'à 20 caméras, 5 par ligne dès 16. */
        get gridCols() { return null; },   // les colonnes sont gérées par les carrés (arrangeStage)
        toggleFold() { this.folded = !this.folded; this.$nextTick(() => this.applyLayout()); },
        /** Marque la tuile mise en vedette (l'hôte par défaut) et numérote les autres (incrustation). */
        applyLayout() {
            const stage = this.$refs.stage; if (!stage) return;
            const r = arrangeStage(stage, {
                roster: this.stage, hostId: this.hostId, layout: this.layout, focus: this.layoutFocus, connected: this.tiles > 0,
                battleIds: this.battle?.status === 'active' ? this.battleSides.map(c => c.id) : null,
                showAll: this.showAll, manage: this.isHost || this.canModerate ? { selfId: this.authId, onMenu: (identity, name) => this.openTileMenu(identity, name) } : null,
            });
            this.slotN = r.total; this.hiddenN = r.hidden;
            if (!r.hidden && this.showAll && !r.canExpand) this.showAll = false;
        },
        /** « Voir plus » : toutes les personnes de la scène, le bas défile. */
        toggleAll() {
            this.showAll = !this.showAll;
            this.$nextTick(() => { this.applyLayout(); if (!this.showAll && this.$refs.stage) this.$refs.stage.scrollTop = 0; });
        },
        /** L'œil : la liste des personnes qui regardent s'ouvre à droite ; un second toucher la referme. */
        async basculerSpectateurs() {
            if (this.spectateurs !== null) { this.spectateurs = null; clearInterval(this._suiviSpectateurs); return; }
            this.spectateurs = [];
            const charger = async () => {
                const { ok, data } = await api(`/live/${this.id}/audience`);
                if (this.spectateurs !== null && ok && Array.isArray(data)) this.spectateurs = data;
            };
            await charger();
            clearInterval(this._suiviSpectateurs);
            if (this.spectateurs !== null) this._suiviSpectateurs = setInterval(charger, 8000);
        },
        async inviterSpectateur(v) {
            if (!this.isHost && !this.canModerate) return;
            if (this.stage.some(p => p.id === v.id)) return;
            if (!window.confirm(trad('Inviter sur scène ?') + ' ' + v.name)) return;
            await this.inviteUser({ id: v.id, name: v.name });
        },
        lockOf(id, kind) { return !!this.stage.find(p => p.id === id)?.locks?.[kind]; },
        /** Bouton micro / caméra d'une ligne de la liste : coupe et verrouille, ou autorise de nouveau si c'est déjà coupé. */
        async quickMute(id, kind) {
            const allow = this.lockOf(id, kind);
            const { ok, data } = await postJson(`/live/${this.id}/guests/${id}/mute`, { kind, allow });
            if (!ok) { window.toast?.(data.message || trad('Action impossible'), 'error'); return; }
            const p = this.stage.find(x => x.id === id); if (p) p.locks = { ...(p.locks || {}), [kind]: !allow };
            window.toast?.(allow ? trad('Autorisé de nouveau') : (kind === 'mic' ? trad('Micro coupé et verrouillé') : trad('Caméra coupée et verrouillée')), 'success');
        },
        /** Coupe (ou autorise de nouveau) le micro / la caméra de tous les invités présents (hôte et modérateurs). */
        async muteAll(kind, allow = false) {
            const { ok, data } = await postJson(`/live/${this.id}/guests/mute-all`, { kind, allow });
            if (!ok) { window.toast?.(data.message || trad('Action impossible'), 'error'); return; }
            window.toast?.(data.count ? (allow ? `${kind === 'mic' ? 'Micros' : 'Caméras'} autorisés de nouveau` : `${kind === 'mic' ? 'Micros' : 'Caméras'} de ${data.count} invité(s) coupés`) : trad('Aucun invité à couper pour le moment.'), data.count ? 'success' : 'info');
        },
        /** Places de la scène (affichage de l'hôte) : toucher une place puis une autre les échange ; la première est la vedette. */
        async swapSlot(i) {
            if (this.slotBusy) return;
            if (this.pickSlot === null) { this.pickSlot = i; return; }
            const from = this.pickSlot; this.pickSlot = null;
            if (from === i || !this.stage[from] || !this.stage[i]) return;
            const next = [...this.stage]; [next[from], next[i]] = [next[i], next[from]];
            await this.saveSlots(next);
        },
        async makeLead(i) { if (i < 1 || this.slotBusy) return; const next = [...this.stage]; next.unshift(next.splice(i, 1)[0]); this.pickSlot = null; await this.saveSlots(next); },
        async saveSlots(list) {
            this.slotBusy = true;
            const before = this.stage, focusAvant = this.layoutFocus;
            this.stage = list; this.layoutFocus = list[0]?.id !== this.hostId ? list[0]?.id : null;   // à l'écran tout de suite, sans attendre le serveur
            this.$nextTick(() => this.applyLayout());
            try { const d = await window.act(`/live/${this.id}/slots`, 'PUT', { slots: list.map(p => p.id) }); this.applySnapshot(d); }
            catch { this.stage = before; this.layoutFocus = focusAvant; this.$nextTick(() => this.applyLayout()); window.toast?.(trad('Impossible de changer les places.'), 'error'); }
            this.slotBusy = false;
        },
        async refresh() { const { ok, data } = await api(`/live/${this.id}/snapshot${this.room && !this.isHost ? '?present=1' : ''}`); if (ok) this.applySnapshot(data); },

        setBattle(b) {
            // Le résultat affiché s'efface tout seul (minuterie ci-dessous) : un état sans match ne le coupe pas avant
            if (!b && this.battle?.status === 'ended') return;
            this.battle = b; this.battleAt = Date.now();
            this.$nextTick(() => this.applyLayout());
            // Une manche vient de finir (match arrêté, ou manche suivante en préparation) : confettis une seule fois
            const fini = b?.status === 'ended' ? b : b?.previous;
            if (fini && this._fete !== fini.id) { this._fete = fini.id; if (fini.winner_id) confetti(this.$refs.fx, { count: 160, y: 0.3 }); }
            if (b && b.status === 'ended') {
                clearTimeout(this._battleHide);
                this._battleHide = setTimeout(() => { if (this.battle?.status === 'ended') this.battle = null; }, 9000);
            }
        },
        battleElapsed() { return Math.max(0, Math.floor((this.now - this.battleAt) / 1000)); },   // « now » ne bat qu'une fois par seconde
        battleStartsIn() { return this.battle?.status === 'active' ? Math.max(0, (this.battle.starts_in || 0) - this.battleElapsed()) : 0; },
        battleLeft() { return this.battle?.status === 'active' ? Math.max(0, Math.min(this.battle.duration, this.battle.seconds_left - this.battleElapsed())) : 0; },
        battleHeadline() {
            const b = this.battle; if (!b) return '';
            if (b.status !== 'active') return trad('VS');
            const manche = b.auto_repeat || b.round > 1 ? trad('Manche ') + b.round : '';
            if (this.battleStartsIn() > 0) return manche + trad(' dans ') + this.battleStartsIn() + ' s';
            return (manche ? manche + ' · ' : '') + this.battleClock();
        },
        /** Résultat à montrer : fin du match, ou manche précédente pendant la pause. */
        battleResult() {
            const b = this.battle; if (!b) return '';
            if (b.status === 'ended') return this.battleWinnerName();
            if (this.battleStartsIn() <= 0 || !b.previous) return '';
            return b.previous.winner_id ? b.previous.winner_name + trad(' remporte la manche !') : trad('Égalité !');
        },
        battleClock() { const s = this.battleLeft(); return String(Math.floor(s / 60)).padStart(2, '0') + ':' + String(s % 60).padStart(2, '0'); },
        battlePct() { const b = this.battle; if (!b) return 50; const t = b.host.score + b.opponent.score; return t ? Math.round((b.host.score / t) * 100) : 50; },
        battleWinnerName() {
            const b = this.battle; if (!b?.winner_id) return trad('Égalité !');
            const nom = b.winner_name || (this.battleSides.find(c => c.id === b.winner_id)?.name) || '';
            return nom + trad(' remporte le match !');
        },

        goalPct() { return this.goal ? Math.round(Math.min(1, this.giftsTotal / this.goal.amount) * 100) : 0; },

        fmt(n) { n = Number(n) || 0; if (n >= 1e6) return (n / 1e6).toFixed(1).replace('.0', '') + ' M'; if (n >= 1e4) return (n / 1e3).toFixed(1).replace('.0', '') + ' k'; return n.toLocaleString('fr-FR'); },

        // ═════════════════════ temps réel (Echo) ═════════════════════
        listen() {
            if (!window.Echo) return;
            window.Echo.private(`live.${this.id}`)
                .listen('.LiveMessage', (e) => this.addMessage(e.message))
                .listen('.LiveReaction', (e) => {
                    const n = Math.max(1, Math.min(e.count || 1, 12));
                    this.likes += (e.count || 1);
                    heartBurst(this.$refs.hearts, n, true, REACTION_EMOJI[e.type] || '❤️');
                })
                .listen('.LiveGift', (e) => this.onGift(e, false))
                .listen('.LiveSignal', (e) => this.onSignal(e.type, e.data || {}))
                .listen('.LiveState', async (e) => {
                    if (String(e.change || '').startsWith('guest_')) { clearTimeout(this._rs); this._rs = setTimeout(() => this.refresh(), 500); }   // les places réservées suivent les invitations
                    if (e.change === 'ended') { this.onEnded(); }
                    else if (e.change === 'started') { this.status = 'live'; if (this.ready && !this.room) await this.connect(); }
                    else if (e.change === 'guest_joined') {
                        const g = this.guests.find(x => x.id === e.user_id);
                        if (g) g.status = 'joined'; else this.guests.push({ id: e.user_id, name: e.user_name, status: 'joined' });
                        // L'hôte vient d'accepter MA demande : je monte sur scène tout de suite, sans rien cliquer de plus.
                        if (e.user_id == this.authId) await this.joinStage();
                    } else if (e.change === 'guest_requested') {
                        if (this.canModerate && e.user_id !== this.authId) {
                            const g = this.guests.find(x => x.id === e.user_id);
                            if (g) g.status = 'requested'; else this.guests.push({ id: e.user_id, name: e.user_name, status: 'requested' });
                            window.toast?.(`${e.user_name} demande à monter sur scène`, 'info');
                        }
                    } else if (e.change === 'guest_invited') {
                        const g = this.guests.find(x => x.id === e.user_id);
                        if (g) g.status = 'invited'; else if (this.canModerate) this.guests.push({ id: e.user_id, name: e.user_name, status: 'invited' });
                        if (e.user_id == this.authId && !this.isHost) this.invite = { status: 'invited' };
                    } else if (e.change === 'guest_request_declined') {
                        this.guests = this.guests.filter(g => g.id !== e.user_id);
                        if (e.user_id == this.authId) { this.invite = null; window.toast?.('L\'hôte ne peut pas vous accepter pour le moment.', 'info'); }
                    } else if (e.change === 'guest_left') {
                        this.guests = this.guests.filter(g => g.id !== e.user_id);
                        if (e.user_id == this.authId && this.role === 'guest') { this.role = 'viewer'; await this.reconnect(); }
                    }
                });
        },

        onSignal(type, d) {
            switch (type) {
                case 'viewers': this.viewers = d.count; break;
                case 'favorites': this.favorites = d.count; break;
                case 'joined': if (d.user_id !== this.authId) this.pushNotice('join', `${d.name} a rejoint`, d); break;
                case 'pinned': this.pinned = d.message; break;
                case 'message_deleted': this.messages = this.messages.filter(m => m.id !== d.id); break;
                case 'muted': if (d.user_id === this.authId) { this.muted = true; window.toast?.('Vous avez été réduit au silence par l\'hôte.', 'warning'); } break;
                case 'unmuted': if (d.user_id === this.authId) { this.muted = false; window.toast?.(trad('Vous pouvez de nouveau écrire.'), 'success'); } break;
                case 'kicked': if (d.user_id === this.authId) { this._leaving = true; window.toast?.(trad('Vous avez été retiré de ce live.'), 'error'); this.lienFermer(); this.disconnect(); setTimeout(() => { window.location.href = '/live'; }, 1200); } break;
                case 'guest_muted':
                    if (d.user_id === this.authId) {
                        this.myLocks = { ...this.myLocks, [d.kind]: !!d.locked };
                        const what = d.kind === 'cam' ? 'votre caméra' : 'votre micro', who = d.by || 'L\'hôte';
                        window.toast?.(d.locked ? `${who} a coupé ${what}. Il reste coupé jusqu'à ce qu'on vous autorise à le rallumer.` : `${who} vous autorise à rallumer ${what}. Touchez le bouton pour l'activer.`, d.locked ? 'warning' : 'success');
                    } break;
                case 'moderator': if (d.user_id !== this.authId) { this.modIds = d.is_moderator ? [...new Set([...this.modIds, d.user_id])] : this.modIds.filter(i => i !== d.user_id); } if (d.user_id === this.authId) { this.canModerate = d.is_moderator; window.toast?.(d.is_moderator ? trad('Vous êtes modérateur de ce live 🛡️') : 'Vous n\'êtes plus modérateur.', 'info'); } break;
                case 'settings':
                    this.slowMode = d.slow_mode; this.allowComments = d.allow_comments; this.allowReactions = d.allow_reactions; this.goal = d.goal; this.setLayout_(d); break;
                case 'battle': this.setBattle(d); break;
                case 'product': this.product = d.product || null; this.productHidden = false; break;
                case 'lien': this.lienRecevoir(d.lien); break;
            }
        },

        // ── Boutique en direct ──────────────────────────────────
        /** Hôte : charge ses annonces encore en vente pour en choisir une. */
        async loadSellable() {
            if (this.sellableLoaded) return;
            try { this.sellable = await window.act(`/live/${this.id}/articles`, 'GET'); this.sellableLoaded = true; }
            catch { window.toast?.(trad('Impossible de charger vos articles.'), 'error'); }
        },
        /** Hôte : met un article en avant (ou le retire avec id = null). */
        async setProduct(id) {
            if (this.productBusy) return;
            this.productBusy = true;
            try {
                const d = await window.act(`/live/${this.id}/article`, 'POST', { listing_id: id || null });
                this.product = d.product || null;
                this.panel = null;
                window.toast?.(this.product ? trad('Article mis en avant dans le live.') : trad('Article retiré du live.'), 'success');
            } catch (e) { window.toast?.(e.message || trad('Action impossible'), 'error'); }
            finally { this.productBusy = false; }
        },
        money(v, cur) { return new Intl.NumberFormat('fr-FR').format(Math.round(v || 0)) + ' ' + (cur || 'XOF'); },

        onEnded() {
            if (this.status === 'ended' && this.ended) return;
            this.status = 'ended'; this.ended = true; this.media?.close(); this.media = null; this.studio = { visual: null, audio: null }; this.lienFermer(); this.ecranArreter(); this.disconnect(); this.cam?.stop();
            if (!this.isHost) this.role = 'viewer';
        },

        // ═════════════════════ chat ═════════════════════
        addMessage(m) {
            if (this.messages.find(x => x.id === m.id)) return;
            this.messages.push({ ...m, kind: 'msg', key: 'm' + m.id });
            this.commentsCount++;
            this.trimChat();
        },
        pushNotice(kind, text, extra = {}) {
            this.messages.push({ kind, text, key: 'n' + Date.now() + Math.random(), ...extra });
            this.trimChat();
        },
        trimChat() { if (this.messages.length > 80) this.messages.splice(0, this.messages.length - 80); this.$nextTick(() => this.scrollChat()); },
        scrollChat() { const l = this.$refs.chat; if (l) l.scrollTop = l.scrollHeight; },
        slowLeft() { return Math.max(0, Math.ceil((this.slowUntil - this.now) / 1000)); },
        async send() {
            const txt = this.chatInput.trim(); if (!txt) return;
            if (this.slowLeft() > 0 && !this.canModerate) { window.toast?.(`Mode lent : encore ${this.slowLeft()} s`, 'warning'); return; }
            this.chatInput = '';
            const { ok, data } = await postJson(`/live/${this.id}/message`, { message: txt });
            if (ok) { this.addMessage(data); if (this.slowMode && !this.canModerate) this.slowUntil = Date.now() + this.slowMode * 1000; }
            else { this.chatInput = txt; window.toast?.(data.message || trad('Message non envoyé'), 'error'); }
        },

        // ═════════════════════ cœurs ═════════════════════
        tap(e) {
            if (this._suppressClick) { this._suppressClick = false; return; }   // la rafale (appui prolongé) a déjà tout envoyé
            if (this._pinch) return;
            if (this.touch && this.touch.moved) return;
            if (this.mettreEnVedette(e.target)) return;
            if (e.target.closest('[data-no-tap]') && !e.target.closest('[data-hold-like]')) return;
            const layer = this.$refs.hearts; if (!layer) return;
            const r = layer.getBoundingClientRect();
            const btn = e.target.closest('[data-hold-like]');
            if (btn) { const b = btn.getBoundingClientRect(); this.like(b.left + b.width / 2 - r.left, b.top - r.top); return; }
            this.like(e.clientX - r.left, e.clientY - r.top);
        },
        /** L'animateur touche le cadre d'une personne (ou le sien) : il passe en grand chez tout le monde. */
        mettreEnVedette(cible) {
            if (!this.isHost || this.status !== 'live' || this.panel || this.battle?.status === 'active') return false;
            if (cible.closest('button, a, input, textarea')) return false;
            const tile = cible.closest('.lk-stage .lk-tile');
            if (!tile || tile.classList.contains('lk-focus') || this.tiles < 2) return false;
            const id = Number(String(tile.dataset.identity).replace(/^u/, ''));
            if (!id) return false;
            this.setFocus(id);
            return true;
        },
        /** Appui prolongé sur l'écran (ou sur le cœur) : une rafale de « J'aime » tant que le doigt reste posé. */
        holdStart(e) {
            if (this.status !== 'live' || this.panel || !this.allowReactions) return;
            if (e.isPrimary === false) { this.holdEnd(true); return; }   // 2e doigt (pincement pour zoomer) : pas de rafale
            if (e.pointerType === 'mouse' && e.button !== 0) return;
            const onHeart = !!e.target.closest('[data-hold-like]');
            if (e.target.closest('[data-no-tap]') && !onHeart) return;
            if (e.target.closest('input, textarea, select, a')) return;
            this.holdEnd(true);
            this._hold = { x: e.clientX, y: e.clientY, sx: e.clientX, sy: e.clientY, active: false, onHeart };
            this._holdTimer = setTimeout(() => this.burstStart(), onHeart ? 150 : 260);
        },
        holdMove(e) {
            const h = this._hold; if (!h) return;
            h.x = e.clientX; h.y = e.clientY;
            // le doigt glisse (changement de live, défilement) : ce n'est pas un appui prolongé
            if (!h.active && Math.hypot(h.x - h.sx, h.y - h.sy) > 14) this.holdEnd(true);
        },
        holdEnd(silent = false) {
            clearTimeout(this._holdTimer); clearInterval(this._burstTimer);
            const was = this._hold; this._hold = null;
            if (was?.active) { this.flushLikes(); setTimeout(() => { this._suppressClick = false; }, 450); }
            else if (silent) this._suppressClick = false;
        },
        burstStart() {
            const h = this._hold; if (!h) return;
            h.active = true; this._suppressClick = true;
            let n = 0;
            const tick = () => {
                if (!this._hold || this.status !== 'live') { this.holdEnd(); return; }
                const layer = this.$refs.hearts; if (!layer) return;
                const r = layer.getBoundingClientRect();
                const hold = this._hold;
                const btn = hold.onHeart ? document.querySelector('[data-hold-like]')?.getBoundingClientRect() : null;
                const x = btn ? btn.left + btn.width / 2 - r.left : hold.x - r.left;
                const y = btn ? btn.top - r.top : hold.y - r.top;
                this.like(x, y, { burst: true });
                if (++n % 6 === 0) navigator.vibrate?.(6);
            };
            tick(); this._burstTimer = setInterval(tick, 85);
        },
        like(x = null, y = null, { burst = false } = {}) {
            if (!this.allowReactions) { window.toast?.(trad('Les cœurs sont désactivés sur ce live.'), 'info'); return; }
            if (this.status !== 'live') return;
            const layer = this.$refs.hearts;
            const n = burst ? 2 : 3;
            if (x === null) { heartBurst(layer, n, true); } else { for (let i = 0; i < n; i++) floatHeart(layer, x + (Math.random() * 40 - 20), y - i * 10); }
            this.likes++; this.pendingLikes++;
            clearTimeout(this._likeTimer);
            this._likeTimer = setTimeout(() => this.flushLikes(), 700);
            if (this.pendingLikes >= 30) this.flushLikes();
        },
        async flushLikes() {
            clearTimeout(this._likeTimer);
            let n = this.pendingLikes; this.pendingLikes = 0;
            while (n > 0) {
                const c = Math.min(30, n); n -= c;
                const { ok, status } = await postJson(`/live/${this.id}/react`, { type: 'love', count: c });
                if (!ok && (status === 429 || status === 403)) break;
            }
        },
        async toggleFavorite() {
            if (this.isHost) return;
            const was = this.isFavorite;
            this.isFavorite = !was; this.favorites = Math.max(0, this.favorites + (was ? -1 : 1));
            if (!was) { const r = this.$refs.hearts.getBoundingClientRect(); emojiBurst(this.$refs.hearts, r.width - 40, r.height * 0.55, '⭐', 8); }
            const { ok, data } = await postJson(`/live/${this.id}/favorite`);
            if (!ok) { this.isFavorite = was; this.favorites = Math.max(0, this.favorites + (was ? 1 : -1)); window.toast?.(data.message || trad('Impossible de modifier vos favoris.'), 'error'); return; }
            this.isFavorite = data.favorite; this.favorites = data.count;
            window.toast?.(data.favorite ? trad('Ajouté à vos favoris. Vous serez prévenu de ses prochains directs.') : trad('Retiré de vos favoris.'), 'success');
        },

        // ═════════════════════ cadeaux ═════════════════════
        /** Recherche d'une personne présente : majuscules et accents sans importance. */
        filtrer(liste, saisie) {
            const net = (s) => String(s || '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase();
            const q = net(saisie).trim();
            return q ? liste.filter(p => net(p.name).includes(q)) : liste;
        },
        get audienceVisible() { return this.filtrer(this.audience, this.audienceQuery); },
        get spectateursVisibles() { return this.filtrer(this.spectateurs || [], this.watchQuery); },
        /** Depuis un cadre ou la liste des spectateurs : l'hôte offre directement à cette personne. */
        offrirA(id) {
            if (this.spectateurs !== null) this.basculerSpectateurs();
            this.tileMenu = null;
            this.openGifts(id);
        },
        openGifts(toUser = null) {
            this.panel = 'gifts'; this.audienceQuery = ''; if (!this.selGift) this.selGift = Object.keys(this.gifts)[1] || Object.keys(this.gifts)[0];
            api('/live/badges').then(({ ok, data }) => { if (ok) { this.balance = data.balance; this.dotation = data.dotation || 0; this.gifts = data.gifts; } });
            if (this.isHost) {
                // L'hôte choisit parmi les personnes présentes dans son live
                if (toUser) this.giftToUser = toUser;
                api(`/live/${this.id}/audience`).then(({ ok, data }) => {
                    if (!ok) return;
                    this.audience = data;
                    if (!this.giftToUser && data.length === 1) this.giftToUser = data[0].id;
                    if (this.giftToUser && !data.some(a => a.id === this.giftToUser)) this.giftToUser = null;
                });
            }
        },
        giftToMessageAuthor() { const m = this.modTarget; if (!m) return; this.modTarget = null; this.openGifts(m.user.id); },
        giftTotal() { return this.selGift ? this.gifts[this.selGift].price * this.qty : 0; },
        async sendGift(key = null, qty = null) {
            if (this.sending) return;
            key = key || this.selGift; qty = qty || this.qty;
            if (!key) return;
            if (this.isHost && !this.giftToUser) { window.toast?.(trad('Choisissez la personne à qui offrir ce cadeau.'), 'warning'); return; }
            this.sending = true;
            try {
                const { ok, data } = await postJson(`/live/${this.id}/badges`, { badge_type: key, quantity: qty, to: this.battle?.status === 'active' ? this.giftTo : 'host', ...(this.battle?.status === 'active' && this.giftSide ? { to_side: this.giftSide } : {}), ...(this.isHost ? { to_user: this.giftToUser } : {}) });
                if (!ok) {
                    window.toast?.(data.message || trad('Cadeau non envoyé'), 'error');
                    if (data.message === 'Solde insuffisant.') this.panel = 'topup';
                    return;
                }
                this.balance = data.balance; this.dotation = data.dotation || 0; this.fanLevel = data.gift.sender.level;
                this.comboTotal = (this.comboLeft > 0 && this.lastGift?.key === key ? this.comboTotal : 0) + qty;
                this.lastGift = { key, qty }; this.comboLeft = 6;
                this.onGift(data.gift, true);
                this.panel = null;
            } finally { this.sending = false; }
        },
        resendGift() { if (this.lastGift) this.sendGift(this.lastGift.key, this.lastGift.qty); },

        onGift(g, mine) {
            // L'expéditeur reçoit sa propre diffusion si son identifiant de socket n'a pas pu être transmis : on ignore le doublon
            this._seenGifts ??= new Set();
            if (this._seenGifts.has(g.id)) return;
            this._seenGifts.add(g.id); if (this._seenGifts.size > 200) this._seenGifts.delete(this._seenGifts.values().next().value);
            this.giftsTotal = g.gifts_total; this.goal = g.goal || this.goal; this.topGifters = g.top_gifters || this.topGifters;
            if (g.battle) this.setBattle(g.battle);
            this.pushNotice('gift', `${g.sender.name} a offert ${g.emoji} ${g.label}${g.quantity > 1 ? ' ×' + g.quantity : ''}${g.recipient_id !== this.hostId ? ' à ' + g.recipient_name : ''}`, { level: g.sender.level });
            this.pushCard(g);
            const layer = this.$refs.hearts, r = layer?.getBoundingClientRect();
            if (r) for (let i = 0; i < Math.min(g.quantity, 6) * (g.tier === 1 ? 1 : 2); i++) setTimeout(() => floatHeart(layer, 40 + Math.random() * 60, r.height * 0.55, g.emoji), i * 90);
            if (g.tier >= 3) { this.bigQueue.push(g); this.nextBig(); }
            if (g.goal_reached) { this.pushNotice('goal', `🎉 Objectif atteint : ${g.goal.label || 'objectif'} !`); confetti(this.$refs.fx, { count: 200, y: 0.25 }); }
            // Un cadeau de l'hôte pour moi : je dois le sentir
            if (g.from_host && g.recipient_id === this.authId) { window.toast?.(`🎁 ${g.sender.name} vous a offert ${g.emoji} ${g.label}${g.quantity > 1 ? ' ×' + g.quantity : ''} !`, 'success'); navigator.vibrate?.([60, 40, 120]); }
            if (g.level_up && mine) window.toast?.(`Niveau de fan ${g.sender.level} débloqué ! 🔥`, 'success');
        },
        pushCard(g) {
            const key = g.sender.id + ':' + g.gift;
            const ex = this.cards.find(c => c.key === key);
            if (ex) { ex.qty += g.quantity; ex.bump++; clearTimeout(ex._t); ex._t = setTimeout(() => this.dropCard(key), 5000); return; }
            const c = { key, sender: g.sender, emoji: g.emoji, label: g.label, qty: g.quantity, tier: g.tier, bump: 0, _t: setTimeout(() => this.dropCard(key), 5000) };
            this.cards.push(c);
            if (this.cards.length > 3) this.dropCard(this.cards[0].key);
            if (g.tier >= 2) this.$nextTick(() => { const el = this.$refs.cards?.lastElementChild; if (el) { const r = el.getBoundingClientRect(), s = this.$refs.hearts.getBoundingClientRect(); emojiBurst(this.$refs.hearts, r.left - s.left + 40, r.top - s.top + 28, g.emoji, 10); } });
        },
        dropCard(key) { const i = this.cards.findIndex(c => c.key === key); if (i >= 0) { clearTimeout(this.cards[i]._t); this.cards.splice(i, 1); } },
        nextBig() {
            if (this.big || !this.bigQueue.length) return;
            this.big = this.bigQueue.shift();
            confetti(this.$refs.fx, { count: 120, y: 0.45 });
            setTimeout(() => { this.big = null; setTimeout(() => this.nextBig(), 250); }, 3400);
        },

        // ═════════════════════ social ═════════════════════
        async follow() {
            try { await window.act(`/users/${this.hostId}/${this.following ? 'unfollow' : 'follow'}`, 'POST'); this.following = !this.following; } catch {}
        },
        async share() {
            const url = window.location.origin + '/live/' + this.id, title = cfg.title || (trad('Live de ') + this.hostName);
            if (navigator.share) { try { await navigator.share({ title, text: title + trad(' — en direct sur Attasa'), url }); return; } catch (e) { if (e.name === 'AbortError') return; } }
            try { await navigator.clipboard.writeText(url); window.toast?.(trad('Lien du live copié'), 'success'); } catch { window.prompt(trad('Copiez le lien du live :'), url); }
        },
        report() { window.reportContent('App\\Models\\Live', this.id); this.panel = null; },

        // ═════════════════════ modération ═════════════════════
        openMod(m) {
            if (!this.canModerate || m.kind !== 'msg' || m.user.id === this.authId || m.is_host) return;
            if (m.is_mod && !this.isHost) return;
            this.modTarget = m; this.panel = 'mod';
        },
        async modDo(action) {
            const m = this.modTarget; if (!m) return;
            const u = m.user.id;
            try {
                if (action === 'pin') await window.act(`/live/${this.id}/pin/${m.id}`, 'POST');
                else if (action === 'delete') await window.act(`/live/${this.id}/messages/${m.id}`, 'DELETE');
                else if (action === 'mute') { await window.act(`/live/${this.id}/restrict/${u}`, 'POST', { type: 'mute', minutes: 10 }); window.toast?.(`${m.user.first_name} est réduit au silence 10 min`, 'success'); }
                else if (action === 'kick') { if (!window.confirm(`Retirer ${m.user.name} de ce live ?`)) return; await window.act(`/live/${this.id}/restrict/${u}`, 'POST', { type: 'kick' }); window.toast?.(`${m.user.first_name} a été retiré`, 'success'); }
                else if (action === 'moderator') { const r = await window.act(`/live/${this.id}/moderators/${u}`, 'POST'); window.toast?.(r.moderator ? `${m.user.first_name} est modérateur` : trad('Modérateur retiré'), 'success'); this.messages.forEach(x => { if (x.user?.id === u) x.is_mod = r.moderator; }); }
                this.panel = null; this.modTarget = null;
            } catch {}
        },
        async unpin() { try { await window.act(`/live/${this.id}/pin`, 'DELETE'); } catch {} },

        // ═════════════════════ navigation (glisser / molette / clavier) ═════════════════════
        touchStart(e) {
            if (this.isHost && e.touches.length === 2 && this.cam) {   // pincement : zoom de la caméra
                this._pinch = { d0: this.pinchDistance(e), z0: this.zoom }; this.touch = null; return;
            }
            const t = e.touches[0]; this.touch = { x: t.clientX, y: t.clientY, moved: false, skip: !!e.target.closest('[data-no-swipe]') };
        },
        pinchDistance(e) { const a = e.touches[0], b = e.touches[1]; return Math.hypot(a.clientX - b.clientX, a.clientY - b.clientY); },
        touchMove(e) {
            if (this._pinch && e.touches.length === 2) { this.setZoom(this._pinch.z0 * this.pinchDistance(e) / Math.max(1, this._pinch.d0)); return; }
            if (!this.touch) return; const t = e.touches[0]; if (Math.abs(t.clientY - this.touch.y) > 12 || Math.abs(t.clientX - this.touch.x) > 12) this.touch.moved = true;
        },
        touchEnd(e) {
            if (this._pinch) { if (e.touches.length < 2) this._pinch = null; return; }
            const t = this.touch; if (!t) return;
            const c = e.changedTouches[0], dy = c.clientY - t.y, dx = c.clientX - t.x;
            if (!this.isHost && this.role !== 'guest' && !t.skip && Math.abs(dy) > 90 && Math.abs(dx) < 70 && !this.panel) this.go(dy < 0 ? 'next' : 'prev');
            setTimeout(() => { this.touch = null; }, 30);
        },
        wheel(e) {
            if (e.target.closest('[data-no-swipe]') || this.panel) return;
            if (this.isHost) { if (this.cam) this.setZoom(this.zoom * (e.deltaY < 0 ? 1.08 : 1 / 1.08)); return; }   // l'hôte ne change jamais de live : la molette zoome
            if (Math.abs(e.deltaY) < 50) return;
            this.go(e.deltaY > 0 ? 'next' : 'prev');
        },
        async go(dir) {
            if (this.isHost || this.role === 'guest' || this.navLock) return; this.navLock = true;
            try {
                const { ok, data } = await api(`/live/next?current=${this.id}&dir=${dir}`);
                if (ok && data.url) { this.flushLikes(); this.$root.classList.add(dir === 'next' ? 'lv-out-up' : 'lv-out-down'); setTimeout(() => { window.location.href = data.url; }, 220); return; }
                window.toast?.(trad('Aucun autre live pour le moment.'), 'info');
            } finally { setTimeout(() => { this.navLock = false; }, 900); }
        },

        // ═════════════════════ LiveKit ═════════════════════
        // Les connexions sont mises en file : une reconnexion (après acceptation d'une invitation, par exemple) attend la fin de la
        // connexion en cours au lieu de l'annuler, ce qui laissait l'invité sans cadre.
        _queue(fn) { const run = (this._cq || Promise.resolve()).catch(() => {}).then(fn); this._cq = run; return run; },
        connect() { return this._queue(() => this._connect()); },
        async _connect() {
            if (this.room || !this.ready) return;
            this.error = ''; this.connection = 'connecting';
            const { ok, data } = await postJson(`/live/${this.id}/token`);
            if (!ok) { this.connection = 'idle'; this.error = data.message || trad('Impossible de rejoindre le live.'); return; }
            this.role = data.role;
            try {
                this.room = await lkOpen({
                    url: data.url, token: data.token, stage: this.$refs.stage, audioHost: this.$refs.audio, hostIdentity: 'u' + this.hostId, frames: true,
                    onTrack: (track, participant, on) => this.remoteAudio(participant.identity, track.mediaStreamTrack, on),
                    ownScreen: this.isHost ? 'u' + this.hostId + ':screen' : null, onOwnScreen: (actif) => this.ecranAppEtat(actif),
                    onState: (k, v) => { if (k === 'tiles') { this.tiles = v; this.$nextTick(() => this.applyLayout()); } if (k === 'connection') this.connection = v; if (k === 'audio') this.audioBlocked = !v; if (k === 'local' && this.room) { this.micOn = v.mic; this.camOn = v.cam && !this.cam?.noPerson; } },
                    onHold: (identity, name) => this.openTileMenu(identity, name), canHold: (identity) => this.canHoldTile(identity),
                    onScreen: (track, on) => this.ecranRecevoir(track, on),
                });
                this.netPoor = false;
                const room = this.room;
                room.on('connectionQualityChanged', (q, p) => { if (p.isLocal) this.networkQuality(q); });
                room.on('disconnected', (reason) => this.roomLost(room, reason));
                this._link?.awake();
                this.reportCut();
                if (data.role !== 'viewer') await this.startPublishing();
            } catch (e) { this.error = lkErrorMessage(e); await this.disconnect(); this._link?.retry(); }
        },
        /** La connexion est tombée sans qu'on l'ait demandé. */
        roomLost(room, reason) {
            if (this.room !== room) return;          // c'est nous qui avons quitté
            if (reason === COUPURE.FINI) return;     // live terminé : annoncé par ailleurs
            if (reason !== COUPURE.DOUBLON && reason !== COUPURE.RETIRE) this.noteCut('coupure', reason);
            this.disconnect().then(() => {
                if (reason === COUPURE.DOUBLON) { this.elsewhere = true; return; }
                if (reason !== COUPURE.RETIRE) this._link?.retry();
            });
        },
        /** Note le début d'une coupure ; elle est signalée au serveur une fois revenu, avec sa durée. */
        noteCut(type, reason) { this._cut ||= { type, reason: reason ?? null, at: Date.now() }; },
        reportCut() {
            const c = this._cut; if (!c) return; this._cut = null;
            postJson(`/live/${this.id}/incident`, { type: c.type, reason: c.reason, ms: Date.now() - c.at }).catch(() => {});
        },
        /** « Reprendre ici » : le live avait été ouvert sur un autre appareil. */
        takeBack() { this.elsewhere = false; this.reconnect(); },
        /** Retour sur l'application : le téléphone peut avoir fermé la caméra ou le micro pendant l'absence. */
        async heal() {
            if (this.role === 'viewer' || !this.room) return;
            try {
                if (this.camOn) await this.cam?.revive();
                const mic = this.micTrack();
                if (this.micOn && mic?.mediaStreamTrack.readyState === 'ended') { await mic.restartTrack(this.micOptions()); await this.micReplaced(mic.mediaStreamTrack); }
            } catch (e) { console.warn('Reprise', e); }
        },
        /** Qualité de MA connexion, mesurée par le serveur vidéo : l'envoi de la rediffusion s'efface quand elle faiblit. */
        networkQuality(q) {
            this.netPoor = q === 'poor' || q === 'lost';
            if (this.netPoor && this.role !== 'viewer' && !this._netWarned) {
                this._netWarned = true;
                window.toast?.(trad('Votre connexion est faible : la vidéo peut ralentir.'), 'warning');
            }
        },
        async startPublishing() {
            // Micro et caméra sont démarrés séparément : si l'un est refusé ou absent, l'autre fonctionne quand même et le cadre de la personne
            // reste à l'écran (photo + nom). Un bouton permet de réessayer d'activer ce qui manque.
            // Écran du téléphone en cours de partage : l'application tient le micro, la page ne le reprend pas
            if (this.ecranNatif) { this.micOn = false; this.camOn = false; return; }
            this._ecranAvant = null;
            this.micOn = await this.enableMic(true, true);
            this.camOn = await this.enableCam(true, true);
            await this.hostExtras();
            // Ce que la personne avait elle-même coupé reste coupé après une reprise
            if (this._off.mic && this.micOn) this.micOn = await this.enableMic(false);
            if (this._off.cam && this.camOn) this.camOn = await this.enableCam(false);
            await this.ecranPublier().catch((e) => console.warn('Écran', e));   // reconnexion : le partage reprend
            if (this.media) { await this.applyBackdrop(); this.mediaChanged(); }   // reconnexion : image et son du studio reprennent leur place
            this.relancerSon();
        },
        /** Vignette et enregistrement de la rediffusion : démarrés dès que la caméra de l'hôte tourne (une seule fois). */
        async hostExtras() {
            if (!this.isHost || !this.camOn || this._hostStarted) return;
            this._hostStarted = true; this.thumbLoop(); await this.startRecording().catch(() => {});
        },
        /** Active (ou coupe) le micro ; renvoie l'état obtenu. `quiet` : pas de message si ça échoue au démarrage. */
        async enableMic(on, quiet = false) {
            try {
                const lp = this.room.localParticipant;
                const existed = !!lp.getTrackPublication('microphone'), options = this.micOptions();
                await lp.setMicrophoneEnabled(on, on ? options : undefined);
                if (on) { if (!existed) this._micSig = JSON.stringify(options); this.applyMic(); }
                return on;
            }
            catch (e) { if (on && /permission/i.test(e?.message || '')) { this.lockedNotice('mic'); return false; }
                if (on) { this.mediaProblem = lkErrorMessage(e); if (!quiet) window.toast?.(this.mediaProblem, 'error'); else window.toast?.(trad('Micro indisponible : ') + this.mediaProblem, 'warning'); } return false; }
        },
        /** Vérifie auprès du serveur (au cas où le signal « autorisé » aurait été manqué) ; prévient si le verrou est toujours là. */
        async stillLocked(kind) {
            await this.refresh?.();
            if (!this.myLocks[kind]) return false;
            window.toast?.(kind === 'mic' ? 'Votre micro a été coupé par l\'hôte ou un modérateur : vous ne pouvez pas le rallumer pour le moment.' : 'Votre caméra a été coupée par l\'hôte ou un modérateur : vous ne pouvez pas la rallumer pour le moment.', 'warning');
            return true;
        },
        /** Le serveur vidéo a refusé : l'hôte ou un modérateur a verrouillé ce micro / cette caméra. On l'apprend et on l'explique. */
        lockedNotice(kind) {
            this.myLocks = { ...this.myLocks, [kind]: true };
            window.toast?.(kind === 'mic' ? 'Votre micro a été coupé par l\'hôte ou un modérateur : vous ne pouvez pas le rallumer pour le moment.' : 'Votre caméra a été coupée par l\'hôte ou un modérateur : vous ne pouvez pas la rallumer pour le moment.', 'warning');
            this.refresh?.();
        },
        async enableCam(on, quiet = false) {
            const lp = this.room.localParticipant;
            try {
                if (!on) {
                    if (this.cam) this.cam.noPerson = true;
                    // Photo ou vidéo du studio posée : l'image continue de partir, sans la personne
                    if (this.camTrack) this.studioImage() ? await this.camTrack.unmute() : await this.camTrack.mute();
                    else await lp.setCameraEnabled(false);
                    return false;
                }
                if (this.camTrack) {
                    if (this.cam) { await this.cam.revive(); this.cam.noPerson = false; }
                    await this.camTrack.unmute(); return true;
                }
                const saved = sessionStorage.getItem('lv_filter') || 'none';
                this.facing = sessionStorage.getItem('lv_facing') || 'user';
                this.filterKey = this.filtersOk && FILTERS[saved] ? saved : 'none';
                if (this.camPipeline) {
                    try { await this.publishCamera(); return true; }
                    catch (e) { this.cam?.stop(); this.cam = null; this.camTrack = null; if (e?.name === 'NotAllowedError' || e?.name === 'NotFoundError') throw e; /* canvas indisponible : caméra directe */ }
                }
                const { VideoPreset } = await import('livekit-client');
                await lp.setCameraEnabled(true, { facingMode: this.facing, resolution: { width: PUBLISH_VIDEO.width, height: PUBLISH_VIDEO.height, frameRate: PUBLISH_VIDEO.fps } },
                    publishOptions(VideoPreset));
                return true;
            } catch (e) { if (on && /permission/i.test(e?.message || '')) { this.lockedNotice('cam'); return false; }
                if (on) { this.mediaProblem = lkErrorMessage(e); window.toast?.(quiet ? trad('Caméra indisponible : ') + this.mediaProblem : this.mediaProblem, quiet ? 'warning' : 'error'); } return false; }
        },
        /**
         * Enregistre ce que voient les spectateurs pour la rediffusion ; voir live-recorder.js et live-compositor.js.
         * Seul : la piste de la caméra + le micro, directement. Avec des invités sur scène : une image composée (grille)
         * et un son mélangé, dans un nouveau segment ; on revient au mode seul 15 s après le départ du dernier invité.
         */
        /** L'hôte démarre ou arrête l'enregistrement : rien n'est gardé tant qu'il ne l'a pas demandé. */
        async toggleRecord() {
            if (!this.isHost || this.recToggling) return;
            if (!this.recWanted && !recorderSupported()) { window.toast?.(trad('Ce navigateur ne permet pas d\'enregistrer.'), 'warning'); return; }
            this.recToggling = true;
            try {
                const on = !this.recWanted;
                await window.act(`/live/${this.id}/settings`, 'PATCH', { record: on });
                this.recWanted = on;
                if (on) {
                    await this.startRecording();
                    window.toast?.(trad('Enregistrement lancé. À la fin, vous choisirez de le rediffuser ou non.'), 'success');
                } else {
                    while (this._recBusy) await new Promise(r => setTimeout(r, 100));
                    await this.recorder?.stopSegment();
                    this.recState = 'off';
                    window.toast?.(trad('Enregistrement arrêté. Ce qui a déjà été enregistré est gardé.'), 'info');
                }
            } catch (e) { console.warn('Enregistrement', e); } finally { this.recToggling = false; }
        },
        async startRecording() {
            if (!this.recWanted) return;
            if (!recorderSupported()) { window.toast?.('Ce navigateur ne permet pas d\'enregistrer : ce live n\'aura pas de rediffusion.', 'warning'); return; }
            if (!this.recorder) {
                this.recorder = window.noReactive(new LiveRecorder({ url: `/live/${this.id}/enregistrement`, csrf: window.csrfToken, onState: (st) => { this.recState = this.recWanted ? st : 'off'; }, hold: () => this.netPoor }));
                // Un geste de l'hôte suffit à débloquer le mélangeur audio si le navigateur l'avait suspendu
                const resume = () => { if (this.mixer && !this.mixer.running) this.mixer.ensure().then(ok => { if (ok && !this._mixOk) this.switchRec(this.recMode); }); };
                ['pointerdown', 'touchend', 'keydown'].forEach(ev => window.addEventListener(ev, resume, { passive: true }));
                this._recWatch = setInterval(() => this.recEvaluate(), 3000);
                await this.switchRec('solo');
            } else {
                await this.switchRec(this.recMode);     // reconnexion de l'hôte : nouvelles pistes, nouveau segment
            }
        },
        remoteAudio(identity, track, on) {
            if (on) this._remoteAudio.set(identity, track); else this._remoteAudio.delete(identity);
            this.mixer?.setRemote(identity, on ? track : null);
            if (this.role !== 'viewer') this.applyMic();    // quelqu'un d'autre sort du haut-parleur : anti-écho
        },

        // ═════════════════════ mixeur de son (hôte et invités) ═════════════════════
        micOptions() { return micCapture(this.micMode, this._remoteAudio.size > 0 || (!!this.media?.audible && this.monitorOn) || this.lienSonne() || this.ecranSonne()); },
        micTrack() { return this.room?.localParticipant.getTrackPublication('microphone')?.audioTrack; },
        applyMic() {
            this._micChain = (this._micChain || Promise.resolve()).then(() => this._applyMic()).catch((e) => console.warn('Micro', e));
            return this._micChain;
        },
        /** Le micro suit le mode choisi, ce que joue le téléphone et le volume réglé ; la rediffusion suit la nouvelle piste. */
        async _applyMic() {
            const track = this.micTrack();
            if (!track || track.isMuted) return;            // micro coupé : appliqué à sa réouverture
            let changed = false;
            const options = this.micOptions(), sig = JSON.stringify(options);
            if (sig !== this._micSig) {
                try { await track.restartTrack(options); }
                catch { await track.restartTrack({}); }     // réglage refusé par l'appareil : jamais de micro mort
                this._micSig = sig; changed = true;
            }
            const boost = this.micVolume !== 1 && !!this._desk?.running;
            if (boost && !track.getProcessor()) {
                await track.setAudioContext(this._desk.ac);
                this._gain = window.noReactive(new MicVolume(this.micVolume));
                await track.setProcessor(this._gain); changed = true;
            } else if (this.micVolume === 1 && track.getProcessor()) {
                await track.stopProcessor(); this._gain = null; changed = true;
            } else this._gain?.set(this.micVolume);
            if (changed) await this.micReplaced(track.mediaStreamTrack);
        },
        /** La rediffusion suit la nouvelle piste du micro : par le mélangeur, pour ne pas la découper à chaque réglage. */
        async micReplaced(mic) {
            if (!this.recorder?.active) return;
            if (this._recMix && this._mixOk && this.mixer) { this.mixer.setMic(mic); return; }
            this._recMix = true; await this.switchRec(this.recMode);
        },
        openMixer() {
            this._desk ??= window.noReactive(new SoundDesk());
            this._desk.unlock();
            this.panel = 'mixer';
            clearInterval(this._meter);
            this._meter = setInterval(() => {
                if (this.panel !== 'mixer') { clearInterval(this._meter); return; }
                this.levels = { mic: this._desk?.meter('mic', this.micTrack()?.mediaStreamTrack) || 0, studio: this.media?.level() || 0 };
            }, 120);
        },
        setMicMode(mode) { this.micMode = mode; localStorage.setItem('lv_mic_mode', mode); this.applyMic(); },
        setMicVolume(value) {
            this.micVolume = Math.min(2, Math.max(0, Number(value) || 0));
            this._desk?.unlock();
            this._gain?.set(this.micVolume);
            if (!this._gain === (this.micVolume !== 1)) this.applyMic();   // brancher ou débrancher le réglage de volume
        },
        setMonitor(on) { this.monitorOn = !!on; this.media?.setMonitor(on); this.applyMic(); },
        guestVideos() {
            const host = 'u' + this.hostId;
            return [...(this.$refs.stage?.querySelectorAll('.lk-tile') || [])].filter(t => t.dataset.identity !== host)
                .map(t => t.querySelector('video')).filter(v => v && v.videoWidth > 0 && v.readyState >= 2);
        },
        /** Le duel tel que le voient les spectateurs (noms, chrono, barre, scores, vainqueur), pour la rediffusion. */
        battleForRecording() {
            const b = this.battle;
            if (!b || !['active', 'ended'].includes(b.status)) return null;
            return { hostName: b.host.name, oppName: b.opponent.name, clock: b.status === 'active' && this.battleStartsIn() <= 0 ? this.battleClock() : 'VS', pct: this.battlePct(),
                hostScore: this.fmt(b.host.score), oppScore: this.fmt(b.opponent.score), result: this.battleResult() };
        },
        hostSource() { return this.cam?.canvas || this.$refs.stage?.querySelector(`.lk-tile[data-identity="u${this.hostId}"] video`); },
        async recEvaluate() {
            if (this._recBusy || !this.recorder || this.status !== 'live') return;
            if (this._recStale) { this._recStale = false; await this.switchRec(this.recMode); }
            if (this.guestVideos().length || this.ecranPourRediffusion()) {
                this._soloSince = 0;
                if (this.recMode !== 'multi') await this.switchRec('multi');
            } else if (this.recMode === 'multi') {
                this._soloSince ||= Date.now();
                if (Date.now() - this._soloSince > 15000) await this.switchRec('solo');
            }
        },
        async switchRec(mode) {
            if (!this.room || !this.recWanted) return;
            if (this._recBusy) { this._recStale = true; return; }   // repris par la surveillance, dans quelques secondes
            this._recBusy = true;
            try {
                const lp = this.room.localParticipant;
                const mic = lp.getTrackPublication('microphone')?.audioTrack?.mediaStreamTrack;
                const camTrack = this.cam ? this.cam.track : lp.getTrackPublication('camera')?.videoTrack?.mediaStreamTrack;
                let video = camTrack, audio = mic;
                if (mode === 'multi' || this._recMedia || this._recMix) {
                    this.mixer ??= window.noReactive(new LiveMixer());
                    this._mixOk = await this.mixer.ensure();
                    if (this._mixOk) {
                        this.mixer.setMic(mic); this._remoteAudio.forEach((t, id) => this.mixer.setRemote(id, t));
                        if (this._recMedia && this.media?.track) this.mixer.setRemote('studio', this.media.track);
                        this.mixer.setRemote('ecran', this.ecranSonPourRediffusion());
                        audio = this.mixer.track;
                    } else if (mode === 'multi' && !this._mixWarned) {
                        this._mixWarned = true;
                        window.toast?.('Touchez l\'écran une fois pour enregistrer aussi la voix de vos invités.', 'warning');
                    }
                }
                if (mode === 'multi') {
                    this.comp ??= window.noReactive(new LiveCompositor({ getHost: () => this.hostSource(), getGuests: () => this.guestVideos(), getBattle: () => this.battleForRecording(), getScreen: () => this.ecranPourRediffusion() }));
                    video = this.comp.start();
                }
                if (!video || !this.recWanted) return;
                const old = this.comp;
                this.recorder.active ? await this.recorder.restart(video, audio) : this.recorder.start(video, audio);
                if (mode === 'solo') old?.stop();
                this.recMode = mode;
            } finally { this._recBusy = false; }
        },
        stopRecordingTools() { clearInterval(this._recWatch); this.comp?.stop(); this.mixer?.close(); },
        /** Une seule piste (flux d'un canvas 540×960 à 30 i/s) publiée pour tout le live : voir live-camera.js. */
        async publishCamera(sansCamera = false) {
            const { LocalVideoTrack, VideoPreset } = await import('livekit-client');
            const m = sessionStorage.getItem('lv_mirror');
            this.cam = window.noReactive(new FilteredCamera({ facing: this.facing, filter: this.filterKey, mirror: m === null ? null : m === '1', zoom: Number(sessionStorage.getItem('lv_zoom')) || 1 }));
            if (sansCamera) this.cam.startBlank(); else await this.cam.start();
            this.mirror = this.cam.mirror; this.zoom = this.cam.zoom;
            this.applyBackdrop();
            this.detectCams().then(() => { if (this.canDual && sessionStorage.getItem('lv_dual') === '1') this.toggleDual(); });
            this.camTrack = window.noReactive(keepAlight(new LocalVideoTrack(this.cam.track)));
            await this.room.localParticipant.publishTrack(this.camTrack, {
                source: 'camera', name: 'camera', ...publishOptions(VideoPreset),
            });
        },
        async disconnect() {
            const r = this.room; this.room = null;
            if (r) { try { await r.disconnect(); } catch {} }
            this.ecranOublier();
            // La caméra ne doit pas rester allumée quand on quitte la scène (ou qu'on se reconnecte : une nouvelle piste sera créée)
            if (this.cam) { try { this.cam.stop(); } catch {} this.cam = null; }
            this.camTrack = null; this._hostStarted = false; this._mediaPub = null; this._micCut = false; this._micSig = null; this._gain = null;
            if (this.$refs.stage) this.$refs.stage.querySelectorAll('.lk-tile').forEach(t => t.remove());
            this.tiles = 0; this.connection = 'idle';
        },
        reconnect() { return this._queue(async () => { await this.disconnect(); await this._connect(); }); },
        async enableAudio() { await this.room?.startAudio().catch(() => {}); this.audioBlocked = !!this.room && !this.room.canPlaybackAudio; this.relancerSon(0); },
        sons() { return [...(this.$refs.audio?.querySelectorAll('audio') || [])].filter(a => a.srcObject); },
        /**
         * Quand le micro s'ouvre, un téléphone passe en mode « appel » : les sons lancés avant peuvent rester sur l'ancienne
         * sortie et devenir muets. On les relance sur la nouvelle.
         */
        relancerSon(delai = 700) {
            clearTimeout(this._relance);
            this._relance = setTimeout(() => {
                this.room?.startAudio?.().catch(() => {});
                this.sons().forEach((a) => {
                    const flux = a.srcObject;
                    a.srcObject = null; a.srcObject = flux; a.muted = false; a.volume = 1;
                    a.play().catch(() => { this.audioBlocked = true; });
                });
            }, delai);
        },
        /** Le téléphone coupe parfois un son sans rien dire (appel, autre application) : on le reprend, sinon on le signale. */
        veillerSon() {
            if (!this.room || this.status !== 'live' || document.hidden) return;
            this.sons().forEach((a) => { if (a.paused) a.play().catch(() => { this.audioBlocked = true; }); });
        },
        /** Bouton « Son » de l'invité : « je n'entends pas ». */
        entendre() {
            this.relancerSon(0);
            window.toast?.(trad('Son relancé. Toujours rien ? Montez le volume du téléphone.'), 'info');
        },

        // ═════════════════════ studio de l'hôte ═════════════════════
        async toggleMic() {
            if (this.ecranNatif) { window.toast?.(trad('Pendant le partage, le micro se règle dans l\'application (notification « Partage en cours »).'), 'info'); return; }
            if (!this.room || this.micBusy) return;
            if (this.myLocks.mic && !this.isHost && await this.stillLocked('mic')) return;
            // Studio : le son diffusé et le micro s'alternent. Reprendre le micro coupe ce son.
            if (this.mediaAudible && !this.micOn && !this.voiceOver) {
                this._micCut = true; this.media.silence();
                window.toast?.(trad('Son du studio coupé : votre micro reprend.'), 'info');
                return;
            }
            this.micBusy = true;
            try { this.micOn = await this.enableMic(!this.micOn); this._off.mic = !this.micOn; if (this.micOn) this.relancerSon(); } finally { this.micBusy = false; }
        },
        async toggleCam() {
            if (this.ecranNatif) { window.toast?.(trad('Pendant le partage, le micro se règle dans l\'application (notification « Partage en cours »).'), 'info'); return; }
            if (!this.room || this.camBusy) return;
            if (this.myLocks.cam && !this.isHost && await this.stillLocked('cam')) return;
            this.camBusy = true;
            try { this.camOn = await this.enableCam(!this.camOn); this._off.cam = !this.camOn; if (this.camOn && this.media?.visual) await this.applyBackdrop(); await this.hostExtras(); } finally { this.camBusy = false; }
        },
        async flipCamera() {
            if (this.flipping) return; this.flipping = true;
            try {
                if (this.cam) {
                    this.facing = await this.cam.flip();
                    this.mirror = this.cam.mirror; this.zoom = this.cam.zoom;
                    sessionStorage.removeItem('lv_mirror'); sessionStorage.removeItem('lv_zoom');
                } else {
                    const next = this.facing === 'user' ? 'environment' : 'user';
                    const pub = this.room?.localParticipant.getTrackPublication('camera');
                    await pub?.videoTrack?.restartTrack({ facingMode: next });
                    this.facing = next;
                }
                sessionStorage.setItem('lv_facing', this.facing);
            } catch (e) { window.toast?.('Impossible de changer de caméra (cet appareil n\'en a peut-être qu\'une).', 'error'); }
            finally { this.flipping = false; }
        },
        async toggleDual() {
            if (!this.cam || this.dualBusy) return;
            this.dualBusy = true;
            try {
                const on = await this.cam.setDual(!this.dual);
                this.dual = on; sessionStorage.setItem('lv_dual', on ? '1' : '0');
                if (on) window.toast?.(trad('Deux caméras actives : touchez « Échanger » pour inverser.'), 'success');
            } catch (e) {
                this.dual = false; sessionStorage.setItem('lv_dual', '0');
                window.toast?.(e?.name === 'NotAllowedError' ? 'Autorisez l\'accès à la caméra pour utiliser les deux caméras.' : 'Cet appareil ne permet pas d\'utiliser les deux caméras en même temps. Utilisez « Retourner » pour passer de l\'une à l\'autre.', 'warning');
            } finally { this.dualBusy = false; }
        },
        swapCams() { if (this.cam?.dual) this.cam.swap(); },
        async detectCams() { this.canDual = (await FilteredCamera.cameraCount()) > 1; },
        toggleMirror() {
            if (!this.cam) return;
            this.mirror = !this.mirror; this.cam.setMirror(this.mirror); sessionStorage.setItem('lv_mirror', this.mirror ? '1' : '0');
        },
        setZoom(z) {
            if (!this.cam) return;
            this.zoom = this.cam.setZoom(z); sessionStorage.setItem('lv_zoom', String(this.zoom));
            this.zoomFlash = true; clearTimeout(this._zf); this._zf = setTimeout(() => { this.zoomFlash = false; }, 1100);
        },
        setFilter(key) {
            if (!this.filtersOk && key !== 'none') { window.toast?.(trad('Les filtres ne sont pas pris en charge par ce navigateur.'), 'warning'); return; }
            this.filterKey = key; sessionStorage.setItem('lv_filter', key);
            this.cam?.setFilter(key);     // le filtre ne change que le dessin : aucune republication, aucune coupure
        },
        // ═════════════════════ studio : arrière-plan et son diffusé ═════════════════════
        studioMedia() { const m = (this.media ||= window.noReactive(new LiveMedia(() => this.mediaChanged()))); m.setMonitor(this.monitorOn); return m; },
        pickMedia(input) { this.studioMedia().unlock(); this.$refs[input].click(); },
        /** `from` : 'fond' (arrière-plan) ou 'studio' (jouer un son ou une vidéo). */
        async chooseMedia(event, from) {
            const file = event.target.files?.[0]; event.target.value = '';
            if (!file) return;
            const kind = mediaKind(file);
            if (!kind || (from === 'fond' && kind === 'audio') || (from === 'studio' && kind === 'image')) {
                window.toast?.(from === 'fond' ? trad('Choisissez une photo ou une vidéo.') : trad('Choisissez un son ou une vidéo.'), 'warning');
                return;
            }
            const media = this.studioMedia();
            try { kind === 'audio' ? await media.openAudio(file) : await media.openVisual(file, from); }
            catch { window.toast?.(trad('Ce fichier ne peut pas être lu sur cet appareil. Essayez un autre format (MP4, MP3, JPG).'), 'error'); return; }
            if (kind === 'audio') return;
            await this.applyBackdrop();
            if (!this.cam) window.toast?.(trad('Ce navigateur ne permet pas d\'afficher une image dans le live ; seul le son est diffusé.'), 'warning');
        },
        /** Une photo ou une vidéo du studio est-elle à montrer ? */
        studioImage() { return this.isHost && !!this.cam && !!this.media?.visual; },
        /** Pose la photo ou la vidéo du studio sur l'image envoyée (même piste : rien n'est republié). */
        async applyBackdrop() {
            const visual = this.media?.visual;
            // Hôte sans caméra (absente ou refusée) : on publie quand même l'image du studio
            if (visual && !this.cam && !this.camTrack && this.room && this.isHost && this.camPipeline) {
                try { await this.publishCamera(true); this.camOn = false; }
                catch (e) { console.warn('Studio', e); this.cam?.stop(); this.cam = null; this.camTrack = null; }
                return;
            }
            const cam = this.cam;
            if (!cam) return;
            if (!visual) { cam.setBackdrop(null); if (!this.camOn) await this.camTrack?.mute(); return; }
            cam.onCutoutError = () => this.cutoutFailed();
            cam.setBackdrop({ el: visual.el, mode: visual.mode });
            if (!this.camOn) await this.camTrack?.unmute();
            if (visual.mode !== 'derriere' || cam.cutout || cam.noPerson) return;
            window.toast?.(trad('Préparation de l\'arrière-plan…'), 'info');
            try { await cam.prepareCutout(); } catch { this.cutoutFailed(); }
        },
        cutoutFailed() {
            if (this.media?.visual?.mode !== 'derriere') return;
            window.toast?.(trad('Cet appareil ne peut pas vous placer devant l\'image : vous apparaissez en petit par-dessus.'), 'warning');
            this.setBackdropMode('petit');
        },
        setBackdropMode(mode) { if (!this.media?.visual) return; this.media.set('visual', 'mode', mode); this.applyBackdrop(); },
        removeMedia(slot) { this.media?.remove(slot); if (slot === 'visual') this.applyBackdrop(); },
        setVoiceOver(on) { this.voiceOver = !!on; this.mediaChanged(); },
        mediaChanged() {
            this.studio = this.media?.snapshot() || { visual: null, audio: null };
            this._sync = (this._sync || Promise.resolve()).then(() => this.mediaSync()).catch((e) => console.warn('Studio', e));
        },
        /** Le micro, la piste « studio » et la rediffusion suivent l'état du son. */
        async mediaSync() {
            if (!this.room) return;
            const audible = !!this.media?.audible;
            const keepMic = this.voiceOver;
            if (audible && !keepMic) {
                if (this.micOn) { this._micCut = true; this.mediaAudible = true; await this.enableMic(false); this.micOn = false; }
            } else if (this._micCut) {
                this._micCut = false; this.micOn = await this.enableMic(true);
            }
            this.mediaAudible = audible;
            if (audible && !this._mediaPub) {
                const { Track } = await import('livekit-client');
                this._mediaPub = window.noReactive(await this.room.localParticipant.publishTrack(this.media.track.clone(), {
                    source: Track.Source.ScreenShareAudio, name: 'studio', dtx: false, red: true, audioPreset: { maxBitrate: 64_000 },
                }));
            } else if (this._mediaPub) {
                audible ? await this._mediaPub.unmute() : await this._mediaPub.mute();
            }
            this.applyMic();    // le téléphone joue (ou ne joue plus) un son : anti-écho ajusté
            // La rediffusion garde aussi ce son : un seul nouveau segment, au premier son diffusé
            if (audible && this.recorder?.active && !this._recMedia) { this._recMedia = true; await this.switchRec(this.recMode); }
        },
        thumbLoop() {
            const snap = async () => {
                if (this.status !== 'live') return;
                const blob = this.cam ? await this.cam.snapshot() : await videoSnapshot(this.$refs.stage?.querySelector('video'));
                if (!blob) return;
                const fd = new FormData(); fd.append('image', blob, 'live.jpg');
                await fetch(`/live/${this.id}/thumbnail`, { method: 'POST', headers: { 'X-CSRF-TOKEN': window.csrfToken, Accept: 'application/json' }, body: fd, credentials: 'same-origin' }).catch(() => {});
            };
            setTimeout(snap, 6000);
            this._thumb = setInterval(snap, 90000);
        },

        async start() {
            const { ok, data } = await postJson(`/live/${this.id}/start`);
            if (ok) { this.status = 'live'; await this.connect(); } else this.error = data.message || trad('Démarrage impossible.');
        },
        async end() {
            if (!window.confirm(trad('Terminer ce live ?'))) return;
            if (this.recorder) { clearInterval(this._recWatch); window.toast?.(trad('Envoi de l\'enregistrement…'), 'info'); await this.recorder.stop(); this.stopRecordingTools(); }
            const { ok, data } = await postJson(`/live/${this.id}/end`);
            if (!ok) { window.toast?.(data.message || trad('Impossible de terminer le live'), 'error'); return; }
            clearInterval(this._thumb);
            this.summary = data.summary; this.status = 'ended'; this.ended = true; this.panel = 'summary';
            this.media?.close(); this.media = null; this.studio = { visual: null, audio: null };
            this.cam?.stop(); await this.disconnect();
        },
        fmtDuration(s) { s = Number(s) || 0; const h = Math.floor(s / 3600), m = Math.floor((s % 3600) / 60), r = s % 60; return (h ? h + ' h ' : '') + (m || h ? m + ' min ' : '') + (h ? '' : r + ' s'); },

        /** Après le live : rediffuser, garder pour soi ou supprimer. Sans choix, l'enregistrement reste privé. */
        replayChoice: '',
        async choisirRediffusion(choix) {
            if (choix === 'supprime' && !window.confirm(trad('Supprimer définitivement cet enregistrement ? Il sera impossible de le récupérer.'))) return;
            try {
                if (choix === 'supprime') await window.act(`/live/${this.id}/rediffusion`, 'DELETE');
                else await window.act(`/live/${this.id}/rediffusion`, 'PATCH', { publish: choix === 'publie' });
                this.replayChoice = choix;
            } catch {}
        },

        async saveSettings() {
            const f = this.settingsForm; const body = { slow_mode_seconds: Number(f.slow), goal_label: f.goal_label || null, goal_amount: f.goal_amount ? Number(f.goal_amount) : null };
            try { const d = await window.act(`/live/${this.id}/settings`, 'PATCH', body); this.applySnapshot(d); window.toast?.(trad('Réglages enregistrés'), 'success'); this.panel = null; } catch {}
        },
        async toggleSetting(key) {
            const next = !this[key === 'allow_comments' ? 'allowComments' : 'allowReactions'];
            try { const d = await window.act(`/live/${this.id}/settings`, 'PATCH', { [key]: next }); this.applySnapshot(d); } catch {}
        },
        // Match en direct : 2 joueurs (l'hôte et un invité) ou 4 (l'hôte et trois invités)
        battlePick(id) {
            const i = this.battleForm.opponents.indexOf(id);
            if (i >= 0) this.battleForm.opponents.splice(i, 1);
            else if (this.battleForm.opponents.length < 3) this.battleForm.opponents.push(id);
            else window.toast?.(trad('Un match se joue à 2 ou à 4 : trois adversaires au maximum.'), 'info');
        },
        get battleSides() { return this.battle?.sides?.length ? this.battle.sides : (this.battle ? [this.battle.host, this.battle.opponent] : []); },
        battleSidePct(c) { const t = this.battleSides.reduce((n, s) => n + (s.score || 0), 0); return t ? Math.round((c.score || 0) / t * 100) : Math.round(100 / Math.max(1, this.battleSides.length)); },
        battleLeader() { const s = [...this.battleSides].sort((a, b) => (b.score || 0) - (a.score || 0)); return s[0] && s[0].score > (s[1]?.score || 0) ? s[0] : null; },
        async startBattle() {
            if (!this.battleForm.opponents.length) { window.toast?.(trad('Choisissez au moins une personne sur scène.'), 'warning'); return; }
            try { const b = await window.act(`/live/${this.id}/battle`, 'POST', { opponent_ids: this.battleForm.opponents.map(Number), duration: Number(this.battleForm.duration), repeat: !!this.battleForm.repeat }); this.setBattle(b); this.panel = null; } catch {}
        },
        async endBattle() { try { const b = await window.act(`/live/${this.id}/battle/end`, 'POST'); this.setBattle(b); this.panel = null; } catch {} },

        async inviteFriend(userId, name) {
            if (!userId) return;
            const { ok, data } = await postJson(`/live/${this.id}/invite`, { user_id: Number(userId) });
            if (ok) { if (!this.guests.find(g => g.id == userId)) this.guests.push({ id: Number(userId), name, status: 'invited' }); window.toast?.(trad('Invitation envoyée'), 'success'); }
            else window.toast?.(data.message || trad('Invitation impossible'), 'error');
        },
        async removeGuest(userId) { const { ok } = await postJson(`/live/${this.id}/guests/${userId}/remove`); if (ok) this.guests = this.guests.filter(g => g.id !== userId); },
        /** Ma demande vient d'être acceptée : je monte sur scène tout de suite, sans rien cliquer de plus. */
        async joinStage() {
            if (this.isHost || this.role === 'guest' || this.invite?.status !== 'requested') return;
            this.invite = { status: 'joined' };
            await this.passerSurScene();
        },
        async acceptInvite() {
            const { ok, data } = await postJson(`/live/${this.id}/guest/accept`);
            if (!ok) { this.error = data.message || trad('Invitation expirée.'); return; }
            this.invite = { status: 'joined' }; await this.passerSurScene();
        },
        /**
         * Je monte sur scène sans quitter la salle : ce que j'entends continue, sans coupure ni écran noir. Si le serveur
         * vidéo ne m'a pas donné la parole à temps, on se reconnecte.
         */
        passerSurScene() {
            window.toast?.(trad('Vous êtes sur scène. Si vous n\'entendez plus, touchez « Son ».'), 'success');
            return this._queue(async () => {
                const room = this.room;
                if (room && this.role === 'guest') return;      // la connexion en cours publie déjà
                if (room && await this.droitDeParler(room) && this.room === room) {
                    this.role = 'guest';
                    try { await this.startPublishing(); return; } catch (e) { console.warn('Scène', e); }
                }
                await this.disconnect(); await this._connect();
            });
        },
        droitDeParler(room) {
            const ok = () => !!room.localParticipant.permissions?.canPublish;
            if (room.state !== 'connected') return false;
            if (ok()) return true;
            return new Promise((resolve) => {
                const fin = () => { clearTimeout(delai); room.off('participantPermissionsChanged', voir); resolve(ok()); };
                const voir = () => { if (ok()) fin(); };
                const delai = setTimeout(fin, 4000);
                room.on('participantPermissionsChanged', voir);
            });
        },
        async declineInvite() {
            await postJson(`/live/${this.id}/guest/decline`);
            const wasGuest = this.role === 'guest'; this.invite = null;
            if (wasGuest) { this.role = 'viewer'; await this.reconnect(); }
        },
        async leaveStage() { if (window.confirm(trad('Descendre de la scène ?'))) await this.declineInvite(); },

        // ── Monter sur scène : demandes, invitations, disposition ──
        get requests() { return this.guests.filter(g => g.status === 'requested'); },
        get canAskToJoin() { return !this.isHost && this.status === 'live' && this.role === 'viewer' && this.allowJoinRequests && !this.invite; },
        async askToJoin() {
            if (this.reqBusy) return; this.reqBusy = true;
            const { ok, data } = await postJson(`/live/${this.id}/guest/request`);
            this.reqBusy = false;
            if (ok) { this.invite = { status: data.status || 'requested' }; if (data.status === 'requested') window.toast?.('Demande envoyée à l\'hôte', 'success'); }
            else window.toast?.(data.message || trad('Demande impossible'), 'error');
        },
        async cancelRequest() { await postJson(`/live/${this.id}/guest/decline`); this.invite = null; window.toast?.(trad('Demande annulée'), 'info'); },
        async answerRequest(userId, action) {
            const { ok, data } = await postJson(`/live/${this.id}/guests/${userId}/answer`, { action });
            if (!ok) { window.toast?.(data.message || trad('Action impossible'), 'error'); if (data.message) this.guests = this.guests.filter(g => g.id !== userId); return; }
            if (action === 'accept') { const g = this.guests.find(x => x.id === userId); if (g) g.status = 'joined'; window.toast?.(trad('La personne monte sur scène'), 'success'); }
            else this.guests = this.guests.filter(g => g.id !== userId);
        },
        // Appui sur une place libre : l'hôte (ou un modérateur) ouvre la liste d'invitation, un spectateur demande à monter.
        async loadInvitables() {
            this.invLoading = true;
            const { ok, data } = await api(`/live/${this.id}/invitables?q=${encodeURIComponent(this.invQuery)}`);
            this.invLoading = false; if (ok) this.invitables = data.users || [];
        },
        searchInvitables() { clearTimeout(this._invT); this._invT = setTimeout(() => this.loadInvitables(), 250); },
        async openGuests() { this.panel = 'guests'; this.invQuery = ''; this.invPicked = []; await this.loadInvitables(); },
        // Invitation de plusieurs personnes d'un coup (cases cochées) : amis d'abord, puis les autres, sans limite
        get friendsList() { return this.invitables.filter(u => u.why === 'friend'); },
        get othersList() { return this.invitables.filter(u => u.why === 'viewer' || u.why === 'other'); },
        get selectable() { return this.invitables.filter(u => !u.state); },
        isPicked(u) { return this.invPicked.includes(u.id); },
        togglePick(u) { if (u.state) return; this.invPicked = this.isPicked(u) ? this.invPicked.filter(i => i !== u.id) : [...this.invPicked, u.id]; },
        pickAll(list) { const ids = list.filter(u => !u.state).map(u => u.id); const all = ids.every(i => this.invPicked.includes(i)); this.invPicked = all ? this.invPicked.filter(i => !ids.includes(i)) : [...new Set([...this.invPicked, ...ids])]; },
        async inviteSelected() {
            const ids = [...this.invPicked]; if (!ids.length || this.invSending) return;
            this.invSending = true;
            const { ok, data } = await postJson(`/live/${this.id}/invite`, { user_ids: ids });
            this.invSending = false;
            if (!ok) { window.toast?.(data.message || trad('Invitation impossible'), 'error'); return; }
            const done = data.ids || [];
            this.invitables.forEach(u => { if (done.includes(u.id)) { u.state = 'invited'; if (!this.guests.find(x => x.id === u.id)) this.guests.push({ id: u.id, name: u.name, status: 'invited' }); } });
            this.invPicked = this.invPicked.filter(i => !done.includes(i));
            window.toast?.(done.length > 1 ? done.length + trad(' invitations envoyées') : trad('Invitation envoyée'), 'success');
            if (Object.keys(data.skipped || {}).length) window.toast?.(trad('Certaines personnes ne peuvent pas être invitées.'), 'info');
        },
        async inviteUser(u) {
            const { ok, data } = await postJson(`/live/${this.id}/invite`, { user_id: u.id });
            if (ok) { u.state = 'invited'; const g = this.guests.find(x => x.id === u.id); if (g) g.status = 'invited'; else this.guests.push({ id: u.id, name: u.name, status: 'invited' }); window.toast?.(trad('Invitation envoyée à ') + u.name, 'success'); }
            else window.toast?.(data.message || trad('Invitation impossible'), 'error');
        },
        // ── Appui long sur un cadre : menu de l'hôte / des modérateurs ──
        canHoldTile(identity) {
            if (!this.canModerate && !this.isHost) return false;
            const id = Number(String(identity).replace(/^u/, ''));
            return id && id !== this.authId && (this.isHost || id !== this.hostId);
        },
        openTileMenu(identity, name) {
            const id = Number(String(identity).replace(/^u/, '')); if (!this.canHoldTile(identity)) return;
            const p = this.stage.find(x => x.id === id);
            this.tileMenu = { id, name: name || p?.name || 'Participant', isHostTile: id === this.hostId, isMod: this.modIds.includes(id), isFocus: this.layoutFocus === id, micLocked: !!p?.locks?.mic, camLocked: !!p?.locks?.cam, onStage: !!p && p.status === 'joined', busy: false };
            this.panel = 'tile';
        },
        async tileDo(action) {
            const m = this.tileMenu; if (!m || m.busy) return; m.busy = true;
            try {
                if (action === 'focus') { await this.setFocus(m.isFocus ? null : m.id); }
                else if (action === 'moderator') {
                    const { ok, data } = await postJson(`/live/${this.id}/moderators/${m.id}`);
                    if (!ok) { window.toast?.(data.message || trad('Action impossible'), 'error'); return; }
                    this.modIds = data.moderator ? [...new Set([...this.modIds, m.id])] : this.modIds.filter(i => i !== m.id);
                    window.toast?.(data.moderator ? `${m.name} est modérateur` : `${m.name} n'est plus modérateur`, 'success');
                } else if (action === 'mic' || action === 'cam') {
                    const allow = action === 'mic' ? m.micLocked : m.camLocked;
                    const { ok, data } = await postJson(`/live/${this.id}/guests/${m.id}/mute`, { kind: action, allow });
                    if (!ok) { window.toast?.(data.message || trad('Action impossible'), 'error'); return; }
                    const sp = this.stage.find(x => x.id === m.id); if (sp) sp.locks = { ...(sp.locks || {}), [action]: !allow };
                    window.toast?.(allow ? `${m.name} peut de nouveau rallumer ${action === 'mic' ? 'son micro' : 'sa caméra'}` : (action === 'mic' ? `Micro de ${m.name} coupé et verrouillé` : `Caméra de ${m.name} coupée et verrouillée`), 'success');
                } else if (action === 'remove') {
                    const { ok, data } = await postJson(`/live/${this.id}/guests/${m.id}/remove`);
                    if (!ok) { window.toast?.(data.message || trad('Action impossible'), 'error'); return; }
                    this.guests = this.guests.filter(g => g.id !== m.id); window.toast?.(`${m.name} a quitté la scène`, 'success');
                }
                this.panel = null; this.tileMenu = null;
            } finally { if (this.tileMenu) this.tileMenu.busy = false; }
        },
        async setLayout(layout) { try { const d = await window.act(`/live/${this.id}/settings`, 'PATCH', { layout }); this.applySnapshot(d); } catch {} },
        async setFocus(userId) { const i = this.stage.findIndex(p => p.id === (userId || this.hostId)); if (i > 0) await this.makeLead(i); else if (i < 0) { try { const d = await window.act(`/live/${this.id}/settings`, 'PATCH', { layout_focus: userId }); this.applySnapshot(d); } catch {} } },
        async toggleRequests() { try { const d = await window.act(`/live/${this.id}/settings`, 'PATCH', { allow_join_requests: !this.allowJoinRequests }); this.applySnapshot(d); } catch {} },
    }));

    /** Studio de préparation : aperçu caméra avec filtres, titre, confidentialité, objectif, compte à rebours 3-2-1. */
    /** Invitations à monter sur scène : bandeau affiché sur toutes les pages tant qu'on n'a ni accepté ni refusé (interrogé toutes les 20 s). */
    Alpine.data('liveInvites', () => ({
        items: [], busy: false, _t: null,
        init() {
            this.load();
            this._t = setInterval(() => { if (!document.hidden) this.load(); }, 20000);
            document.addEventListener('visibilitychange', () => { if (!document.hidden) this.load(); });
        },
        async load() { try { const { ok, data } = await api('/live/invitations'); if (ok) this.items = data.invitations || []; } catch { /* sans réseau : au prochain passage */ } },
        async accept(i) {
            this.busy = true;
            const { ok, data } = await postJson(`/live/${i.live_id}/guest/accept`);
            this.busy = false;
            if (!ok) { window.toast?.(data.message || trad('Invitation expirée.'), 'error'); this.items = this.items.filter(x => x.live_id !== i.live_id); return; }
            window.location.href = i.url;
        },
        async decline(i) {
            this.busy = true; await postJson(`/live/${i.live_id}/guest/decline`); this.busy = false;
            this.items = this.items.filter(x => x.live_id !== i.live_id);
        },
    }));

    /** Visiteur sans compte : regarde et écoute (jeton « spectateur seul »), compteurs et chat en lecture seule, toute action demande la connexion. */
    Alpine.data('liveGuest', (cfg) => ({
        id: cfg.id, hostId: cfg.hostId, status: cfg.status, ready: cfg.ready,
        room: null, connection: 'idle', tiles: 0, slotN: 0, stage: cfg.snapshot?.stage || [], layout: cfg.snapshot?.layout || 'auto', audioBlocked: false, error: '',
        recovering: false, elsewhere: false, _link: null,
        viewers: cfg.snapshot?.viewers || 0, likes: cfg.snapshot?.likes || 0,
        // Boutique en direct : l'article mis en avant est visible aussi par les visiteurs sans compte
        product: cfg.snapshot?.product || null, productHidden: false,
        money(v, cur) { return new Intl.NumberFormat('fr-FR').format(Math.round(v || 0)) + ' ' + (cur || 'XOF'); },
        messages: (cfg.recent || []).map(m => ({ ...m, key: 'm' + m.id })),
        ...lienMixin(api),
        ...ecranMixin(api),

        async init() {
            this._poll = setInterval(() => { if (!document.hidden) this.refresh(); }, 10000);
            this.$nextTick(() => this.scrollChat());
            this._link = window.noReactive(liveLink({
                isLive: () => this.status === 'live' && this.ready,
                isUp: () => this.connection === 'connecting' || (!!this.room && this.room.state !== 'disconnected'),
                reconnect: async () => { await this.disconnect(); await this.connect(); },
                onState: (v) => { this.recovering = v; },
            }));
            this._watch = watchReception({
                room: () => (this.status === 'live' ? this.room : null),
                onStall: async () => { await this.disconnect(); await this.connect(); },
            });
            this.lienRecevoir(cfg.snapshot?.lien || null);
            if (this.status === 'live' && this.ready) await this.connect();
        },
        destroy() { this._watch?.(); this._link?.stop(); clearInterval(this._poll); this.lienFermer(); this.disconnect(); },
        fmt(n) { n = Number(n) || 0; if (n >= 1e6) return (n / 1e6).toFixed(1).replace('.0', '') + ' M'; if (n >= 1e4) return (n / 1e3).toFixed(1).replace('.0', '') + ' k'; return n.toLocaleString('fr-FR'); },
        scrollChat() { const c = this.$refs.chat; if (c) c.scrollTop = c.scrollHeight; },

        async connect() {
            if (this.room || !this.ready) return;
            this.error = ''; this.connection = 'connecting';
            const { ok, data } = await postJson(`/live/${this.id}/visiteur`);
            if (!ok) { this.connection = 'idle'; this.error = data.message || trad('Impossible de rejoindre le live.'); if (data.message && /termin/i.test(data.message)) this.status = 'ended'; return; }
            try {
                this.room = await lkOpen({
                    url: data.url, token: data.token, stage: this.$refs.stage, audioHost: this.$refs.audio, hostIdentity: 'u' + this.hostId, frames: true,
                    onScreen: (track, on) => this.ecranRecevoir(track, on),
                    onState: (k, v) => { if (k === 'tiles') { this.tiles = v; this.$nextTick(() => this.arrange()); } if (k === 'connection') this.connection = v; if (k === 'audio') this.audioBlocked = !v; },
                });
                const room = this.room;
                room.on('disconnected', (reason) => { if (this.room === room && reason !== COUPURE.FINI) this.disconnect().then(() => this._link?.retry()); });
                this._link?.awake();
            } catch (e) { this.error = lkErrorMessage(e); await this.disconnect(); this._link?.retry(); }
        },
        async disconnect() {
            const r = this.room; this.room = null;
            if (r) { try { await r.disconnect(); } catch {} }
            this.ecranOublier();
            if (this.$refs.stage) this.$refs.stage.querySelectorAll('.lk-tile').forEach(t => t.remove());
            this.tiles = 0; this.connection = 'idle';
        },
        async enableAudio() { await this.room?.startAudio().catch(() => {}); this.audioBlocked = !!this.room && !this.room.canPlaybackAudio; },
        get effLayout() { return this.layout; },
        get gridCols() { return null; },   // les colonnes sont gérées par les carrés (arrangeStage)
        hiddenN: 0, showAll: false,
        arrange() { const r = arrangeStage(this.$refs.stage, { roster: this.stage, hostId: this.hostId, layout: this.layout, connected: this.tiles > 0, showAll: this.showAll }); this.slotN = r.total; this.hiddenN = r.hidden; if (!r.hidden && this.showAll && !r.canExpand) this.showAll = false; },
        toggleAll() { this.showAll = !this.showAll; this.$nextTick(() => { this.arrange(); if (!this.showAll && this.$refs.stage) this.$refs.stage.scrollTop = 0; }); },

        async refresh() {
            const { ok, data } = await api(`/live/${this.id}/apercu`);
            if (!ok) return;
            const s = data.snapshot || {};
            if (Array.isArray(s.stage)) this.stage = s.stage; if (s.layout) this.layout = s.layout;
            this.$nextTick(() => this.arrange());
            this.viewers = s.viewers ?? this.viewers; this.likes = Math.max(this.likes, s.likes || 0);
            if (s.product !== undefined) this.product = s.product;
            if (s.lien !== undefined) this.lienRecevoir(s.lien);
            this.messages = (data.recent || []).map(m => ({ ...m, key: 'm' + m.id }));
            this.$nextTick(() => this.scrollChat());
            if (s.status === 'ended' && this.status !== 'ended') { this.status = 'ended'; this.lienFermer(); await this.disconnect(); }
        },
    })),

    Alpine.data('liveStudio', () => ({
        form: { title: '', description: '', privacy: 'public', scheduled_at: '', goal_label: '', goal_amount: '', slow_mode_seconds: 0, allow_comments: true, allow_reactions: true, record: false, allow_download: true },
        cam: null, camState: 'loading', camError: '', filters: FILTERS, filtersOk: filtersSupported(), filterKey: sessionStorage.getItem('lv_filter') || 'none',
        facing: sessionStorage.getItem('lv_facing') || 'user', more: false, countdown: 0, starting: false, err: '',
        mirror: true, zoom: 1, zoomOpen: false, zoomFlash: false, _pinch: null, dual: false, dualBusy: false, canDual: false,

        async init() {
            if (!this.filtersOk) this.filterKey = 'none';
            await this.openCamera();
        },
        destroy() { this.cam?.stop(); },

        async openCamera() {
            this.camState = 'loading'; this.camError = '';
            try {
                if (!navigator.mediaDevices?.getUserMedia) throw Object.assign(new Error('Votre navigateur ne permet pas d\'accéder à la caméra (HTTPS requis).'), { name: 'NotSupported' });
                this.cam?.stop();
                const m = sessionStorage.getItem('lv_mirror');
                this.cam = window.noReactive(new FilteredCamera({ facing: this.facing, filter: this.filterKey, mirror: m === null ? null : m === '1', zoom: Number(sessionStorage.getItem('lv_zoom')) || 1 }));
                await this.cam.start();
                this.mirror = this.cam.mirror; this.zoom = this.cam.zoom;
                this.$refs.preview.replaceChildren(this.cam.canvas);
                this.camState = 'ready';
                this.detectCams();
            } catch (e) { this.camState = 'error'; this.camError = lkErrorMessage(e); }
        },
        async flip() {
            if (!this.cam) return;
            try {
                this.facing = await this.cam.flip();
                this.mirror = this.cam.mirror; this.zoom = this.cam.zoom;
                sessionStorage.setItem('lv_facing', this.facing); sessionStorage.removeItem('lv_mirror'); sessionStorage.removeItem('lv_zoom');
            } catch { window.toast?.('Impossible de changer de caméra (cet appareil n\'en a peut-être qu\'une).', 'error'); }
        },
        async toggleDual() {
            if (!this.cam || this.dualBusy) return;
            this.dualBusy = true;
            try {
                const on = await this.cam.setDual(!this.dual);
                this.dual = on; sessionStorage.setItem('lv_dual', on ? '1' : '0');
                if (on) window.toast?.(trad('Deux caméras actives : touchez « Échanger » pour inverser.'), 'success');
            } catch (e) {
                this.dual = false; sessionStorage.setItem('lv_dual', '0');
                window.toast?.(e?.name === 'NotAllowedError' ? 'Autorisez l\'accès à la caméra pour utiliser les deux caméras.' : 'Cet appareil ne permet pas d\'utiliser les deux caméras en même temps. Utilisez « Retourner » pour passer de l\'une à l\'autre.', 'warning');
            } finally { this.dualBusy = false; }
        },
        swapCams() { if (this.cam?.dual) this.cam.swap(); },
        async detectCams() { this.canDual = (await FilteredCamera.cameraCount()) > 1; },
        toggleMirror() { if (!this.cam) return; this.mirror = !this.mirror; this.cam.setMirror(this.mirror); sessionStorage.setItem('lv_mirror', this.mirror ? '1' : '0'); },
        setZoom(z) {
            if (!this.cam) return;
            this.zoom = this.cam.setZoom(z); sessionStorage.setItem('lv_zoom', String(this.zoom));
            this.zoomFlash = true; clearTimeout(this._zf); this._zf = setTimeout(() => { this.zoomFlash = false; }, 1100);
        },
        pinchDistance(e) { const a = e.touches[0], b = e.touches[1]; return Math.hypot(a.clientX - b.clientX, a.clientY - b.clientY); },
        pinchStart(e) { if (e.touches.length === 2 && this.cam) this._pinch = { d0: this.pinchDistance(e), z0: this.zoom }; },
        pinchMove(e) { if (this._pinch && e.touches.length === 2) this.setZoom(this._pinch.z0 * this.pinchDistance(e) / Math.max(1, this._pinch.d0)); },
        pinchEnd() { this._pinch = null; },
        setFilter(k) {
            if (!this.filtersOk && k !== 'none') { window.toast?.(trad('Les filtres ne sont pas pris en charge par ce navigateur.'), 'warning'); return; }
            this.filterKey = k; this.cam?.setFilter(k); sessionStorage.setItem('lv_filter', k);
        },

        async go() {
            if (this.starting) return;
            this.err = ''; this.starting = true;
            if (!this.form.scheduled_at) {
                for (let n = 3; n > 0; n--) { this.countdown = n; await new Promise(r => setTimeout(r, 1000)); }
                this.countdown = 0;
            }
            const f = this.form;
            const body = {
                title: f.title || null, description: f.description || null, privacy: f.privacy, scheduled_at: f.scheduled_at || null,
                goal_label: f.goal_amount ? (f.goal_label || null) : null, goal_amount: f.goal_amount ? Number(f.goal_amount) : null,
                slow_mode_seconds: Number(f.slow_mode_seconds), allow_comments: !!f.allow_comments, allow_reactions: !!f.allow_reactions,
                record: !!f.record, allow_download: !!f.allow_download,
            };
            const { ok, data } = await postJson('/live', body);
            if (!ok) { this.starting = false; this.err = data.message || (data.errors ? Object.values(data.errors).flat()[0] : trad('Impossible de démarrer le live.')); return; }
            this.cam?.stop();
            window.location.href = data.url;
        },
    }));
}
