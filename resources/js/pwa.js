/**
 * Installation de l'application (PWA) : enregistre le service worker, capte l'invite d'installation du navigateur
 * et expose le magasin Alpine « pwa » utilisé par le bandeau et la page /installer.
 */
import { registerOffline } from './offline.js';

export function registerPwa(Alpine) {
    registerOffline(Alpine);
    const ua = navigator.userAgent || '';
    const inDesktopApp = /AttasaDesktop\//.test(ua);
    const inAndroidApp = (document.referrer || '').startsWith('android-app://');
    const standalone = window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true || inDesktopApp || inAndroidApp;
    const ios = /iPad|iPhone|iPod/.test(ua) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
    const safariIos = ios && /Safari/.test(ua) && !/CriOS|FxiOS|EdgiOS|OPiOS/.test(ua);
    let deferred = null;
    const DISMISS_KEY = 'attasa_install_dismissed';
    const dismissedRecently = () => { const t = +localStorage.getItem(DISMISS_KEY) || 0; return Date.now() - t < 14 * 864e5; };

    Alpine.store('pwa', {
        standalone,                     // déjà utilisée comme application (PWA, APK ou ordinateur)
        installed: false,               // installée pendant cette visite
        canPrompt: false,               // le navigateur propose l'installation en un clic
        ios, safariIos,
        showBanner: false,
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
        s.showBanner = !standalone && !dismissedRecently() && !document.body?.hasAttribute('data-no-install-banner');
    });
    window.addEventListener('appinstalled', () => { const s = store(); s.installed = true; s.canPrompt = false; s.showBanner = false; deferred = null; });
    window.addEventListener('online',  () => { store().offline = false; });
    window.addEventListener('offline', () => { store().offline = true; });

    // Safari (iPhone/iPad) n'a pas d'invite : on explique « Partager → Sur l'écran d'accueil »
    if (safariIos && !standalone && !dismissedRecently()) {
        document.addEventListener('alpine:initialized', () => { store().showBanner = !document.body.hasAttribute('data-no-install-banner'); });
    }

    if ('serviceWorker' in navigator && window.isSecureContext) {
        window.addEventListener('load', () => navigator.serviceWorker.register('/sw.js', { scope: '/' }).catch(() => {}));
    }
}
