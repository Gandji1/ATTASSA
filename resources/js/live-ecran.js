/**
 * Partage d'écran dans un live.
 *
 * - Ordinateur : le navigateur (ou l'application Windows / Mac) propose de choisir une fenêtre, un onglet ou tout l'écran ;
 *   la page publie cette image, avec son son si on le veut, en plus de la caméra et du micro.
 * - Android : le navigateur ne sait pas capturer l'écran. L'application installée le fait (voir live-ecran-android.js).
 *
 * Chez tout le monde, l'écran partagé s'affiche en haut, la caméra et la discussion en dessous.
 */

/** Une minuterie qui continue à pleine cadence quand l'onglet passe derrière une autre application. */
function horloge(fn, ms) {
    try {
        const adresse = URL.createObjectURL(new Blob([`setInterval(() => postMessage(0), ${ms})`], { type: 'text/javascript' }));
        const w = new Worker(adresse);
        URL.revokeObjectURL(adresse);
        w.onmessage = fn;
        return () => w.terminate();
    } catch {
        const id = setInterval(fn, ms);
        return () => clearInterval(id);
    }
}

export const ecranNavigateur = () => !!navigator.mediaDevices?.getDisplayMedia && !/Android|iPhone|iPad/i.test(navigator.userAgent);

/** Partie de la page d'un live : ajoutée aux composants Alpine (membres et visiteurs). */
export function ecranMixin(api) {
    return {
        ecran: false, ecranSon: true, ecranAvecSon: false, ecranMuet: false, ecranBusy: false, ecranDistant: false, ecranHaut: false,
        _ecranFlux: null, _ecranPubs: [], _ecranStop: null, _ecranVideo: null,
        // Téléphone Android : c'est l'application installée qui diffuse
        ecranNatif: false, ecranLienApp: '', ecranAppPerimee: false, ecranCodeErreur: '', _ecranAvant: null,

        // ═════════════ ce que tout le monde voit ═════════════
        /** Image de l'écran reçue (ou la mienne, en aperçu) : posée dans le cadre du haut. */
        ecranAfficher(video) {
            video.muted = true; video.playsInline = true; video.autoplay = true;
            const forme = () => { if (video.videoWidth) { this.ecranHaut = video.videoHeight > video.videoWidth; this.lienMiseEnPage(); } };
            video.addEventListener('loadedmetadata', forme); video.addEventListener('resize', forme);
            this._ecranVideo = window.noReactive(video);
            this.$nextTick(() => { this.ecranCadre()?.replaceChildren(video); video.play().catch(() => {}); forme(); this.lienMiseEnPage(); });
        },
        ecranCadre() { return document.querySelector('.lv-ecran > .lv-lien-ecran'); },
        /** Appelé par la salle vidéo quand la piste d'écran de quelqu'un arrive ou s'en va. */
        ecranRecevoir(track, on) {
            if (on) { this.ecranDistant = true; this.ecranAfficher(track.attach()); return; }
            track.detach().forEach((el) => el.remove());
            this.ecranDistant = false; this._ecranVideo = null; this.ecranCadre()?.replaceChildren(); this.lienMiseEnPage();
        },
        ecranOublier() { this.ecranDistant = false; this.ecranNatif = false; if (!this.ecran) { this._ecranVideo = null; this.ecranCadre()?.replaceChildren(); } this.lienMiseEnPage(); },
        ecranVisible() { return this.ecran || this.ecranDistant || this.ecranNatif; },
        /** 'ordinateur' (le navigateur sait capturer), 'android' (l'application installée le fait) ou 'aucun'. */
        ecranMode() { return ecranNavigateur() ? 'ordinateur' : (/Android/i.test(navigator.userAgent) ? 'android' : 'aucun'); },
        /** Le son de l'application sort de cet appareil pendant qu'on parle : le micro doit en ôter l'écho. */
        ecranSonne() { return this.ecran && this.ecranAvecSon && !this.ecranMuet; },
        ecranAgrandir() {
            const v = this._ecranVideo; if (!v) return;
            if (v.requestFullscreen) v.requestFullscreen().catch(() => {}); else v.webkitEnterFullscreen?.();
        },

        // ═════════════ partage depuis un téléphone Android (application installée) ═════════════
        /** À l'ouverture du panneau : obtenir un code à usage unique et préparer le lien qui ouvre l'application. */
        async ecranPreparer() {
            if (this.ecranMode() !== 'android' || this.ecranNatif) return;
            this.ecranLienApp = ''; this.ecranCodeErreur = '';
            let version = 0;
            try { version = +localStorage.getItem('attasa_app_version') || 0; } catch {}
            // Dans l'application installée mais trop ancienne : proposer la mise à jour, pas un lien qui échouerait
            this.ecranAppPerimee = !!window.Alpine?.store('pwa')?.inAndroidApp && version < Number(document.querySelector('[data-ecran-depuis]')?.dataset.ecranDepuis || 0);
            if (this.ecranAppPerimee) return;
            try {
                const { ok, data } = await api(`/live/${this.id}/ecran/code`, 'POST');
                if (!ok || !data.code) throw new Error(data.message || trad('Le partage d\'écran n\'a pas pu démarrer.'));
                const repli = encodeURIComponent(location.origin + '/installer');
                this.ecranLienApp = `intent://ecran?code=${data.code}#Intent;scheme=attasa;package=${window.Alpine?.store('pwa')?.package || 'com.attasabook.app'};S.browser_fallback_url=${repli};end`;
            } catch (e) { this.ecranCodeErreur = e.message || trad('Le partage d\'écran n\'a pas pu démarrer.'); }
        },
        /** Le lien vers l'application vient d'être touché : le micro et la caméra de la page se retirent, l'application prend le relais. */
        async ecranAndroidLancer() {
            this.panel = null;
            await this.ecranLaisserPlace();
            clearTimeout(this._ecranAttente);
            this._ecranRetour ??= () => {
                if (document.hidden || this.ecranNatif || !this._ecranAvant) return;
                clearTimeout(this._ecranAttente);
                // Revenu sans avoir démarré le partage : tout reprend comme avant
                this._ecranAttente = setTimeout(() => { if (!this.ecranNatif) this.ecranReprendre(); }, 6000);
            };
            document.addEventListener('visibilitychange', this._ecranRetour);
        },
        async ecranLaisserPlace() {
            // Page rechargée pendant un partage (la salle n'est pas encore ouverte) : tout sera à rallumer après lui
            if (!this._ecranAvant) this._ecranAvant = this.room ? { mic: this.micOn, cam: this.camOn } : { mic: true, cam: true };
            if (!this.room) { this.micOn = false; this.camOn = false; return; }
            if (this.micOn) this.micOn = await this.enableMic(false, true);
            if (this.camOn) this.camOn = await this.enableCam(false, true);
        },
        async ecranReprendre() {
            const avant = this._ecranAvant; if (!avant) return;
            this._ecranAvant = null;
            if (this._ecranRetour) document.removeEventListener('visibilitychange', this._ecranRetour);
            if (!this.room) return;
            if (avant.mic) this.micOn = await this.enableMic(true, true);
            if (avant.cam) this.camOn = await this.enableCam(true, true);
            await this.hostExtras();   // vignette et enregistrement, s'ils n'avaient pas encore démarré
        },
        /** L'application a commencé (ou fini) de diffuser l'écran de ce téléphone. */
        async ecranAppEtat(actif) {
            if (actif) {
                clearTimeout(this._ecranAttente);
                this.ecranNatif = true; this.panel = null; this.lienMiseEnPage();
                await this.ecranLaisserPlace();
                if (this.lien) await this.lienRetirer();
                return;
            }
            if (!this.ecranNatif) return;
            this.ecranNatif = false; this.lienMiseEnPage();
            await this.ecranReprendre();
        },
        async ecranArreterApp() {
            const r = await api(`/live/${this.id}/ecran`, 'DELETE').catch(() => null);
            if (!r?.ok) window.toast?.(r?.data?.message || trad('Le partage n\'a pas pu être arrêté. Arrêtez-le depuis la notification « Partage en cours ».'), 'error');
        },

        // ═════════════ partage depuis l'ordinateur ═════════════
        async ecranDemarrer() {
            if (this.ecranBusy || this.ecran || !this.room) return;
            this.ecranBusy = true;
            try {
                const options = {
                    video: { frameRate: { ideal: 24, max: 30 }, width: { max: 1920 }, height: { max: 1920 } },
                    // Le son de l'application tel quel : les traitements de la voix abîmeraient la musique
                    audio: this.ecranSon ? { echoCancellation: false, noiseSuppression: false, autoGainControl: false, restrictOwnAudio: true } : false,
                    selfBrowserSurface: 'exclude', systemAudio: 'include', surfaceSwitching: 'include',
                };
                const controle = window.CaptureController ? new window.CaptureController() : null;
                if (controle) options.controller = controle;
                const flux = await navigator.mediaDevices.getDisplayMedia(options);
                // La fenêtre choisie passe au premier plan : il reste à y lancer le contenu
                try { controle?.setFocusBehavior('focus-captured-surface'); } catch {}
                this._ecranFlux = window.noReactive(flux);
                flux.getVideoTracks()[0].addEventListener('ended', () => this.ecranArreter());
                await this.ecranPublier();
                this.panel = null;
                if (this.lien) await this.lienRetirer();
                if (this.ecranSon && !this.ecranAvecSon) window.toast?.(trad('Partage sans son. Pour l\'avoir, recommencez en cochant « Partager l\'audio » (un onglet du navigateur, ou tout l\'écran sous Windows).'), 'warning');
                else window.toast?.(trad('Votre écran est diffusé. Ouvrez ce que vous voulez montrer.'), 'success');
            } catch (e) {
                if (e?.name !== 'NotAllowedError' && e?.name !== 'AbortError') { console.warn('Écran', e); window.toast?.(trad('Le partage d\'écran n\'a pas pu démarrer.'), 'error'); }
                this.ecranArreter();
            } finally { this.ecranBusy = false; }
        },
        /** Publie la capture en cours dans la salle (au démarrage, et après une reconnexion). */
        async ecranPublier() {
            const flux = this._ecranFlux; if (!flux || !this.room) return;
            // La salle reçoit des copies des pistes : quitter ou rétablir la connexion les arrête, la capture choisie reste ouverte
            const [video, audio] = [flux.getVideoTracks()[0], flux.getAudioTracks()[0]];
            if (video?.readyState !== 'live') return;
            const muet = this.ecranMuet;
            const { Track, VideoPreset } = await import('livekit-client');
            const lp = this.room.localParticipant;
            video.contentHint = 'motion';
            this._ecranPubs = window.noReactive([await lp.publishTrack(video.clone(), {
                source: Track.Source.ScreenShare, name: 'screen', simulcast: true,
                videoEncoding: { maxBitrate: 1_800_000, maxFramerate: 24 }, screenShareSimulcastLayers: [new VideoPreset(640, 360, 400_000, 15)],
            })]);
            if (audio) this._ecranPubs.push(await lp.publishTrack(audio.clone(), { source: Track.Source.ScreenShareAudio, name: 'screen-audio', dtx: false, red: true, audioPreset: { maxBitrate: 96_000 } }));
            this.ecran = true; this.ecranAvecSon = !!audio; this.ecranMuet = muet && !!audio;
            if (this.ecranMuet) await this._ecranPubs[1].mute();
            const apercu = document.createElement('video');
            apercu.srcObject = new MediaStream([video]);
            this.ecranAfficher(apercu);
            // La caméra et la rediffusion continuent de se dessiner pendant qu'on travaille dans une autre fenêtre
            this._ecranStop ??= window.noReactive({ stop: horloge(() => { if (document.hidden) { this.cam?.draw(); this.comp?.draw(); } }, 50) });
            this.applyMic();
            this.recEvaluate?.();
        },
        async ecranArreter() {
            const flux = this._ecranFlux, pubs = this._ecranPubs;
            this._ecranFlux = null; this._ecranPubs = [];
            this._ecranStop?.stop(); this._ecranStop = null;
            const etait = this.ecran;
            this.ecran = false; this.ecranAvecSon = false; this.ecranMuet = false;
            for (const p of pubs) { try { await this.room?.localParticipant.unpublishTrack(p.track, true); } catch {} }
            flux?.getTracks().forEach((t) => t.stop());
            if (!etait) return;
            this._ecranVideo = null; this.ecranCadre()?.replaceChildren();
            this.lienMiseEnPage(); this.applyMic();
            this.mixer?.setRemote('ecran', null);
        },
        /** Avec ou sans le son de l'application, sans arrêter le partage. */
        async ecranSonBascule() {
            const pub = this._ecranPubs.find((p) => p.kind === 'audio');
            if (!pub) { window.toast?.(trad('Ce partage a été lancé sans son. Arrêtez-le puis recommencez avec le son.'), 'info'); return; }
            this.ecranMuet = !this.ecranMuet;
            this.ecranMuet ? await pub.mute() : await pub.unmute();
        },
        /** Pour la rediffusion : l'image et le son partagés depuis cet ordinateur. */
        ecranPourRediffusion() { return this.ecran ? this._ecranVideo : null; },
        ecranSonPourRediffusion() { return this.ecran && !this.ecranMuet ? this._ecranFlux?.getAudioTracks()[0] || null : null; },
    };
}
