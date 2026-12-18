/* Service worker d'Attasa Book.
   1. Notifications push : affichage et ouverture de la bonne page au clic.
   2. Installation (PWA) : les fichiers statiques (/build, /icons, /images) sont mis en cache, et une page « hors ligne »
      remplace l'erreur du navigateur quand la connexion tombe.
   Jamais mis en cache : pages HTML, données personnelles, requêtes API, WebSocket, envois (POST), médias privés. */
const VERSION = 'attasa-v2';
const STATIC = VERSION + '-static';
const PRECACHE = ['/offline', '/favicon.svg', '/icons/icon-192.png', '/icons/icon-512.png', '/icons/badge-96.png'];

self.addEventListener('install', (e) => {
  e.waitUntil(caches.open(STATIC).then((c) => c.addAll(PRECACHE)).catch(() => {}).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (e) => {
  e.waitUntil((async () => {
    const keys = await caches.keys();
    await Promise.all(keys.filter((k) => k.startsWith('attasa-') && k !== STATIC).map((k) => caches.delete(k)));
    if (self.registration.navigationPreload) await self.registration.navigationPreload.enable().catch(() => {});
    await self.clients.claim();
  })());
});

const isStatic = (url) => url.origin === self.location.origin && (/^\/(build|icons|images)\//.test(url.pathname) || url.pathname === '/favicon.svg' || url.pathname === '/manifest.webmanifest');

self.addEventListener('fetch', (event) => {
  const req = event.request;
  if (req.method !== 'GET') return;
  const url = new URL(req.url);
  if (url.origin !== self.location.origin) return;

  // Navigation : réseau d'abord ; hors ligne → page dédiée (la page elle-même n'est jamais stockée)
  if (req.mode === 'navigate') {
    event.respondWith((async () => {
      try {
        const pre = await event.preloadResponse;
        return pre || await fetch(req);
      } catch (e) {
        const c = await caches.open(STATIC);
        return (await c.match('/offline')) || new Response('Vous êtes hors ligne.', { status: 503, headers: { 'Content-Type': 'text/plain; charset=utf-8' } });
      }
    })());
    return;
  }

  if (!isStatic(url)) return;

  // Fichiers statiques : cache d'abord pour /build (noms hachés), sinon cache + mise à jour en arrière-plan
  const hashed = url.pathname.startsWith('/build/');
  event.respondWith((async () => {
    const cache = await caches.open(STATIC);
    const hit = await cache.match(req);
    if (hit && hashed) return hit;
    const refresh = fetch(req).then((res) => { if (res.ok && res.type === 'basic') cache.put(req, res.clone()); return res; });
    if (hit) { refresh.catch(() => {}); return hit; }
    return refresh;
  })());
});

self.addEventListener('push', (event) => {
  let d = {};
  try { d = event.data ? event.data.json() : {}; } catch (e) { d = { body: event.data ? event.data.text() : '' }; }
  // Si le site est ouvert et visible, l'information arrive déjà en temps réel : pas de notification en double
  event.waitUntil(self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((list) => {
    if (list.some((c) => c.visibilityState === 'visible' && c.focused)) return;
    return self.registration.showNotification(d.title || 'Attasa Book', {
    body: d.body || '',
    icon: d.icon || '/icons/icon-192.png',
    badge: '/icons/badge-96.png',
    tag: d.tag || undefined,
    renotify: !!d.tag,
    data: { url: d.url || '/' },
    });
  }));
});

self.addEventListener('notificationclick', (event) => {
  event.notification.close();
  // Seules les pages de ce site sont ouvertes
  let url = (event.notification.data && event.notification.data.url) || '/';
  try { const u = new URL(url, self.location.origin); url = u.origin === self.location.origin ? u.pathname + u.search + u.hash : '/'; } catch (e) { url = '/'; }
  event.waitUntil(self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((list) => {
    for (const c of list) { if ('focus' in c) { c.navigate(url).catch(() => {}); return c.focus(); } }
    return self.clients.openWindow(url);
  }));
});
