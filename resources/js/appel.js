/*
 * Page d'appel, façon WhatsApp.
 *
 * À deux, la voix et l'image passent DIRECTEMENT d'un téléphone à l'autre (WebRTC pair à pair) : c'est le chemin le
 * plus court, donc le moins de retard. Le serveur d'appels (LiveKit) transporte l'appel dès la première seconde,
 * pour que l'on s'entende tout de suite, sert à échanger les informations de liaison, et reste le secours quand les
 * deux réseaux refusent la liaison directe (ou la coupent : passage du Wi-Fi aux données mobiles).
 * En groupe, tout passe par le serveur.
 *
 * Le micro utilise le traitement du téléphone (écho, bruit, volume) : aucun filtre logiciel en plus, qui ajoutait
 * du retard et faisait hacher la voix sur les appareils modestes.
 */

const MICRO = { echoCancellation: true, noiseSuppression: true, autoGainControl: true, channelCount: 1 };
const DEBIT_VOIX = 40_000;

const camera = (facingMode) => {
    const eco = !!window.attasaEconomie?.();
    return { facingMode, width: { ideal: eco ? 640 : 960 }, height: { ideal: eco ? 360 : 540 }, frameRate: { ideal: 24 } };
};
const debitImage = (direct) => (window.attasaEconomie?.() ? 350_000 : (direct ? 1_200_000 : 700_000));
const capter = async (contraintes) => (await navigator.mediaDevices.getUserMedia(contraintes)).getTracks()[0];

/** La voix en double dans chaque paquet (RED) si l'appareil le permet ; sur téléphone, image codée par la puce (H.264). */
function preferer(transceivers) {
    const ordonner = (kind, rang) => {
        const tx = transceivers[kind];
        const codecs = window.RTCRtpReceiver?.getCapabilities?.(kind)?.codecs;
        if (!tx?.setCodecPreferences || !codecs) return;
        try { tx.setCodecPreferences([...codecs].sort((a, b) => rang(a.mimeType.toLowerCase()) - rang(b.mimeType.toLowerCase()))); }
        catch { /* l'ordre par défaut convient */ }
    };
    ordonner('audio', (m) => (m === 'audio/red' ? 0 : m === 'audio/opus' ? 1 : 2));
    if (/Android|iPhone|iPad|iPod/.test(navigator.userAgent)) ordonner('video', (m) => (m === 'video/h264' ? 0 : 1));
}

export function registerAppel(Alpine, { postJson, lkOpen, lkErrorMessage, sons, fermerNotificationAppel }) {
    Alpine.data('callRoom', (cfg) => {
        // Objets WebRTC et LiveKit : hors de la réactivité d'Alpine
        const s = {
            salle: null, fini: false, local: { audio: null, video: null }, relais: { audio: null, video: null },
            d: null, n: 0, essais: 0, bonjour: null, suivi: null, delai: null, chrono: null, mesure: null, veille: null,
            rtt: 0, directVu: false, etatRecu: false,
        };

        return {
            id: cfg.id, type: cfg.type, duo: cfg.duo, status: 'connecting', error: '', endReason: '',
            muted: false, videoOff: cfg.type !== 'video', sharing: false, avant: true, duration: 0, remote: 0,
            voie: 'relais', reconnexion: false, sonBloque: false, barre: true, echange: false, coin: 'hd',
            imageLocale: false, imageDistante: false, peerCam: cfg.type === 'video', peerMuet: false, _doigt: null,

            async init() {
                if (window.Echo && window.authUserId) {
                    window.Echo.private(`user.${window.authUserId}`).listen('.CallStatusChanged', async (e) => {
                        if (e.call_id !== this.id) return;
                        if (['ended', 'missed', 'declined'].includes(e.status)) await this.finish(e.status);
                        else if (e.status === 'active' && this.status === 'ringing') { this.silence(); this.status = 'connecting'; }
                    });
                }
                window.addEventListener('pagehide', () => {
                    if (s.fini) return;
                    const fd = new FormData(); fd.append('_token', window.csrfToken);
                    Object.entries(this.bilan()).forEach(([k, v]) => fd.append(k, v));
                    navigator.sendBeacon(`/calls/${this.id}/end`, fd);
                });
                ['pointerdown', 'keydown'].forEach(ev => window.addEventListener(ev, () => sons.debloquer(), { passive: true }));
                document.addEventListener('visibilitychange', () => { if (!document.hidden) this.resterAllume(); });

                if (cfg.answer) {   // arrivée par le bouton « Décrocher » de la notification
                    fermerNotificationAppel(this.id);
                    const { ok, data } = await postJson(`/calls/${this.id}/join`);
                    if (!ok) { this.status = 'error'; this.error = data.message || trad('Appel terminé'); return; }
                }
                if (cfg.initiator) this.attendre();
                this.resterAllume();
                await this.connect();
            },

            /** L'écran ne s'éteint pas pendant l'appel. */
            async resterAllume() {
                if (s.fini) return;
                try { s.veille = await navigator.wakeLock?.request('screen'); } catch { /* facultatif */ }
            },

            /** Celui qui appelle entend que ça sonne ; au bout de 45 s sans réponse, l'appel s'arrête. */
            attendre() {
                sons.jouer('retour');
                s.delai = setTimeout(async () => {
                    if (this.remote > 0 || s.fini) return;
                    await postJson(`/calls/${this.id}/end`);
                    await this.finish('missed');
                }, 45000);
                // Filet de sécurité sans temps réel : apprendre quand même que l'appel a été refusé
                s.suivi = setInterval(async () => {
                    try {
                        const r = await fetch(`/calls/${this.id}/status`, { headers: { Accept: 'application/json' } });
                        const d = r.ok ? await r.json() : null;
                        if (d && ['ended', 'missed', 'declined'].includes(d.status)) await this.finish(d.status);
                    } catch { /* hors ligne : on réessaiera */ }
                }, 3000);
            },

            silence() {
                sons.arreter('retour');
                clearTimeout(s.delai); clearInterval(s.suivi);
                s.delai = s.suivi = null;
            },

            async connect() {
                // Caméra et micro s'ouvrent pendant que le serveur répond : on se voit tout de suite
                const medias = this.duo ? this.ouvrirMedias() : null;
                medias?.catch(() => {});
                const { ok, data } = await postJson(`/calls/${this.id}/token`, cfg.roomToken ? { room: cfg.roomToken } : {});
                if (!ok) { this.echec(data.message || trad('Impossible de rejoindre l\'appel.')); return; }
                try {
                    if (this.duo) { await medias; await this.connecterDeux(data); } else await this.connecterGroupe(data);
                    if (s.fini) return;   // l'appel a été refusé ou coupé pendant la connexion
                    if (cfg.initiator && this.remote === 0) { this.status = 'ringing'; sons.jouer('retour'); }   // le micro autorisé permet désormais le son
                    else if (this.remote === 0) this.status = 'attente';
                    this.present();
                } catch (e) {
                    this.echec(lkErrorMessage(e));
                }
            },

            echec(message) {
                if (s.fini) return;
                this.silence();
                this.status = 'error'; this.error = message;
                this.liberer();
            },

            async ouvrirMedias() {
                const micro = await capter({ audio: MICRO });
                if (s.fini) { micro.stop(); return; }
                micro.contentHint = 'speech';
                s.local.audio = micro;
                if (this.type !== 'video') return;
                try {
                    const image = await capter({ video: camera('user') });
                    if (s.fini) { image.stop(); return; }
                    s.local.video = image;
                    this.rendre();
                } catch (e) {
                    this.videoOff = true;   // pas de caméra : l'appel continue à la voix
                    window.toast?.(trad('Caméra indisponible : l\'appel continue à la voix.'), 'error');
                }
            },

            async connecterDeux(data) {
                if (s.fini) return;
                const { Room, RoomEvent } = await import('livekit-client');
                // singlePeerConnection: false : notre serveur d'appels ne connaît pas l'autre mode, l'essayer d'abord retardait la connexion
                const salle = new Room({ adaptiveStream: false, dynacast: false, stopLocalTrackOnUnpublish: false, singlePeerConnection: false });
                s.salle = salle;
                // « Coupé » vu par le serveur : seulement pour une ancienne version de l'application. La nôtre dit elle-même
                // ce qui est allumé ; pendant la liaison directe, son envoi au serveur est en pause sans que rien soit coupé.
                const etatServeur = (pub) => {
                    if (!s.etatRecu) { if (pub.kind === 'video') this.peerCam = !pub.isMuted; else this.peerMuet = pub.isMuted; }
                    this.rendre();
                };
                salle.on(RoomEvent.TrackSubscribed, (piste, pub) => {
                    s.relais[piste.kind] = piste.mediaStreamTrack;
                    etatServeur(pub);
                });
                salle.on(RoomEvent.TrackUnsubscribed, (piste) => {
                    if (s.relais[piste.kind] === piste.mediaStreamTrack) s.relais[piste.kind] = null;
                    this.rendre();
                });
                const coupe = (pub, qui) => { if (qui && qui !== salle.localParticipant) etatServeur(pub); };
                salle.on(RoomEvent.TrackMuted, coupe);
                salle.on(RoomEvent.TrackUnmuted, coupe);
                salle.on(RoomEvent.ParticipantConnected, () => this.present());
                salle.on(RoomEvent.ParticipantDisconnected, () => { this.remote = salle.remoteParticipants.size; this.abandonner(false); });
                salle.on(RoomEvent.DataReceived, (octets, _qui, _type, sujet) => {
                    if (sujet !== 'appel') return;
                    let m; try { m = JSON.parse(new TextDecoder().decode(octets)); } catch { return; }
                    this.recevoir(m).catch((e) => { console.warn('Liaison directe impossible', e); this.abandonner(true); });
                });
                salle.on(RoomEvent.Reconnecting, () => { if (this.voie !== 'direct') this.reconnexion = true; });
                salle.on(RoomEvent.Reconnected, () => { this.reconnexion = false; this.appliquerVoie(); });
                salle.on(RoomEvent.Disconnected, () => this.perdu());

                await salle.connect(data.url, data.token);
                if (s.fini) { salle.disconnect().catch(() => {}); return; }
                await this.publier(s.local.audio);
                if (s.local.video) await this.publier(s.local.video);
                this.remote = salle.remoteParticipants.size;
                this.rendre();
            },

            /** Envoi par le serveur (mis en pause tant que la liaison directe fonctionne). */
            async publier(piste) {
                if (!piste || !s.salle) return;
                const { Track } = await import('livekit-client');
                const options = piste.kind === 'audio'
                    ? { source: Track.Source.Microphone, audioPreset: { maxBitrate: DEBIT_VOIX, priority: 'high' }, dtx: false, red: true }
                    : { source: Track.Source.Camera, simulcast: false, videoEncoding: { maxBitrate: debitImage(false), maxFramerate: 24 } };
                const pub = await s.salle.localParticipant.publishTrack(piste, options);
                if (this.voie === 'direct') await pub.track?.pauseUpstream();
            },

            publication(kind) {
                return [...(s.salle?.localParticipant.trackPublications.values() || [])].find((p) => p.kind === kind);
            },

            async connecterGroupe(data) {
                s.salle = await lkOpen({
                    tuning: 'call', duo: false,
                    url: data.url, token: data.token, stage: this.$refs.stage, audioHost: this.$refs.audio,
                    onState: (k, v) => { if (k === 'audio') this.sonBloque = !v; if (k === 'connection' && v === 'disconnected') this.finish('ended'); },
                    onRemote: () => this.present(),
                });
                if (s.fini) { s.salle.disconnect().catch(() => {}); return; }
                await s.salle.localParticipant.setMicrophoneEnabled(true);
                if (this.type === 'video') await s.salle.localParticipant.setCameraEnabled(true);
                this.remote = s.salle.remoteParticipants.size;
            },

            /** En groupe : toucher une personne l'agrandit, la toucher encore la remet à sa place. */
            vedette(e) {
                const cadre = e.target.closest('.lk-tile');
                if (!cadre) { this.barre = !this.barre; return; }
                const grand = !cadre.classList.contains('ap-vedette');
                this.$refs.stage.querySelectorAll('.ap-vedette').forEach((c) => c.classList.remove('ap-vedette'));
                cadre.classList.toggle('ap-vedette', grand);
            },

            present() {
                if (s.fini || !s.salle) return;
                this.remote = s.salle.remoteParticipants.size;
                if (this.remote === 0) return;
                this.silence();
                this.status = 'active';
                if (!s.chrono) s.chrono = setInterval(() => this.duration++, 1000);
                if (!this.duo) return;
                this.envoyerEtat();
                if (!cfg.caller) this.saluer();
            },

            // ───────── Liaison directe ─────────

            envoyer(message) {
                s.salle?.localParticipant.publishData(new TextEncoder().encode(JSON.stringify(message)), { reliable: true, topic: 'appel' }).catch(() => {});
            },
            envoyerEtat() { if (this.duo) this.envoyer({ t: 'etat', mic: !this.muted, cam: !this.videoOff || this.sharing }); },

            /** La personne appelée dit « je suis prête » ; celle qui appelle propose alors la liaison. */
            saluer() {
                if (!cfg.direct || !window.RTCPeerConnection || s.d) return;
                clearInterval(s.bonjour);
                let essais = 0;
                const dire = () => { if (s.fini || s.d || ++essais > 8) clearInterval(s.bonjour); else this.envoyer({ t: 'bonjour' }); };
                dire();
                s.bonjour = setInterval(dire, 1500);
            },

            async recevoir(m) {
                if (s.fini) return;
                if (m.t === 'etat') { s.etatRecu = true; this.peerMuet = !m.mic; this.peerCam = !!m.cam; this.rendre(); return; }
                if (!cfg.direct || !window.RTCPeerConnection) return;
                if (m.t === 'bonjour') {
                    this.envoyerEtat();
                    if (cfg.caller && !s.d) await this.proposer();
                } else if (m.t === 'offre' && !cfg.caller) {
                    await this.accepterOffre(m);
                } else if (m.t === 'relais') {
                    this.abandonner(false);
                } else if (s.d && m.n === s.d.n) {
                    const d = s.d;
                    if (m.t === 'reponse' && d.pc.signalingState === 'have-local-offer') {
                        await d.pc.setRemoteDescription({ type: 'answer', sdp: m.sdp });
                        await this.viderCandidats(d);
                    } else if (m.t === 'ice') {
                        if (d.pc.remoteDescription) await d.pc.addIceCandidate(m.c).catch(() => {});
                        else d.candidats.push(m.c);
                    } else if (m.t === 'pret') {
                        d.pairPret = true;
                        this.basculer(d);
                    }
                }
            },

            creerDirect(n) {
                const pc = new RTCPeerConnection({ iceServers: cfg.stun.map((urls) => ({ urls })), bundlePolicy: 'max-bundle' });
                const d = { n, pc, tx: {}, distant: { audio: null, video: null }, candidats: [], connecte: false, pairPret: false };
                pc.onicecandidate = (e) => { if (e.candidate && s.d === d) this.envoyer({ t: 'ice', n, c: e.candidate.toJSON() }); };
                pc.ontrack = (e) => { d.distant[e.track.kind] = e.track; if (this.voie === 'direct') this.rendre(); };
                pc.onconnectionstatechange = () => this.etatDirect(d);
                d.limite = setTimeout(() => { if (s.d === d && !d.connecte) this.abandonner(true); }, 15000);
                s.d = d;
                return d;
            },

            async proposer() {
                const d = this.creerDirect(++s.n);
                // L'image a sa place même en appel audio : allumer la caméra ne demande pas de refaire la liaison
                d.tx.audio = d.pc.addTransceiver(s.local.audio || 'audio', { direction: 'sendrecv' });
                d.tx.video = d.pc.addTransceiver(s.local.video || 'video', { direction: 'sendrecv' });
                preferer(d.tx);
                await d.pc.setLocalDescription(await d.pc.createOffer());
                if (s.d === d) this.envoyer({ t: 'offre', n: d.n, sdp: d.pc.localDescription.sdp });
            },

            async accepterOffre(m) {
                this.fermerDirect();
                clearInterval(s.bonjour);
                const d = this.creerDirect(m.n);
                await d.pc.setRemoteDescription({ type: 'offer', sdp: m.sdp });
                for (const tx of d.pc.getTransceivers()) {
                    const kind = tx.receiver.track.kind;
                    d.tx[kind] = tx;
                    d.distant[kind] = tx.receiver.track;
                    tx.direction = 'sendrecv';
                    await tx.sender.replaceTrack(s.local[kind]);
                }
                preferer(d.tx);
                await this.viderCandidats(d);
                await d.pc.setLocalDescription(await d.pc.createAnswer());
                if (s.d === d) this.envoyer({ t: 'reponse', n: d.n, sdp: d.pc.localDescription.sdp });
            },

            async viderCandidats(d) {
                for (const c of d.candidats.splice(0)) await d.pc.addIceCandidate(c).catch(() => {});
            },

            etatDirect(d) {
                if (s.d !== d) return;
                const etat = d.pc.connectionState;
                clearTimeout(d.coupure);
                if (etat === 'connected') {
                    d.connecte = true;
                    this.envoyer({ t: 'pret', n: d.n });
                    this.basculer(d);
                } else if (etat === 'failed') {
                    this.abandonner(true);
                } else if (etat === 'disconnected') {
                    d.coupure = setTimeout(() => { if (s.d === d && d.pc.connectionState !== 'connected') this.abandonner(true); }, 2500);
                }
            },

            /** Les deux côtés reçoivent en direct : l'envoi par le serveur s'arrête. */
            basculer(d) {
                if (s.d !== d || !d.connecte || !d.pairPret || this.voie === 'direct') return;
                this.voie = 'direct';
                this.reconnexion = false;
                s.directVu = true;
                this.appliquerVoie();
                this.regler(d);
                this.mesurer(d);
            },

            appliquerVoie() {
                for (const pub of s.salle?.localParticipant.trackPublications.values() || []) {
                    (this.voie === 'direct' ? pub.track?.pauseUpstream() : pub.track?.resumeUpstream())?.catch?.(() => {});
                }
                if (this.duo) this.rendre();
            },

            regler(d) {
                const fixer = (tx, encodage, extra = {}) => {
                    if (!tx) return;
                    const p = tx.sender.getParameters();
                    if (!p.encodings?.length) return;
                    Object.assign(p.encodings[0], encodage);
                    tx.sender.setParameters(Object.assign(p, extra)).catch(() => {});
                };
                fixer(d.tx.audio, { maxBitrate: DEBIT_VOIX, priority: 'high', networkPriority: 'high' });
                fixer(d.tx.video, { maxBitrate: debitImage(true) }, { degradationPreference: 'balanced' });
            },

            mesurer(d) {
                clearInterval(s.mesure);
                const lire = async () => {
                    const stats = await d.pc.getStats().catch(() => null);
                    stats?.forEach((r) => { if (r.type === 'candidate-pair' && r.nominated && r.currentRoundTripTime !== undefined) s.rtt = Math.round(r.currentRoundTripTime * 1000); });
                };
                setTimeout(lire, 1500);
                s.mesure = setInterval(lire, 5000);
            },

            fermerDirect() {
                const d = s.d;
                if (!d) return false;
                s.d = null;
                clearTimeout(d.limite); clearTimeout(d.coupure); clearInterval(s.mesure);
                d.pc.close();
                return true;
            },

            /** Retour par le serveur ; la personne qui appelle retente la liaison directe un peu plus tard (réseau changé). */
            abandonner(prevenir) {
                if (!this.fermerDirect()) return;
                if (prevenir) this.envoyer({ t: 'relais' });
                this.voie = 'relais';
                this.appliquerVoie();
                if (cfg.caller && s.essais++ < 2) {
                    setTimeout(() => { if (!s.fini && !s.d && this.remote > 0) this.proposer().catch(() => this.abandonner(true)); }, 6000);
                }
            },

            // ───────── Affichage ─────────

            poser(element, piste, son = false) {
                if (!element) return;
                const actuelle = element.srcObject?.getTracks?.()[0] || null;
                if (actuelle !== (piste || null)) element.srcObject = piste ? new MediaStream([piste]) : null;
                if (piste && element.paused) element.play().catch(() => { if (son) this.sonBloque = true; });
            },

            rendre() {
                if (s.fini || !this.duo) return;
                const source = this.voie === 'direct' && s.d ? s.d.distant : s.relais;
                this.poser(this.$refs.distantVideo, source.video);
                this.poser(this.$refs.distantAudio, source.audio, true);
                this.poser(this.$refs.localVideo, s.local.video);
                this.imageDistante = !!source.video && this.peerCam;
                this.imageLocale = !!s.local.video;
            },

            get modeVideo() { return this.type === 'video' || this.imageLocale || this.imageDistante; },
            /** Avant la réponse on se voit en grand ; ensuite l'autre est en grand, soi en petit, et un toucher les échange. */
            get localEnGrand() { return this.status !== 'active' || this.echange; },
            get vueLocale() {
                if (!this.modeVideo) return 'ap-cache';
                if (this.status !== 'active') return 'ap-grand';
                return this.echange ? 'ap-grand' : 'ap-petit ap-coin-' + this.coin;
            },
            get vueDistante() {
                if (!this.modeVideo || this.status !== 'active') return 'ap-cache';
                return this.echange ? 'ap-petit ap-coin-' + this.coin : 'ap-grand';
            },

            saisir(e) {
                if (!e.currentTarget.classList.contains('ap-petit')) return;
                this._doigt = { x: e.clientX, y: e.clientY };
                e.currentTarget.setPointerCapture?.(e.pointerId);
            },
            /** Petite fenêtre : un toucher l'agrandit, un glissement la pose dans un autre coin. */
            lacher(e) {
                const depart = this._doigt; this._doigt = null;
                if (!depart) { this.barre = !this.barre; return; }
                if (Math.hypot(e.clientX - depart.x, e.clientY - depart.y) < 20) { this.echange = !this.echange; return; }
                this.coin = (e.clientY < window.innerHeight / 2 ? 'h' : 'b') + (e.clientX < window.innerWidth / 2 ? 'g' : 'd');
            },

            // ───────── Boutons ─────────

            async toggleMute() {
                this.muted = !this.muted;
                if (!this.duo) { await s.salle?.localParticipant.setMicrophoneEnabled(!this.muted); return; }
                if (s.local.audio) s.local.audio.enabled = !this.muted;
                this.envoyerEtat();
            },

            /** Remplace l'image envoyée (caméra, autre caméra, écran, ou rien) sur les deux chemins. */
            async remplacerImage(piste) {
                const ancienne = s.local.video;
                s.local.video = piste;
                await s.d?.tx.video?.sender.replaceTrack(piste).catch(() => {});
                const pub = this.publication('video');
                if (piste && pub?.track) await pub.track.replaceTrack(piste, true);
                else if (piste) await this.publier(piste);
                else if (pub?.track) await s.salle.localParticipant.unpublishTrack(pub.track, false);
                if (ancienne && ancienne !== piste) ancienne.stop();
                this.rendre();
                this.envoyerEtat();
            },

            async toggleVideo() {
                const allumer = this.videoOff;
                if (!this.duo) { this.videoOff = !allumer; await s.salle?.localParticipant.setCameraEnabled(allumer); return; }
                if (!s.salle) return;
                try {
                    const piste = allumer ? await capter({ video: camera(this.avant ? 'user' : 'environment') }) : null;
                    this.videoOff = !allumer;
                    this.sharing = false;
                    await this.remplacerImage(piste);
                } catch { window.toast?.(trad('Caméra indisponible'), 'error'); }
            },

            async retourner() {
                const face = this.avant ? 'environment' : 'user';
                if (!this.duo) {
                    const { Track } = await import('livekit-client');
                    await s.salle?.localParticipant.getTrackPublication(Track.Source.Camera)?.videoTrack?.restartTrack({ facingMode: face });
                    this.avant = !this.avant;
                    return;
                }
                if (!s.local.video || this.sharing) return;
                s.local.video.stop();   // beaucoup de téléphones n'ouvrent qu'une caméra à la fois
                try {
                    const piste = await capter({ video: camera(face) });
                    this.avant = !this.avant;
                    await this.remplacerImage(piste);
                } catch {
                    await this.remplacerImage(await capter({ video: camera(this.avant ? 'user' : 'environment') }).catch(() => null));
                }
            },

            async shareScreen() {
                if (!this.duo) {
                    try { this.sharing = !this.sharing; await s.salle?.localParticipant.setScreenShareEnabled(this.sharing); }
                    catch { this.sharing = false; }
                    return;
                }
                if (!s.salle) return;
                try {
                    if (this.sharing) {
                        this.sharing = false;
                        await this.remplacerImage(this.videoOff ? null : await capter({ video: camera(this.avant ? 'user' : 'environment') }));
                        return;
                    }
                    const ecran = (await navigator.mediaDevices.getDisplayMedia({ video: true })).getTracks()[0];
                    this.sharing = true;
                    ecran.onended = () => { if (this.sharing) this.shareScreen(); };
                    await this.remplacerImage(ecran);
                } catch { this.sharing = false; }
            },

            enableAudio() {
                this.$refs.distantAudio?.play().catch(() => {});
                s.salle?.startAudio();
                this.sonBloque = false;
            },

            // ───────── Fin ─────────

            /** Mesure envoyée au serveur en raccrochant : liaison utilisée et temps d'aller-retour (aucune adresse). */
            bilan() { return this.duo ? { voie: s.directVu ? 'direct' : 'relais', rtt: s.rtt } : {}; },

            /** La liaison avec le serveur est tombée : en direct, la conversation continue si l'appel est toujours ouvert. */
            async perdu() {
                if (s.fini) return;
                if (this.voie === 'direct') {
                    try {
                        const r = await fetch(`/calls/${this.id}/status`, { headers: { Accept: 'application/json' } });
                        if ((await r.json()).status === 'active') return;
                    } catch { return; }
                }
                this.finish('ended');
            },

            liberer() {
                clearInterval(s.chrono); clearInterval(s.bonjour);
                this.fermerDirect();
                const salle = s.salle; s.salle = null;
                salle?.disconnect().catch(() => {});
                Object.values(s.local).forEach((t) => t?.stop());
                s.local.audio = s.local.video = null;
                s.veille?.release().catch(() => {});
            },

            async finish(reason) {
                if (s.fini) return;
                s.fini = true;
                this.silence();
                this.barre = true;
                if (this.status !== 'ended') { this.status = 'ended'; this.endReason = reason; }
                this.liberer();
                // Comme une application d'appel : retour à la discussion après un appel terminé
                if (reason === 'ended' && this.duration > 0 && cfg.retour) setTimeout(() => { window.location.href = cfg.retour; }, 2500);
            },

            async hangup() {
                this.silence();
                await postJson(`/calls/${this.id}/end`, this.bilan());
                await this.finish('ended');
            },

            rappeler() {
                window.dispatchEvent(new CustomEvent('start-call', { detail: { conversation_id: cfg.conversation, type: cfg.type } }));
            },

            get durationFormatted() {
                const m = Math.floor(this.duration / 60), sec = this.duration % 60;
                return `${String(m).padStart(2, '0')}:${String(sec).padStart(2, '0')}`;
            },
            get statusLabel() {
                if (this.status === 'active') {
                    if (this.reconnexion) return trad('Reconnexion…');
                    return this.durationFormatted + (this.voie === 'direct' ? ' · ' + trad('liaison directe') : '');
                }
                return { connecting: trad('Connexion…'), ringing: trad('Ça sonne…'), attente: trad('En attente des participants…'), ended: trad('Appel terminé'), error: trad('Erreur') }[this.status] || '';
            },
        };
    });
}
