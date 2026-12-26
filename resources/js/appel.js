/*
 * Page d'appel, façon WhatsApp.
 *
 * À deux, la voix et l'image passent DIRECTEMENT d'un téléphone à l'autre (WebRTC pair à pair) : c'est le chemin le
 * plus court, donc le moins de retard. Le serveur d'appels (LiveKit) transporte l'appel dès la première seconde,
 * pour que l'on s'entende tout de suite, sert à échanger les informations de liaison, et reste le secours quand les
 * deux réseaux refusent la liaison directe (ou la coupent : passage du Wi-Fi aux données mobiles).
 * En groupe, tout passe par le serveur.
 *
 * Pour que la conversation commence au moment où l'on décroche, tout se prépare PENDANT la sonnerie : le téléphone
 * appelé rejoint la salle sans rien pouvoir émettre ni recevoir, et la liaison directe est établie à vide. Décrocher
 * ne fait plus que brancher les micros. Tant que personne n'a décroché, ni le micro ni la caméra de la personne qui
 * appelle ne partent sur la liaison directe, et le serveur refuse de les faire suivre.
 *
 * Écouteur ou haut-parleur : Chrome sur Android présente ces sorties comme des « micros » (Speakerphone, Headset
 * earpiece, Bluetooth headset…) ; choisir ce micro fait passer tout le son de l'appel par la sortie correspondante.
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
const attendreMs = (ms) => new Promise((r) => setTimeout(r, ms));
/** Noms que Chrome sur Android donne aux sorties du son d'un appel (dans la liste des micros). */
const SORTIES = { ecouteur: /headset earpiece/i, hp: /speakerphone/i, filaire: /wired headset|usb audio/i, bluetooth: /bluetooth/i };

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
            // « attente » : personne n'a encore décroché (rien ne part sur la liaison directe avant)
            attente: !!cfg.duo && (!!cfg.preparation || !!cfg.initiator),
            preparee: null, medias: null, pair: null, monId: Math.random().toString(36).slice(2, 10),
            sorties: {}, sortieChoisie: false, garde: null, dernierToucher: 0, t0: 0, delaiVoix: 0, ecouteurs: [],
        };

        return {
            id: cfg.id, type: cfg.type, duo: cfg.duo, status: 'connecting', error: '', endReason: '',
            muted: false, videoOff: cfg.type !== 'video', sharing: false, avant: true, duration: 0, remote: 0,
            voie: 'relais', reconnexion: false, sonBloque: false, barre: true, echange: false, coin: 'hd',
            imageLocale: false, imageDistante: false, peerCam: cfg.type === 'video', peerMuet: false, _doigt: null,
            titre: cfg.titre || '', photo: cfg.photo || '/images/default-avatar.svg', superpose: !!cfg.superpose,
            sorties: [], sortie: null, menuSortie: false, noir: false,

            async init() {
                const ecouter = (cible, evenement, fn, options) => { cible.addEventListener(evenement, fn, options); s.ecouteurs.push(() => cible.removeEventListener(evenement, fn, options)); };
                if (window.Echo && window.authUserId) {
                    const canal = window.Echo.private(`user.${window.authUserId}`);
                    const changement = async (e) => {
                        if (e.call_id !== this.id || s.fini) return;
                        if (['ended', 'missed', 'declined'].includes(e.status)) await this.finish(e.status);
                        else if (e.status === 'active' && this.duo) this.decroche();
                        else if (e.status === 'active' && this.status === 'ringing') { this.silence(); this.status = 'connecting'; }
                    };
                    canal.listen('.CallStatusChanged', changement);
                    s.ecouteurs.push(() => canal.stopListening('.CallStatusChanged', changement));
                }
                ecouter(window, 'pagehide', () => {
                    if (s.fini || (s.attente && !cfg.caller)) return;   // pas encore décroché : partir ne raccroche pas
                    const fd = new FormData(); fd.append('_token', window.csrfToken);
                    Object.entries(this.bilan()).forEach(([k, v]) => fd.append(k, v));
                    navigator.sendBeacon(`/calls/${this.id}/end`, fd);
                });
                ['pointerdown', 'keydown'].forEach(ev => ecouter(window, ev, () => sons.debloquer(), { passive: true }));
                ecouter(document, 'visibilitychange', () => { if (!document.hidden && !(s.attente && !cfg.caller)) this.resterAllume(); });
                if (navigator.mediaDevices?.addEventListener) ecouter(navigator.mediaDevices, 'devicechange', () => this.sortiesChangees());

                if (cfg.preparation) {   // ça sonne encore : on prépare la liaison, sans micro ni caméra
                    ecouter(window, 'appel-decrocher', (e) => { if (e.detail === this.id) this.repondre(); });
                    s.preparee = this.preparer();
                    return;
                }
                if (cfg.answer) {   // arrivée par le bouton « Décrocher » de la notification
                    fermerNotificationAppel(this.id);
                    s.t0 = performance.now();
                    if (this.duo) this.medias().catch(() => {});   // le micro s'ouvre pendant que le serveur répond
                    const { ok, data } = await postJson(`/calls/${this.id}/join`);
                    if (!ok) { this.echec(data.message || trad('Appel terminé')); return; }
                }
                if (cfg.initiator) this.attendre();
                this.resterAllume();
                await this.connect();
                if (cfg.answer) this.chronometrer();
            },

            /** Appel remplacé ou fermé par la page : on coupe tout, sans rien envoyer au serveur. */
            destroy() {
                s.fini = true;
                this.silence();
                this.liberer();
                s.ecouteurs.splice(0).forEach((retirer) => retirer());
            },

            /** Pendant la sonnerie, côté appelé : entrer dans la salle « en attente » pour établir la liaison directe. */
            async preparer() {
                try {
                    const { ok, data } = await postJson(`/calls/${this.id}/token`, { preparation: true });
                    if (ok && !s.fini) await this.connecterDeux(data);
                    this.present();
                } catch (e) {
                    console.warn('Préparation de l\'appel impossible', e);   // on se connectera en décrochant
                    s.salle?.disconnect().catch(() => {});
                    s.salle = null;
                }
            },

            /** Côté appelé : le bouton « Décrocher » a été touché (ou glissé). La voix part tout de suite. */
            async repondre() {
                if (s.fini || cfg.caller || !s.attente) return;
                s.t0 = performance.now();
                s.attente = false;
                this.status = 'connecting';
                this.annoncer();                     // l'appelant branche son micro sans attendre le reste
                const medias = this.medias();        // ouvert dans le même geste que le toucher
                medias.catch(() => {});
                this.resterAllume();
                fermerNotificationAppel(this.id);
                this.present();
                this.rendre();
                this.chronometrer();
                const join = await postJson(`/calls/${this.id}/join`, { preparation: true });
                if (!join.ok) { this.echec(join.data.message || trad('Appel terminé')); return; }
                try {
                    await medias;
                    await s.preparee;
                    // La salle d'attente devient la salle d'appel dès que le serveur nous y autorise
                    if (s.salle?.state === 'connected' && join.data.admitted !== false && await this.admis()) {
                        await this.publier(s.local.audio);
                        if (s.local.video) await this.publier(s.local.video);
                        this.present();
                    } else if (!s.fini) {
                        // La nouvelle connexion remplace l'ancienne côté serveur ; la quitter d'abord ferait croire à un raccrochage
                        const ancienne = s.salle; s.salle = null;
                        await this.connect();
                        ancienne?.disconnect().catch(() => {});
                    }
                } catch (e) {
                    this.echec(lkErrorMessage(e));
                }
            },

            async admis() {
                for (let i = 0; i < 40 && s.salle && !s.fini; i++) {
                    if (s.salle.localParticipant.permissions?.canPublish) return true;
                    await attendreMs(50);
                }
                return false;
            },

            /** « J'ai décroché » : par la liaison directe (le plus court) et par le serveur. */
            annoncer() {
                if (s.d?.canal?.readyState === 'open') s.d.canal.send(JSON.stringify({ t: 'repondu' }));
                this.envoyer({ t: 'repondu' });
            },

            /** Côté appelant : la personne a décroché. Micro et caméra partent sur la liaison déjà prête. */
            decroche() {
                if (!cfg.caller || !s.attente || s.fini) return;
                s.attente = false;
                s.essais = 0;
                this.silence();
                this.brancher('audio');
                this.brancher('video');
                if (this.status !== 'active') this.status = 'connecting';
                this.present();
            },

            /** Envoie le micro ou la caméra sur la liaison directe (seulement une fois que l'on a décroché). */
            brancher(kind) {
                if (s.attente || !s.local[kind]) return;
                s.d?.tx[kind]?.sender.replaceTrack(s.local[kind]).catch(() => {});
            },

            /** Temps entre « Décrocher » et la première voix reçue (envoyé au serveur en raccrochant). */
            async chronometrer() {
                while (!s.fini && !s.delaiVoix && performance.now() - s.t0 < 15000) {
                    let recue = !!s.relais.audio;
                    const stats = await s.d?.pc.getStats().catch(() => null);
                    stats?.forEach((r) => { if (r.type === 'inbound-rtp' && r.kind === 'audio' && r.packetsReceived > 0) recue = true; });
                    if (recue) { s.delaiVoix = Math.round(performance.now() - s.t0); return; }
                    await attendreMs(50);
                }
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
                    if (s.fini || (this.duo ? ! s.attente : this.remote > 0)) return;
                    await postJson(`/calls/${this.id}/end`);
                    await this.finish('missed');
                }, 45000);
                // Filet de sécurité sans temps réel : apprendre quand même que l'appel a été refusé
                s.suivi = setInterval(async () => {
                    try {
                        const r = await fetch(`/calls/${this.id}/status`, { headers: { Accept: 'application/json' } });
                        const d = r.ok ? await r.json() : null;
                        if (d && ['ended', 'missed', 'declined'].includes(d.status)) await this.finish(d.status);
                        else if (d?.status === 'active') this.decroche();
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
                const medias = this.duo ? this.medias() : null;
                medias?.catch(() => {});
                const { ok, data } = await postJson(`/calls/${this.id}/token`, cfg.roomToken ? { room: cfg.roomToken } : {});
                if (!ok) { this.echec(data.message || trad('Impossible de rejoindre l\'appel.')); return; }
                try {
                    if (this.duo) { await medias; await this.connecterDeux(data); } else await this.connecterGroupe(data);
                    if (s.fini) return;   // l'appel a été refusé ou coupé pendant la connexion
                    if (cfg.initiator && (this.duo ? s.attente : this.remote === 0)) { this.status = 'ringing'; sons.jouer('retour'); }   // le micro autorisé permet désormais le son
                    else if (this.remote === 0 && this.status !== 'active') this.status = 'attente';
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

            medias() { return (s.medias ||= this.ouvrirMedias()); },

            async ouvrirMedias() {
                const micro = await capter({ audio: MICRO });
                if (s.fini) { micro.stop(); return; }
                micro.contentHint = 'speech';
                micro.enabled = !this.muted;
                s.local.audio = micro;
                this.brancher('audio');
                this.preparerSortie();
                if (this.type !== 'video') return;
                try {
                    const image = await capter({ video: camera('user') });
                    if (s.fini) { image.stop(); return; }
                    s.local.video = image;
                    this.brancher('video');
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
                    this.suivre(piste.mediaStreamTrack);
                    etatServeur(pub);
                    this.decroche();   // recevoir sa voix ou son image prouve que la personne a décroché
                });
                salle.on(RoomEvent.TrackUnsubscribed, (piste) => {
                    if (s.relais[piste.kind] === piste.mediaStreamTrack) s.relais[piste.kind] = null;
                    this.rendre();
                });
                const coupe = (pub, qui) => { if (qui && qui !== salle.localParticipant) etatServeur(pub); };
                salle.on(RoomEvent.TrackMuted, coupe);
                salle.on(RoomEvent.TrackUnmuted, coupe);
                salle.on(RoomEvent.ParticipantConnected, () => this.present());
                // Une liaison directe qui marche ne dépend plus du serveur ; si elle tombe aussi, elle le dira elle-même
                salle.on(RoomEvent.ParticipantDisconnected, () => { this.remote = salle.remoteParticipants.size; if (this.voie !== 'direct') this.abandonner(false); });
                salle.on(RoomEvent.DataReceived, (octets, _qui, _type, sujet) => {
                    if (sujet !== 'appel') return;
                    let m; try { m = JSON.parse(new TextDecoder().decode(octets)); } catch { return; }
                    this.recevoir(m).catch((e) => { console.warn('Liaison directe impossible', e); this.abandonner(true); });
                });
                salle.on(RoomEvent.Reconnecting, () => { if (this.voie !== 'direct') this.reconnexion = true; });
                salle.on(RoomEvent.Reconnected, () => { this.reconnexion = false; this.appliquerVoie(); });
                salle.on(RoomEvent.Disconnected, () => { if (s.salle === salle) this.perdu(); });

                await salle.connect(data.url, data.token);
                if (s.fini) { salle.disconnect().catch(() => {}); return; }
                this.remote = salle.remoteParticipants.size;
                await this.publier(s.local.audio);
                if (s.local.video) await this.publier(s.local.video);
                this.remote = salle.remoteParticipants.size;
                this.rendre();
            },

            /** Envoi par le serveur (mis en pause tant que la liaison directe fonctionne). */
            async publier(piste) {
                // Dans la salle d'attente (pas encore décroché), le serveur n'autorise aucun envoi
                if (!piste || !s.salle?.localParticipant.permissions?.canPublish || this.publication(piste.kind)) return;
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
                this.preparerSortie();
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
                if (this.duo && !cfg.caller) this.saluer();
                if (s.attente) return;   // présents dans la salle, mais personne n'a encore décroché
                this.silence();
                const debut = this.status !== 'active';
                this.status = 'active';
                if (!s.chrono) s.chrono = setInterval(() => this.duration++, 1000);
                if (this.duo) this.envoyerEtat();
                if (debut) this.garderEcran();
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
                const dire = () => { if (s.fini || s.d || ++essais > 8) clearInterval(s.bonjour); else this.envoyer({ t: 'bonjour', p: s.monId, r: !s.attente }); };
                dire();
                s.bonjour = setInterval(dire, 1500);
            },

            async recevoir(m) {
                if (s.fini) return;
                if (m.t === 'etat') { s.etatRecu = true; this.peerMuet = !m.mic; this.peerCam = !!m.cam; this.rendre(); return; }
                if (m.t === 'repondu') { this.decroche(); return; }
                if (m.t === 'bonjour' && cfg.caller && (!m.p || m.r)) this.decroche();   // une ancienne version n'entre qu'après avoir décroché
                if (!cfg.direct || !window.RTCPeerConnection) return;
                if (m.t === 'bonjour') {
                    this.envoyerEtat();
                    if (!cfg.caller) return;
                    if (s.d && m.p && s.pair && m.p !== s.pair) { this.fermerDirect(); this.voie = 'relais'; this.appliquerVoie(); }   // autre appareil
                    s.pair = m.p || null;
                    if (!s.d) await this.proposer();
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
                pc.ontrack = (e) => { d.distant[e.track.kind] = e.track; this.suivre(e.track); if (this.voie === 'direct') this.rendre(); };
                pc.onconnectionstatechange = () => this.etatDirect(d);
                d.limite = setTimeout(() => { if (s.d === d && !d.connecte) this.abandonner(true); }, 15000);
                s.d = d;
                return d;
            },

            async proposer() {
                const d = this.creerDirect(++s.n);
                // L'image a sa place même en appel audio : allumer la caméra ne demande pas de refaire la liaison
                // Avant que la personne décroche, la liaison se fait à vide : rien n'est envoyé
                d.tx.audio = d.pc.addTransceiver((!s.attente && s.local.audio) || 'audio', { direction: 'sendrecv' });
                d.tx.video = d.pc.addTransceiver((!s.attente && s.local.video) || 'video', { direction: 'sendrecv' });
                preferer(d.tx);
                this.ouvrirCanal(d, d.pc.createDataChannel('appel'));
                await d.pc.setLocalDescription(await d.pc.createOffer());
                if (s.d === d) this.envoyer({ t: 'offre', n: d.n, sdp: d.pc.localDescription.sdp });
            },

            async accepterOffre(m) {
                this.fermerDirect();
                clearInterval(s.bonjour);
                const d = this.creerDirect(m.n);
                d.pc.ondatachannel = (e) => this.ouvrirCanal(d, e.channel);
                await d.pc.setRemoteDescription({ type: 'offer', sdp: m.sdp });
                for (const tx of d.pc.getTransceivers()) {
                    const kind = tx.receiver.track.kind;
                    d.tx[kind] = tx;
                    d.distant[kind] = tx.receiver.track;
                    this.suivre(tx.receiver.track);
                    tx.direction = 'sendrecv';
                    await tx.sender.replaceTrack(s.attente ? null : s.local[kind]);
                }
                preferer(d.tx);
                await this.viderCandidats(d);
                await d.pc.setLocalDescription(await d.pc.createAnswer());
                if (s.d === d) this.envoyer({ t: 'reponse', n: d.n, sdp: d.pc.localDescription.sdp });
            },

            /** Canal de messages de la liaison directe : « j'ai décroché » arrive sans détour par le serveur. */
            ouvrirCanal(d, canal) {
                d.canal = canal;
                canal.onmessage = (e) => { if (s.d !== d) return; let m; try { m = JSON.parse(e.data); } catch { return; } if (m.t === 'repondu') this.decroche(); };
                canal.onopen = () => { if (s.d === d && !cfg.caller && !s.attente && s.t0) canal.send(JSON.stringify({ t: 'repondu' })); };
            },

            /** L'image n'apparaît que lorsqu'elle arrive vraiment (sinon la photo de la personne). */
            suivre(piste) {
                piste.onunmute = piste.onmute = () => this.rendre();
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
                if (!(s.attente && !cfg.caller)) this.poser(this.$refs.distantAudio, source.audio, true);   // pas de son avant d'avoir décroché
                this.poser(this.$refs.localVideo, s.local.video);
                this.imageDistante = !!source.video && !source.video.muted && this.peerCam;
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
                if (!s.attente) await s.d?.tx.video?.sender.replaceTrack(piste).catch(() => {});
                const pub = this.publication('video');
                if (piste && pub?.track) await this.remplacerRelais(pub, piste);
                else if (piste) await this.publier(piste);
                else if (pub?.track) await s.salle.localParticipant.unpublishTrack(pub.track, false);
                if (ancienne && ancienne !== piste) ancienne.stop();
                this.rendre();
                this.envoyerEtat();
            },

            /** Remplacer la piste envoyée par le serveur relance l'envoi : on le remet en pause si la liaison directe sert. */
            async remplacerRelais(pub, piste) {
                await pub.track.replaceTrack(piste, true);
                if (this.voie !== 'direct') return;
                await pub.track.resumeUpstream?.();
                await pub.track.pauseUpstream?.();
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
                    if (piste && this.sortie === 'ecouteur') await this.choisirSortie('hp', false);   // on regarde l'écran
                    this.garderEcran();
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

            // ───────── Écouteur, haut-parleur, casque ─────────

            async listerSorties() {
                const appareils = await navigator.mediaDevices.enumerateDevices?.().catch(() => []) || [];
                const micros = appareils.filter((a) => a.kind === 'audioinput' && a.deviceId);
                s.sorties = {};
                for (const [cle, nom] of Object.entries(SORTIES)) {
                    const trouve = micros.find((a) => nom.test(a.label));
                    if (trouve) s.sorties[cle] = trouve.deviceId;
                }
                this.sorties = Object.keys(s.sorties);
            },

            /** Comme un téléphone : écouteur pour un appel audio, haut-parleur pour un appel vidéo, casque s'il est branché. */
            async preparerSortie() {
                await this.listerSorties();
                if (s.fini || s.sortieChoisie) return;
                const casque = ['bluetooth', 'filaire'].find((c) => s.sorties[c]);
                if (casque) { this.sortie = casque; return; }
                if (!s.sorties.hp) return;   // ordinateur ou iPhone : le choix se fait dans les réglages de l'appareil
                if (this.duo && !this.modeVideo && cfg.type !== 'video' && s.sorties.ecouteur) await this.choisirSortie('ecouteur', false);
                else this.sortie = 'hp';
            },

            sortiesChangees() {
                if (s.fini || !s.local.audio) return;
                s.sortieChoisie = false;   // un casque vient d'être branché ou retiré
                this.preparerSortie();
            },

            /** Un toucher : haut-parleur oui ou non. Avec un casque en plus, on choisit dans une liste. */
            boutonSortie() {
                if (this.sorties.length > 2) { this.menuSortie = !this.menuSortie; return; }
                this.choisirSortie(this.sortie === 'hp' ? this.sorties.find((c) => c !== 'hp') : 'hp');
            },

            async choisirSortie(cle, volontaire = true) {
                const deviceId = s.sorties[cle];
                if (!deviceId) return;
                if (volontaire) s.sortieChoisie = true;
                this.menuSortie = false;
                try {
                    if (!this.duo) await s.salle?.switchActiveDevice('audioinput', deviceId);
                    else await this.changerMicro(deviceId);
                    this.sortie = cle;
                } catch { window.toast?.(trad('Impossible de changer la sortie du son'), 'error'); }
                this.garderEcran();
            },

            async changerMicro(deviceId) {
                const contraintes = { audio: { ...MICRO, deviceId: { exact: deviceId } } };
                let micro;
                try { micro = await capter(contraintes); }
                catch { s.local.audio?.stop(); micro = await capter(contraintes); }   // certains téléphones n'ouvrent qu'un micro à la fois
                if (s.fini) { micro.stop(); return; }
                micro.contentHint = 'speech';
                micro.enabled = !this.muted;
                const ancien = s.local.audio;
                s.local.audio = micro;
                this.brancher('audio');
                const pub = this.publication('audio');
                if (pub?.track) await this.remplacerRelais(pub, micro);
                if (ancien && ancien !== micro) ancien.stop();
            },

            /** À l'oreille, l'écran devient noir pour que la joue ne touche aucun bouton ; deux touchers le rallument. */
            garderEcran() {
                clearTimeout(s.garde);
                this.noir = false;
                const aLoreille = () => this.status === 'active' && this.sortie === 'ecouteur' && !this.modeVideo;
                if (aLoreille()) s.garde = setTimeout(() => { if (!s.fini && aLoreille()) this.noir = true; }, 10000);
            },

            toucherNoir() {
                const maintenant = Date.now();
                if (maintenant - s.dernierToucher < 500) this.garderEcran();
                s.dernierToucher = maintenant;
            },

            enableAudio() {
                this.$refs.distantAudio?.play().catch(() => {});
                s.salle?.startAudio();
                this.sonBloque = false;
            },

            // ───────── Fin ─────────

            /** Mesure envoyée au serveur en raccrochant : liaison utilisée et temps d'aller-retour (aucune adresse). */
            bilan() {
                if (!this.duo) return {};
                const bilan = { voie: s.directVu ? 'direct' : 'relais', rtt: s.rtt };
                if (this.sortie) bilan.sortie = this.sortie;
                if (s.delaiVoix) bilan.delai = s.delaiVoix;
                return bilan;
            },

            /** La liaison avec le serveur est tombée : en direct, la conversation continue si l'appel est toujours ouvert. */
            async perdu() {
                if (s.fini) return;
                if (s.attente && !cfg.caller) { s.salle = null; this.fermerDirect(); this.voie = 'relais'; return; }   // on rejoindra en décrochant
                if (this.voie === 'direct') {
                    try {
                        const r = await fetch(`/calls/${this.id}/status`, { headers: { Accept: 'application/json' } });
                        if ((await r.json()).status === 'active') return;
                    } catch { return; }
                }
                this.finish('ended');
            },

            liberer() {
                clearInterval(s.chrono); clearInterval(s.bonjour); clearTimeout(s.garde);
                this.noir = false; this.menuSortie = false;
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
                // Comme une application d'appel : retour à la discussion (ou à la page d'où l'on a décroché) après un appel terminé
                if (reason !== 'ended' || !(this.duration > 0)) return;
                if (cfg.superpose) setTimeout(() => this.fermer(), 2000);
                else if (cfg.retour) setTimeout(() => { window.location.href = cfg.retour; }, 2500);
            },

            /** Appel affiché par-dessus la page : le fermer rend la page telle qu'on l'avait laissée. */
            fermer() {
                if (!s.fini) postJson(`/calls/${this.id}/end`, this.bilan());
                window.dispatchEvent(new CustomEvent('appel-ferme', { detail: this.id }));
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
