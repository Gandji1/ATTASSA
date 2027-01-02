/**
 * Lien diffusé dans un live (YouTube, Facebook, TikTok, Vimeo, vidéo, musique, image, page web).
 *
 * Chaque appareil lit le contenu avec le lecteur du site d'origine : rien ne passe par nos serveurs. L'animateur commande ;
 * sa lecture, sa pause et sa position sont renvoyées aux spectateurs. Le serveur indique le temps écoulé depuis cet état
 * (`elapsed`) : l'heure réglée sur les téléphones n'intervient pas.
 */

const SYNCHRONES = ['youtube', 'facebook', 'tiktok', 'vimeo', 'video', 'audio', 'hls'];
const BAC_A_SABLE = 'allow-scripts allow-same-origin allow-popups allow-popups-to-escape-sandbox allow-presentation allow-forms';

const scripts = {};
const charger = (src) => (scripts[src] ||= new Promise((ok, ko) => {
    const s = document.createElement('script');
    s.src = src; s.async = true; s.onload = ok;
    s.onerror = () => { delete scripts[src]; s.remove(); ko(new Error(src)); };
    document.head.appendChild(s);
}));
const attendre = (ms) => new Promise((ok) => setTimeout(ok, ms));

function cadre(zone, src) {
    const f = document.createElement('iframe');
    f.setAttribute('sandbox', BAC_A_SABLE);
    f.setAttribute('allow', 'autoplay; fullscreen; encrypted-media; picture-in-picture');
    f.setAttribute('allowfullscreen', '');
    f.referrerPolicy = 'strict-origin-when-cross-origin';   // YouTube refuse de lire sans cette indication d'origine
    f.src = src;
    zone.appendChild(f);
    return f;
}

/** Contenu affiché tel quel : rien à commander. */
const fixe = (destroy = () => {}) => ({ play() {}, pause() {}, seek() {}, mute() {}, state: () => ({ ready: true, known: false }), destroy });

async function youtube(zone, lien, hooks) {
    if (!window.YT?.Player) {
        await new Promise((ok, ko) => {
            const avant = window.onYouTubeIframeAPIReady;
            window.onYouTubeIframeAPIReady = () => { avant?.(); ok(); };
            charger('https://www.youtube.com/iframe_api').catch(ko);
            setTimeout(() => (window.YT?.Player ? ok() : ko(new Error('youtube'))), 12000);
        });
    }
    const div = document.createElement('div');
    zone.appendChild(div);
    let ready = false, player;
    await new Promise((ok) => {
        player = new window.YT.Player(div, {
            width: '100%', height: '100%', videoId: lien.src,
            playerVars: { playsinline: 1, rel: 0, controls: 1, start: Math.floor(lien.start || 0), origin: window.location.origin },
            events: {
                onReady: () => { ready = true; ok(); },
                onError: (e) => { hooks.erreur([101, 150, 153].includes(e.data) ? 'refuse' : 'illisible'); ok(); },
                onAutoplayBlocked: () => hooks.bloque(),
            },
        });
        setTimeout(ok, 10000);
    });
    return {
        play: () => player.playVideo?.(), pause: () => player.pauseVideo?.(), seek: (s) => player.seekTo?.(s, true),
        mute: (m) => (m ? player.mute?.() : player.unMute?.()),
        state: () => ({ ready, known: true, playing: [1, 3].includes(player.getPlayerState?.()), position: player.getCurrentTime?.() || 0, direct: !!player.getVideoData?.().isLive }),
        destroy: () => player.destroy?.(),
    };
}

/** Lecteurs commandés par messages (Vimeo, TikTok) : on tient à jour ce qu'ils annoncent. */
function parMessages(zone, lien, origine, { lire, ecrire }) {
    const f = cadre(zone, lien.src);
    const etat = { ready: false, known: false, playing: false, position: 0 };
    const envoyer = (...a) => f.contentWindow?.postMessage(ecrire(...a), origine);
    const recu = (e) => {
        if (e.source !== f.contentWindow) return;
        let d = e.data;
        if (typeof d === 'string') { try { d = JSON.parse(d); } catch { return; } }
        if (d) lire(d, etat, envoyer);
    };
    window.addEventListener('message', recu);
    return { envoyer, etat, destroy: () => window.removeEventListener('message', recu) };
}

function vimeo(zone, lien) {
    const l = parMessages(zone, lien, 'https://player.vimeo.com', {
        ecrire: (method, value) => JSON.stringify(value === undefined ? { method } : { method, value }),
        lire: (d, etat, envoyer) => {
            if (d.event === 'ready' || d.method === 'ping') {
                etat.ready = etat.known = true;
                ['play', 'pause', 'timeupdate', 'seeked', 'ended'].forEach((ev) => envoyer('addEventListener', ev));
            }
            if (d.event === 'play') etat.playing = true;
            if (d.event === 'pause' || d.event === 'ended') etat.playing = false;
            if (d.data?.seconds !== undefined) etat.position = d.data.seconds;
        },
    });
    zone.querySelector('iframe').addEventListener('load', () => l.envoyer('ping'));
    return {
        play: () => l.envoyer('play'), pause: () => l.envoyer('pause'), seek: (s) => l.envoyer('setCurrentTime', s),
        mute: (m) => l.envoyer('setMuted', m), state: () => l.etat, destroy: l.destroy,
    };
}

function tiktok(zone, lien) {
    const l = parMessages(zone, lien, 'https://www.tiktok.com', {
        ecrire: (type, value) => ({ type, value, 'x-tiktok-player': true }),
        lire: (d, etat) => {
            if (!d['x-tiktok-player']) return;
            if (d.type === 'onPlayerReady') etat.ready = true;
            if (d.type === 'onStateChange') { etat.known = true; etat.playing = d.value === 1 || d.value === 3; }
            if (d.type === 'onCurrentTime') etat.position = d.value?.currentTime ?? etat.position;
        },
    });
    return {
        play: () => l.envoyer('play'), pause: () => l.envoyer('pause'), seek: (s) => l.envoyer('seekTo', s),
        mute: (m) => l.envoyer(m ? 'mute' : 'unMute'), state: () => l.etat, destroy: l.destroy,
    };
}

async function facebook(zone, lien) {
    const etat = { ready: false, known: false, playing: false, position: 0 };
    let player = null;
    try {
        await charger('https://connect.facebook.net/fr_FR/sdk.js');
        window.FB.init({ xfbml: false, version: 'v21.0' });
        const div = document.createElement('div');
        div.className = 'fb-video'; div.id = 'lvfb' + Date.now();
        Object.assign(div.dataset, { href: lien.src, autoplay: 'true', showText: 'false', allowfullscreen: 'false', width: String(Math.round(zone.clientWidth || 360)) });
        zone.appendChild(div);
        await new Promise((ok) => {
            window.FB.Event.subscribe('xfbml.ready', (msg) => { if (msg.type === 'video' && msg.id === div.id) { player = msg.instance; ok(); } });
            window.FB.XFBML.parse(zone);
            setTimeout(ok, 8000);
        });
    } catch { /* bloqueur, réseau : lecteur simple ci-dessous */ }

    if (!player) {
        zone.textContent = '';
        cadre(zone, 'https://www.facebook.com/plugins/video.php?autoplay=true&show_text=false&href=' + encodeURIComponent(lien.src));
        return fixe();
    }
    etat.ready = etat.known = true;
    player.subscribe('startedPlaying', () => { etat.playing = true; });
    player.subscribe('paused', () => { etat.playing = false; });
    player.subscribe('finishedPlaying', () => { etat.playing = false; });
    return {
        play: () => player.play(), pause: () => player.pause(), seek: (s) => player.seek(s),
        mute: (m) => (m ? player.mute() : player.unmute()),
        state: () => ({ ...etat, position: player.getCurrentPosition() || 0 }),
        destroy: () => {},
    };
}

async function media(zone, lien, hooks) {
    const el = document.createElement(lien.mode === 'audio' ? 'audio' : 'video');
    el.controls = true; el.playsInline = true; el.preload = 'auto';
    el.addEventListener('error', () => hooks.erreur('illisible'));
    zone.appendChild(el);
    let hls = null;
    if (lien.mode === 'hls' && !el.canPlayType('application/vnd.apple.mpegurl')) {
        const { default: Hls } = await import('hls.js/light');
        if (!Hls.isSupported()) hooks.erreur('illisible');
        hls = new Hls(); hls.on(Hls.Events.ERROR, (_, d) => { if (d.fatal) hooks.erreur('illisible'); });
        hls.loadSource(lien.src); hls.attachMedia(el);
    } else el.src = lien.src;
    return {
        play: () => el.play().catch(() => hooks.bloque()), pause: () => el.pause(), seek: (s) => { el.currentTime = s; },
        mute: (m) => { el.muted = m; },
        state: () => ({ ready: el.readyState > 0, known: true, playing: !el.paused && !el.ended, position: el.currentTime, direct: el.duration === Infinity }),
        destroy: () => { el.pause(); hls?.destroy(); el.removeAttribute('src'); el.load(); },
    };
}

export async function creerLecteur(zone, lien, hooks) {
    zone.textContent = '';
    if (lien.mode === 'youtube') return youtube(zone, lien, hooks);
    if (lien.mode === 'vimeo') return vimeo(zone, lien);
    if (lien.mode === 'tiktok') return tiktok(zone, lien);
    if (lien.mode === 'facebook') return facebook(zone, lien);
    if (['video', 'audio', 'hls'].includes(lien.mode)) return media(zone, lien, hooks);
    if (lien.mode === 'image') {
        const img = document.createElement('img'); img.src = lien.src; img.alt = lien.title || ''; img.referrerPolicy = 'no-referrer';
        zone.appendChild(img);
    } else if (lien.mode === 'iframe') cadre(zone, lien.src);
    else {
        const carte = document.createElement('a');
        carte.className = 'lv-lien-carte'; carte.href = lien.url; carte.target = '_blank'; carte.rel = 'noopener noreferrer';
        if (lien.image) { const img = document.createElement('img'); img.src = lien.image; img.alt = ''; img.referrerPolicy = 'no-referrer'; carte.appendChild(img); }
        const titre = document.createElement('b'); titre.textContent = lien.title || lien.provider;
        const ouvrir = document.createElement('span'); ouvrir.textContent = trad('Ouvrir sur') + ' ' + lien.provider;
        carte.append(titre, ouvrir);
        zone.appendChild(carte);
    }
    return fixe();
}

/**
 * Partie de la page d'un live qui gère le lien diffusé ; ajoutée aux composants Alpine (membres et visiteurs).
 * @param api (url, méthode, corps) => { ok, status, data }
 */
export function lienMixin(api) {
    return {
        lien: null, lienSaisie: '', lienBusy: false, lienSon: true, lienBloque: false, lienErreur: '', lienMasque: false, lienJoue: true,
        _lienId: null, _lecteur: null, _lienRecu: 0, _lienAJoue: false, _lienEnvoi: null, _lienMoi: 0, _lienBoucle: null,

        /** Ce que dit le serveur (chargement de la page, temps réel, actualisation). */
        lienRecevoir(l) {
            if (this.isHost) {
                // L'animateur est la référence : une actualisation partie avant son dernier geste ne doit pas l'annuler
                if (this.lienBusy || Date.now() - this._lienMoi < 4000 || (l?.id ?? null) === this._lienId) return;
                l ? this.lienOuvrir(l) : this.lienFermer();
                return;
            }
            if (!l) { this.lienFermer(); return; }
            if (l.id !== this._lienId) { this.lienMasque = false; this.lienOuvrir(l); return; }
            if (this.lien && l.at < this.lien.at) return;
            this.lien = l; this._lienRecu = Date.now(); this.lienSuivre();
        },

        async lienOuvrir(l) {
            this.lienFermer();
            if (this.status !== 'live') return;
            this.lien = l; this._lienId = l.id; this._lienRecu = Date.now(); this._lienEnvoi = null; this._lienAJoue = false;
            this.lienErreur = ''; this.lienBloque = false; this.lienSon = true; this.lienJoue = !!l.playing;
            await new Promise((ok) => this.$nextTick(ok));
            this.lienMiseEnPage();
            if (this.lienMasque || this._lienId !== l.id) return;
            const zone = document.createElement('div');
            zone.className = 'lv-lien-zone';
            this.$refs.lien.replaceChildren(zone);
            let lecteur;
            try {
                lecteur = window.noReactive(await creerLecteur(zone, l, { erreur: (k) => this.lienEchec(k), bloque: () => this.lienSansGeste() }));
            } catch (e) { console.warn('Lien', e); this.lienEchec('illisible'); return; }
            if (this._lienId !== l.id || this.lienMasque) { lecteur.destroy(); return; }
            this._lecteur = lecteur;
            this._lienBoucle = setInterval(() => this.lienTic(), 1000);
            const debut = this.lienCible();
            if (debut > 2) lecteur.seek(debut);
            if (this.lien.playing) lecteur.play(); else lecteur.pause();
            this.lienAntiEcho();
            // Lecture refusée par le navigateur sans un geste : on la lance sans le son, puis on propose de le remettre
            setTimeout(() => { if (this._lienId === l.id) this.lienVerifier(); }, 4000);
        },

        lienFermer() {
            clearInterval(this._lienBoucle);
            try { this._lecteur?.destroy(); } catch {}
            this._lecteur = null;
            this.$refs.lien?.replaceChildren();
            if (!this.lien) return;
            this.lien = null; this._lienId = null; this.lienErreur = ''; this.lienBloque = false;
            this.lienMiseEnPage(); this.lienAntiEcho();
        },

        lienMiseEnPage() { this.$nextTick(() => (this.applyLayout ? this.applyLayout() : this.arrange?.())); },
        /** Le haut-parleur joue le lien : le micro doit en ôter l'écho, comme avec la voix d'un invité. */
        lienSonne() { return !!this.lien && this.lienSon && !['image', 'card'].includes(this.lien.mode); },
        lienAntiEcho() { if (this.role && this.role !== 'viewer') this.applyMic?.(); },
        lienHaut() { return !!this.lien && (this.lien.vertical || this.lien.mode === 'card'); },
        lienSynchrone() { return !!this.lien && SYNCHRONES.includes(this.lien.mode); },

        /** Où doit en être la vidéo maintenant. */
        lienCible() {
            const l = this.lien; if (!l) return 0;
            return Number(l.position) + (l.playing ? Number(l.elapsed || 0) + (Date.now() - this._lienRecu) / 1000 : 0);
        },

        /** Spectateur : s'aligner sur l'animateur. */
        lienSuivre() {
            const p = this._lecteur; if (!p || !this.lienSynchrone()) return;
            const s = p.state(); if (!s.ready) return;
            const cible = this.lienCible();
            if (this.lien.playing) {
                if (!s.playing) p.play();
                if (s.known && !s.direct && Math.abs(s.position - cible) > 3) p.seek(cible);
            } else {
                p.pause();
                if (s.known && !s.direct && Math.abs(s.position - cible) > 1.5) p.seek(cible);
            }
        },

        lienTic() {
            const p = this._lecteur; if (!p || !this.lienSynchrone()) return;
            const s = p.state(); if (!s.ready || !s.known) return;
            if (!this.isHost) return;
            this.lienJoue = s.playing;
            // Tant que la vidéo n'a pas démarré chez l'animateur (chargement, lecture refusée), son arrêt n'est pas une pause voulue
            if (s.playing) this._lienAJoue = true;
            if (!this._lienAJoue) return;
            const e = this._lienEnvoi;
            const attendu = e ? e.position + (e.playing ? (Date.now() - e.at) / 1000 : 0) : null;
            if (!e || e.playing !== s.playing || (!s.direct && Math.abs(s.position - attendu) > 2.5) || Date.now() - e.at > 15000) this.lienEnvoyer(s.playing, s.position);
        },

        async lienEnvoyer(playing, position) {
            this._lienEnvoi = { playing, position, at: Date.now() };
            this.lien.playing = playing; this.lien.position = position; this.lien.elapsed = 0; this._lienRecu = Date.now();
            await api(`/live/${this.id}/lien`, 'PATCH', { id: this._lienId, playing, position: Math.max(0, position || 0) }).catch(() => {});
        },

        lienVerifier() {
            const p = this._lecteur; if (!p || !this.lien?.playing || !this.lienSynchrone()) return;
            const s = p.state();
            if (s.known && !s.playing) this.lienSansGeste();
        },
        lienSansGeste() {
            if (!this._lecteur) return;
            const id = this._lienId;
            this.lienSon = false; this._lecteur.mute(true); this._lecteur.play();
            setTimeout(() => { if (this._lienId === id && this._lecteur) { const s = this._lecteur.state(); this.lienBloque = s.known && !s.playing; } }, 2000);
        },
        /** Bouton « Lancer » ou « Activer le son » : un geste, que le navigateur accepte. */
        lienLancer() {
            const p = this._lecteur; if (!p) return;
            this.lienBloque = false; this.lienSon = true; p.mute(false);
            if (this.lien.playing) p.play();
            if (this.lienSynchrone() && !p.state().direct) p.seek(this.lienCible());
            this.lienAntiEcho();
        },
        lienCouper() { this.lienSon = !this.lienSon; this._lecteur?.mute(!this.lienSon); this.lienAntiEcho(); },

        /** Animateur : lecture ou pause pour tout le monde. */
        lienBascule() {
            const p = this._lecteur; if (!p) return;
            const s = p.state();
            const playing = !(s.known ? s.playing : this.lien.playing);
            playing ? p.play() : p.pause();
            this.lienJoue = playing; this._lienAJoue = true;
            this.lienEnvoyer(playing, s.known ? s.position : this.lienCible());
        },

        /** Spectateur : cacher le contenu chez lui (et économiser ses données), puis le revoir. */
        lienMasquer() {
            this.lienMasque = true;
            clearInterval(this._lienBoucle);
            try { this._lecteur?.destroy(); } catch {}
            this._lecteur = null; this.$refs.lien?.replaceChildren(); this.lienMiseEnPage();
        },
        lienRevoir() { this.lienMasque = false; const l = this.lien; if (l) this.lienOuvrir(l); },

        lienEchec(genre) {
            this.lienErreur = genre === 'refuse'
                ? (this.isHost ? trad('L\'auteur de cette vidéo interdit de la lire ailleurs que sur son site. Choisissez-en une autre, ou utilisez le partage d\'écran.') : trad('Cette vidéo ne peut pas être lue ici.'))
                : trad('Ce contenu n\'a pas pu être lu.');
        },

        async lienColler() {
            try { this.lienSaisie = (await navigator.clipboard.readText()) || this.lienSaisie; }
            catch { window.toast?.(trad('Appuyez longuement dans le champ, puis « Coller ».'), 'info'); }
        },
        async lienDiffuser() {
            const url = this.lienSaisie.trim(); if (!url || this.lienBusy) return;
            this.lienBusy = true;
            try {
                const { ok, data } = await api(`/live/${this.id}/lien`, 'POST', { url });
                if (!ok) { window.toast?.(data.errors?.url?.[0] || data.message || trad('Ce lien ne peut pas être diffusé.'), 'error'); return; }
                this.lienSaisie = ''; this.panel = null; this._lienMoi = Date.now();
                this.ecranArreter?.();   // un seul contenu à l'écran à la fois
                this.lienOuvrir(data.lien);
                if (data.lien.mode === 'card') window.toast?.(trad('Ce site n\'autorise pas l\'affichage dans le live : vos spectateurs voient une carte avec un bouton « Ouvrir ».'), 'warning');
                else if (!SYNCHRONES.includes(data.lien.mode) && data.lien.mode !== 'image') window.toast?.(trad('Lien diffusé. Chaque spectateur lance la lecture sur son écran.'), 'info');
                else window.toast?.(trad('Lien diffusé. Vous commandez la lecture.'), 'success');
            } catch { window.toast?.(trad('Réseau indisponible. Réessayez.'), 'error'); }
            finally { this.lienBusy = false; }
        },
        async lienRetirer() {
            this._lienMoi = Date.now();
            const { ok } = await api(`/live/${this.id}/lien`, 'DELETE');
            if (!ok) { window.toast?.(trad('Action impossible'), 'error'); return; }
            this.panel = null; this.lienFermer();
        },
    };
}
