/* Service worker d'Attasa Book : affiche les notifications push et ouvre la bonne page au clic.
   Il ne met rien en cache et n'intercepte aucune requête. */
self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', (e) => e.waitUntil(self.clients.claim()));

self.addEventListener('push', (event) => {
  let d = {};
  try { d = event.data ? event.data.json() : {}; } catch (e) { d = { body: event.data ? event.data.text() : '' }; }
  // Si le site est ouvert et visible, l'information arrive déjà en temps réel : pas de notification en double
  event.waitUntil(self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((list) => {
    if (list.some((c) => c.visibilityState === 'visible' && c.focused)) return;
    return self.registration.showNotification(d.title || 'Attasa Book', {
    body: d.body || '',
    icon: d.icon || '/favicon.svg',
    badge: '/favicon.svg',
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
