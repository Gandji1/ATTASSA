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
    const inAndroidApp = (document.referrer || '').startsWith('android-app://');
    const standalone = window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true || inDesktopApp || inAndroidApp;
    const ios = /iPad|iPhone|iPod/.test(ua) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
    const safariIos = ios && /Safari/.test(ua) && !/CriOS|FxiOS|EdgiOS|OPiOS/.test(ua);
    const os = ios ? 'ios' : /Android/i.test(ua) ? 'android' : /Windows/i.test(ua) ? 'windows' : /Mac/i.test(ua) ? 'macos' : /Linux|X11/i.test(ua) ? 'linux' : 'other';
    const OS_LABEL = { android: 'Android', windows: 'Windows', macos: 'Mac', linux: 'Linux' };
    // Le bandeau ne s'affiche que sur l'accueil et les pages d'entrée : jamais par-dessus un menu, un lecteur vidéo ou un studio
    const bannerPage = /^\/(login|register|decouvrir|explorer)?\/?$/.test(location.pathname);
    let deferred = null;
    const DISMISS_KEY = 'attasa_install_dismissed';
    const dismissedRecently = () => { const t = +localStorage.getItem(DISMISS_KEY) || 0; return Date.now() - t < 14 * 864e5; };

    Alpine.store('pwa', {
        standalone,                     // déjà utilisée comme application (PWA, APK ou ordinateur)
        installed: false,               // installée pendant cette visite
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
        s.showBanner = bannerPage && !standalone && !dismissedRecently() && !document.body?.hasAttribute('data-no-install-banner');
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
                if (bannerPage && !s.showBanner && !s.installed && !dismissedRecently() && !document.body.hasAttribute('data-no-install-banner')) s.showBanner = true;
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
