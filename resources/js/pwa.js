/**
 * Installation de l'application (PWA) : enregistre le service worker, capte l'invite d'installation du navigateur
 * et expose le magasin Alpine « pwa » utilisé par le bandeau et la page /installer.
 */
import { registerOffline } from './offline.js';
import { registerOutbox } from './outbox.js';

export function registerPwa(Alpine) {
    registerOffline(Alpine);
    registerOutbox(Alpine);
    const ua = navigator.userAgent || '';
    const inDesktopApp = /AttasaDesktop\//.test(ua);
    // Ouverte depuis NOTRE application Android : son adresse de lancement porte « source=twa » (toutes les versions).
    // Ni l'un ni l'autre ne survit au changement de page : on le retient pour l'onglet, sinon la mise à jour
    // ne serait proposée que sur le tout premier écran. Un lien ouvert depuis une autre application ne compte pas.
    const lancement = new URLSearchParams(location.search).get('source') === 'twa'
        || (document.referrer || '').startsWith('android-app://com.attasabook.app');
    try { if (lancement) sessionStorage.setItem('attasa_dans_app', '1'); } catch { /* navigation privée */ }
    let retenu = false;
    try { retenu = sessionStorage.getItem('attasa_dans_app') === '1'; } catch { /* idem */ }
    const inAndroidApp = lancement || retenu;
    const standalone = window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true || inDesktopApp || inAndroidApp
        || (document.referrer || '').startsWith('android-app://');
    const ios = /iPad|iPhone|iPod/.test(ua) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
    const safariIos = ios && /Safari/.test(ua) && !/CriOS|FxiOS|EdgiOS|OPiOS/.test(ua);
    const os = ios ? 'ios' : /Android/i.test(ua) ? 'android' : /Windows/i.test(ua) ? 'windows' : /Mac/i.test(ua) ? 'macos' : /Linux|X11/i.test(ua) ? 'linux' : 'other';
    const OS_LABEL = { android: 'Android', windows: 'Windows', macos: 'Mac', linux: 'Linux' };
    // Le bandeau ne s'affiche que sur l'accueil et les pages d'entrée : jamais par-dessus un menu, un lecteur vidéo ou un studio
    const bannerPage = /^\/(login|register|decouvrir|explorer)?\/?$/.test(location.pathname);
    let deferred = null;
    const DISMISS_KEY = 'attasa_install_dismissed';
    const dismissedRecently = () => { const t = +localStorage.getItem(DISMISS_KEY) || 0; return Date.now() - t < 14 * 864e5; };

    /* ── Qui a déjà l'application ? ───────────────────────────────────────────────────────────
     * On ne propose jamais d'installer à quelqu'un qui a déjà l'application : on lui propose au plus
     * la mise à jour, et seulement si sa version est en retard.
     *  - l'application Android ouvre le site avec « ?appv=<version> » : on retient ce numéro ;
     *  - une ancienne version n'envoie rien : elle est donc en retard, et on le lui dit ;
     *  - dans un navigateur, getInstalledRelatedApps() signale que l'application est déjà installée.
     */
    const APPV_KEY = 'attasa_app_version';
    const MAJ_KEY = 'attasa_maj_plus_tard';
    try {
        const v = new URLSearchParams(location.search).get('appv');
        if (v && /^\d+$/.test(v)) localStorage.setItem(APPV_KEY, v);
    } catch { /* navigation privée */ }
    const versionInstallee = () => { try { return +localStorage.getItem(APPV_KEY) || 0; } catch { return 0; } };
    const majRepousee = () => { try { return Date.now() - (+localStorage.getItem(MAJ_KEY) || 0) < 3 * 864e5; } catch { return false; } };

    Alpine.store('pwa', {
        standalone,                     // déjà utilisée comme application (PWA, APK ou ordinateur)
        inAndroidApp,                   // ouverte depuis l'application Android installée
        installed: false,               // installée pendant cette visite
        nativeInstalled: false,         // l'application Android est déjà installée sur l'appareil
        updateAvailable: false,         // une version plus récente de l'application Android est en ligne
        majLancee: false,               // « Mettre à jour » a été touché : on explique la suite
        appVersion: 0,                  // version de l'application Android proposée par le site
        package: '',
        canPrompt: false,               // le navigateur propose l'installation en un clic
        ios, safariIos, os,
        osLabel: OS_LABEL[os] || '',
        links: {},                      // téléchargements disponibles (fichier de l'application) par plateforme
        dlUrl: null,                    // celui qui correspond à l'appareil du visiteur
        showBanner: false,
        setLinks(links) {
            this.links = links || {};
            this.dlUrl = this.links[os] || (os === 'linux' ? this.links.linux_deb : null) || null;
        },
        /** Application Android proposée par le site : son identifiant et sa version. */
        setApp(app) {
            this.package = app?.package || '';
            this.appVersion = +app?.version || 0;
            // Dans l'application : on ne propose rien, sauf la mise à jour si la version installée est en retard.
            if (inAndroidApp) {
                this.updateAvailable = !!this.links.android && this.appVersion > versionInstallee() && !majRepousee();
                return;
            }
            // Dans un navigateur : si l'application est déjà installée sur l'appareil, pas d'invitation du tout.
            if (navigator.getInstalledRelatedApps && this.package) {
                navigator.getInstalledRelatedApps().then((apps) => {
                    if (!apps.some((a) => a.id === this.package)) return;
                    this.nativeInstalled = true;
                    this.showBanner = false;
                }).catch(() => { /* navigateur sans cette fonction : on en reste là */ });
            }
        },
        /** Mise à jour repoussée : on n'en reparle pas avant trois jours. */
        plusTardMaj() { try { localStorage.setItem(MAJ_KEY, String(Date.now())); } catch {} this.updateAvailable = false; },
        offline: !navigator.onLine,

        async install() {
            if (!deferred) return false;
            deferred.prompt();
            const { outcome } = await deferred.userChoice;
            deferred = null;
            this.canPrompt = false; this.showBanner = false;
            if (outcome === 'accepted') this.installed = true;
            return outcome === 'accepted';
        },
        dismiss() { localStorage.setItem(DISMISS_KEY, String(Date.now())); this.showBanner = false; },
    });
    const store = () => Alpine.store('pwa');

    window.addEventListener('beforeinstallprompt', (e) => {
        e.preventDefault();
        deferred = e;
        const s = store();
        s.canPrompt = true;
        s.showBanner = bannerPage && !standalone && !s.nativeInstalled && !dismissedRecently() && !document.body?.hasAttribute('data-no-install-banner');
    });
    window.addEventListener('appinstalled', () => { const s = store(); s.installed = true; s.canPrompt = false; s.showBanner = false; deferred = null; });
    window.addEventListener('online',  () => { store().offline = false; });
    window.addEventListener('offline', () => { store().offline = true; });

    // Navigateurs sans invite d'installation (Firefox, Safari bureau, Samsung Internet…) ou qui tardent à la proposer :
    // on propose quand même, après quelques secondes, le fichier de l'application ou la page « Installer ».
    if (!standalone) {
        document.addEventListener('alpine:initialized', () => {
            setTimeout(() => {
                const s = store();
                if (bannerPage && !s.showBanner && !s.installed && !s.nativeInstalled && !dismissedRecently() && !document.body.hasAttribute('data-no-install-banner')) s.showBanner = true;
            }, 5000);
        });
    }

    // Safari (iPhone/iPad) n'a pas d'invite : on explique « Partager → Sur l'écran d'accueil »
    if (safariIos && !standalone && !dismissedRecently()) {
        document.addEventListener('alpine:initialized', () => { store().showBanner = bannerPage && !document.body.hasAttribute('data-no-install-banner'); });
    }

    if ('serviceWorker' in navigator && window.isSecureContext) {
        window.addEventListener('load', () => navigator.serviceWorker.register('/sw.js', { scope: '/' }).catch(() => {}));
    }
}
