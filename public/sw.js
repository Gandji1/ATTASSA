/* Service worker d'Attasa.
   1. Notifications push : affichage et ouverture de la bonne page au clic.
   2. Installation (PWA) : fichiers statiques (/build, /icons, /images) mis en cache, page « hors ligne » de secours.
   3. MODE HORS LIGNE (membre connecté ou visiteur : pages publiques) : tout ce que la personne a VRAIMENT vu (page ouverte, image affichée,
      vidéo lancée) reste disponible 7 jours ; ce qui n'a été que préchargé (sections du menu, vignettes de stories…) 1 h. Réseau d'abord : en ligne, le contenu est toujours le plus récent ; la copie ne sert que
      si le réseau est coupé. Les pages ne sont stockées que si le serveur les marque « membre connecté » (X-Attasa-Auth)
      et jamais celles de paiement, de réglages, de messagerie privée ou d'administration. Tout est effacé à la déconnexion.
   Jamais mis en cache : envois (POST…), WebSocket, données financières et privées, pages de visiteur. */
const VERSION = 'attasa-v7';
const STATIC = VERSION + '-static';
// Ces trois caches survivent aux mises à jour du service worker (le contenu hors ligne ne disparaît pas à chaque version)
const PAGES = 'attasa-offline-pages';
const MEDIA = 'attasa-offline-media';
const META = 'attasa-offline-meta';
const TTL = 60 * 60 * 1000;                 // contenu seulement préchargé (jamais vu) : 1 h après la dernière visite en ligne
const TTL_SEEN = 7 * 24 * 60 * 60 * 1000;   // contenu réellement consulté (page ouverte, image affichée, vidéo lancée) : 7 jours, renouvelés à chaque vue
const MEDIA_BUDGET = 600 * 1024 * 1024;     // plafond du stockage médias hors ligne (le préchargé part d'abord, puis le plus ancien déjà vu)
const MAX_VIDEO = 150 * 1024 * 1024;        // une vidéo plus lourde n'est pas conservée en entier
const MAX_AUDIO = 40 * 1024 * 1024;         // un audio plus lourd n'est pas conservé
// Nouvelle vidéo jamais lancée : on garde le début du fichier. 72 % des octets pour garantir AU MOINS 60 % de la vidéo
// réellement lisible hors ligne (la coupe tombe au milieu d'une image, qui n'est pas décodable). Lisible tel quel : « faststart ».
const PORTION = 0.72;
const MAX_PARTIAL = 48 * 1024 * 1024;       // plafond de ce début de vidéo conservé
const PRECACHE = ['/offline', '/favicon.svg', '/icons/icon-192.png', '/icons/icon-512.png', '/icons/badge-96.png'];

// Pages qui ne sont JAMAIS conservées hors ligne (argent, réglages, messages privés, administration, authentification)
const DENY = /^\/(settings|wallet|ads|admin|logout|login|register|auth|payments?|verification|appeals?|messages|calls|webhooks|broadcasting|installer|push|offline|forgot-password|reset-password|two-factor|password|sw\.js)(\/|$)/;
// Données JSON de lecture rejouables hors ligne (défilement du fil, commentaires)
const JSON_OK = /^\/(feed\/(more|chronological)|decouvrir\/plus|posts\/\d+\/comments|comments\/\d+\/replies)$/;

const stamp = () => String(Date.now());
const isFresh = (ts, seen) => ts && Date.now() - Number(ts) < (seen ? TTL_SEEN : TTL);

self.addEventListener('install', (e) => {
  e.waitUntil(caches.open(STATIC).then((c) => c.addAll(PRECACHE)).catch(() => {}).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (e) => {
  e.waitUntil((async () => {
    const keys = await caches.keys();
    await Promise.all(keys.filter((k) => k.startsWith('attasa-v') && k !== STATIC).map((k) => caches.delete(k)));
    if (self.registration.navigationPreload) await self.registration.navigationPreload.enable().catch(() => {});
    await self.clients.claim();
    await purgeExpired();
  })());
});

/* ───────────── Réglages et index (conservés dans un cache dédié) ───────────── */
let settingsMemo = null;
async function getSettings() {
  if (settingsMemo) return settingsMemo;
  try {
    const hit = await (await caches.open(META)).match('/__settings');
    settingsMemo = hit ? await hit.json() : { enabled: true };
  } catch (e) { settingsMemo = { enabled: true }; }
  return settingsMemo;
}
async function setSettings(v) {
  settingsMemo = { ...(await getSettings()), ...v };
  await (await caches.open(META)).put('/__settings', new Response(JSON.stringify(settingsMemo), { headers: { 'Content-Type': 'application/json' } }));
}

// Index des médias : url → { ts, size, kind }. Les écritures sont mises en file pour ne jamais s'écraser.
let indexQueue = Promise.resolve();
async function readIndex() {
  const hit = await (await caches.open(META)).match('/__media-index');
  return hit ? await hit.json() : {};
}
function updateIndex(mutator) {
  indexQueue = indexQueue.then(async () => {
    const idx = await readIndex();
    await mutator(idx);
    await (await caches.open(META)).put('/__media-index', new Response(JSON.stringify(idx), { headers: { 'Content-Type': 'application/json' } }));
  }).catch(() => {});
  return indexQueue;
}

async function purgeExpired() {
  try {
    const pages = await caches.open(PAGES);
    for (const req of await pages.keys()) {
      const res = await pages.match(req);
      if (!res || !isFresh(res.headers.get('x-attasa-cached-at'), res.headers.get('x-attasa-seen') === '1')) await pages.delete(req);
    }
    const media = await caches.open(MEDIA);
    await updateIndex(async (idx) => {
      for (const [url, m] of Object.entries(idx)) {
        if (!isFresh(m.ts, m.seen)) { await media.delete(url, { ignoreVary: true }); delete idx[url]; }
      }
      for (const req of await media.keys()) if (!idx[req.url]) await media.delete(req);   // entrée orpheline
    });
  } catch (e) { /* purge best-effort */ }
}
async function clearAll() {
  settingsMemo = null;
  await Promise.all([PAGES, MEDIA, META].map((k) => caches.delete(k)));
}
let lastPurge = 0;
const maybePurge = () => { if (Date.now() - lastPurge < 10 * 60 * 1000) return Promise.resolve(); lastPurge = Date.now(); return purgeExpired(); };

/* ───────────── Pages et données JSON ───────────── */
function normalize(url) {
  const u = new URL(url);
  u.searchParams.delete('source');
  u.hash = '';
  return u.href;
}

async function remember(key, res, withTitle, seen = false) {
  const body = await res.clone().blob();
  const headers = new Headers(res.headers);
  headers.set('x-attasa-cached-at', stamp());
  headers.set('x-attasa-seen', seen ? '1' : '0');
  if (withTitle) {
    const m = /<title[^>]*>([^<]{1,160})<\/title>/i.exec(await body.slice(0, 16384).text());
    if (m) headers.set('x-attasa-title', encodeURIComponent(m[1].trim()));
  }
  await (await caches.open(PAGES)).put(key, new Response(body, { status: 200, statusText: 'OK', headers }));
}

async function recall(key) {
  const c = await caches.open(PAGES);
  const hit = await c.match(key, { ignoreVary: true });
  if (!hit) return null;
  if (!isFresh(hit.headers.get('x-attasa-cached-at'), hit.headers.get('x-attasa-seen') === '1')) { await c.delete(key, { ignoreVary: true }); return null; }
  return hit;
}

const storable = (res) => res.status === 200 && !res.redirected && res.type === 'basic' && (res.headers.get('x-attasa-auth') === '1' || res.headers.get('x-attasa-guest') === '1');

async function handleNavigate(event) {
  const req = event.request;
  const url = new URL(req.url);
  try {
    const pre = await event.preloadResponse;
    const res = pre || await fetch(req);
    if (res.status >= 502 && res.status <= 504) throw new Error('serveur indisponible');
    if (!DENY.test(url.pathname) && storable(res) && (await getSettings()).enabled) {
      event.waitUntil(remember(normalize(req.url), res, true, true).then(maybePurge).catch(() => {}));
    }
    return res;
  } catch (e) {
    if (!DENY.test(url.pathname) && (await getSettings()).enabled) {
      const hit = await recall(normalize(req.url));
      if (hit) return hit;
    }
    const c = await caches.open(STATIC);
    return (await c.match('/offline')) || new Response('Vous êtes hors ligne.', { status: 503, headers: { 'Content-Type': 'text/plain; charset=utf-8' } });
  }
}

async function handleJson(event) {
  const req = event.request;
  const key = normalize(req.url);
  try {
    const res = await fetch(req);
    if (storable(res) && (await getSettings()).enabled) event.waitUntil(remember(key, res, false, true).catch(() => {}));
    return res;
  } catch (e) {
    const hit = (await getSettings()).enabled ? await recall(key) : null;
    if (hit) return hit;
    throw e;
  }
}

/* ───────────── Médias (images, vidéos) ───────────── */
function rangeResponse(blob, type, header) {
  const m = /^bytes=(\d*)-(\d*)$/.exec(header || '');
  if (!m) return null;
  const size = blob.size;
  let start = m[1] === '' ? Math.max(0, size - Number(m[2])) : Number(m[1]);
  let end = m[1] === '' || m[2] === '' ? size - 1 : Math.min(Number(m[2]), size - 1);
  if (start >= size || start > end) return new Response(null, { status: 416, headers: { 'Content-Range': `bytes */${size}` } });
  return new Response(blob.slice(start, end + 1), { status: 206, headers: {
    'Content-Type': type || 'video/mp4', 'Content-Length': String(end - start + 1), 'Content-Range': `bytes ${start}-${end}/${size}`, 'Accept-Ranges': 'bytes',
  } });
}

async function mediaLookup(req) {
  const url = req.url.split('#')[0];
  const idx = await readIndex();
  const meta = idx[url];
  if (!meta || !isFresh(meta.ts, meta.seen)) return null;
  const hit = await (await caches.open(MEDIA)).match(url, { ignoreVary: true });
  if (!hit) return null;
  const range = req.headers.get('range');
  if (range && hit.type !== 'opaque') {
    return rangeResponse(await hit.blob(), hit.headers.get('content-type'), range) || hit;
  }
  return hit;
}

async function handleMedia(event) {
  try { return await fetch(event.request); }
  catch (e) {
    if (!(await getSettings()).enabled) throw e;
    const hit = await mediaLookup(event.request);
    if (hit) return hit;
    throw e;
  }
}

async function precacheMedia(items) {
  if (!(await getSettings()).enabled) return;
  const media = await caches.open(MEDIA);
  const idx = await readIndex();
  const now = Date.now();
  const todo = [];
  const touch = [];
  const seenNow = new Set(items.filter((i) => i.seen).map((i) => i.url));
  for (const { url, kind, portion } of items) {
    const m = idx[url];
    // Déjà là : on prolonge simplement sa durée de validité — sauf un début de vidéo que l'on veut maintenant en entier (elle a été lancée)
    if (m && isFresh(m.ts, m.seen) && !(m.partial && !(portion && portion < 1))) touch.push(url);
    else todo.push({ url, kind, portion });
  }
  if (touch.length) await updateIndex((i) => { for (const u of touch) if (i[u]) { i[u].ts = now; if (seenNow.has(u)) i[u].seen = true; } });

  let next = 0;
  const worker = async () => {
    while (next < todo.length) {
      const { url, kind, portion } = todo[next++];
      try {
        // Nouvelle vidéo jamais lancée : on ne garde que le début (60 %), assez pour la regarder hors ligne sans vider le forfait
        if (kind === 'video' && portion && portion < 1) {
          const partial = await fetchPortion(url, portion);
          if (partial) {
            await media.put(url, partial.response);
            await updateIndex((i) => { i[url] = { ts: Date.now(), size: partial.size, kind, seen: false, partial: true }; });
            continue;
          }
          // Plages refusées par l'hébergeur : on retombe sur le téléchargement complet
        }
        let res;
        try { res = await fetch(url, { mode: 'cors', credentials: 'omit' }); }
        catch (e) { if (kind !== 'video' && kind !== 'audio') res = await fetch(url, { mode: 'no-cors', credentials: 'omit' }); else throw e; }
        if (res.type !== 'opaque' && (!res.ok || res.status === 206)) continue;
        const len = Number(res.headers.get('content-length')) || 0;
        const cap = kind === 'video' ? MAX_VIDEO : kind === 'audio' ? MAX_AUDIO : Infinity;
        if ((kind === 'video' || kind === 'audio') && (len > cap || res.type === 'opaque')) { try { res.body && res.body.cancel(); } catch (e) {} continue; }
        await media.put(url, res);
        await updateIndex((i) => { i[url] = { ts: Date.now(), size: len || (kind === 'video' ? 5e6 : kind === 'audio' ? 3e6 : 2e5), kind, seen: seenNow.has(url) }; });
      } catch (e) { /* injoignable, refusé (CORS) ou trop lourd : on passe au suivant */ }
    }
  };
  await Promise.all([worker(), worker(), worker()]);
  await enforceBudget();
}

/** Début d'un média (les N premiers %) : une requête de plage, stockée telle quelle comme un fichier complet
    (les vidéos sont encodées « faststart », leur en-tête est au début : le lecteur joue donc ce début sans rien d'autre). */
async function fetchPortion(url, portion) {
  // 1. Taille totale (une plage minuscule suffit : l'en-tête Content-Range la donne)
  const probe = await fetch(url, { mode: 'cors', credentials: 'omit', headers: { Range: 'bytes=0-1' } });
  if (probe.status !== 206) { try { probe.body && probe.body.cancel(); } catch (e) {} return null; }
  const total = Number((/\/(\d+)\s*$/.exec(probe.headers.get('content-range') || '') || [])[1]) || 0;
  try { probe.body && probe.body.cancel(); } catch (e) {}
  if (!total) return null;
  const want = Math.min(Math.ceil(total * portion), MAX_PARTIAL);
  // 2. Le début du fichier
  const res = await fetch(url, { mode: 'cors', credentials: 'omit', headers: { Range: `bytes=0-${want - 1}` } });
  if (res.status !== 206) { try { res.body && res.body.cancel(); } catch (e) {} return null; }
  const blob = await res.blob();
  if (!blob.size) return null;
  return {
    size: blob.size,
    response: new Response(blob, { status: 200, statusText: 'OK', headers: {
      'Content-Type': res.headers.get('content-type') || 'video/mp4', 'Content-Length': String(blob.size), 'Accept-Ranges': 'bytes',
    } }),
  };
}

/* Préchargement des grandes sections (fil, vidéos, annonces…) pour qu'elles s'ouvrent hors ligne même si elles n'ont pas
   encore été visitées : la page est mémorisée, puis ses images et vidéos sont repérées dans son HTML et conservées. */
const MEDIA_IN_HTML = /<(img|video|audio|source)\b[^>]*?\b(?:src|poster)=["']([^"']+)["'][^>]*>|<video\b[^>]*?\bposter=["']([^"']+)["']/gi;
function mediaFromHtml(html, base, withVideos) {
  const out = new Map();
  let m;
  MEDIA_IN_HTML.lastIndex = 0;
  while ((m = MEDIA_IN_HTML.exec(html)) && out.size < 60) {
    const tag = (m[1] || 'video').toLowerCase();
    const raw = (m[2] || m[3] || '').replace(/&amp;/g, '&');
    if (!raw || raw.startsWith('data:') || raw.startsWith('blob:')) continue;
    let u; try { u = new URL(raw, base); } catch (e) { continue; }
    if (!/^https?:$/.test(u.protocol)) continue;
    if (u.origin === self.location.origin && /^\/(build|icons|images)\//.test(u.pathname)) continue;
    const isAudio = tag === 'audio' || /\.(mp3|m4a|aac|ogg|oga|opus|wav|flac|weba)(\?|$)/i.test(u.pathname);
    const isVideo = !isAudio && (tag === 'video' || tag === 'source' || /\.(mp4|webm|mov|m4v)(\?|$)/i.test(u.pathname));
    if (isVideo && !withVideos) continue;
    u.hash = '';
    out.set(u.href, isAudio ? 'audio' : isVideo ? 'video' : 'image');
  }
  // Les vidéos préchargées (jamais lancées) ne sont gardées qu'à 60 % ; images et audios en entier
  return [...out].map(([url, kind]) => (kind === 'video' ? { url, kind, portion: PORTION } : { url, kind }));
}

async function prefetchPages(paths, withVideos) {
  if (!(await getSettings()).enabled) return;
  for (const path of paths.slice(0, 8)) {
    try {
      const url = new URL(path, self.location.origin);
      if (url.origin !== self.location.origin || DENY.test(url.pathname)) continue;
      const res = await fetch(url.href, { credentials: 'same-origin', headers: { Accept: 'text/html' } });
      if (!storable(res)) continue;
      await remember(normalize(url.href), res, true);
      const html = await res.clone().text();
      await precacheMedia(mediaFromHtml(html, url.href, withVideos).slice(0, 40));
    } catch (e) { /* section injoignable : on passe à la suivante */ }
  }
}

async function enforceBudget() {
  const media = await caches.open(MEDIA);
  await updateIndex(async (idx) => {
    let total = Object.values(idx).reduce((a, m) => a + (m.size || 0), 0);
    for (const [url, m] of Object.entries(idx).sort((a, b) => (a[1].seen ? 1 : 0) - (b[1].seen ? 1 : 0) || a[1].ts - b[1].ts)) {
      if (total <= MEDIA_BUDGET) break;
      await media.delete(url, { ignoreVary: true });
      total -= m.size || 0;
      delete idx[url];
    }
  });
}

/* ───────────── Interception ───────────── */
const isStatic = (url) => url.origin === self.location.origin && (/^\/(build|icons|images)\//.test(url.pathname) || url.pathname === '/favicon.svg' || url.pathname === '/manifest.webmanifest');

self.addEventListener('fetch', (event) => {
  const req = event.request;
  if (req.method !== 'GET') return;
  const url = new URL(req.url);
  const same = url.origin === self.location.origin;

  if (same && req.mode === 'navigate') { event.respondWith(handleNavigate(event)); return; }

  if (isStatic(url)) {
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
    return;
  }

  if (same && JSON_OK.test(url.pathname) && !DENY.test(url.pathname)) { event.respondWith(handleJson(event)); return; }

  if (['image', 'video', 'audio'].includes(req.destination)) event.respondWith(handleMedia(event));
});

self.addEventListener('message', (event) => {
  const d = event.data || {};
  const done = (p) => event.waitUntil(p.catch(() => {}));
  if (d.type === 'precache' && Array.isArray(d.items)) {
    const items = d.items.filter((i) => i && /^https?:\/\//.test(i.url) && ['image', 'video', 'audio'].includes(i.kind))
      .map((i) => ({ url: i.url, kind: i.kind, seen: !!i.seen, portion: Number(i.portion) > 0 && Number(i.portion) < 1 ? Number(i.portion) : undefined })).slice(0, 120);
    done(precacheMedia(items));
  } else if (d.type === 'prefetch' && Array.isArray(d.paths)) {
    done(prefetchPages(d.paths.filter((p) => typeof p === 'string' && p.startsWith('/') && !p.startsWith('//')), !!d.videos));
  } else if (d.type === 'assets' && Array.isArray(d.urls)) {
    done((async () => {
      const cache = await caches.open(STATIC);
      for (const u of d.urls.slice(0, 80)) {
        try { const url = new URL(u, self.location.origin); if (isStatic(url) && !(await cache.match(url.href))) await cache.add(url.href); } catch (e) {}
      }
    })());
  } else if (d.type === 'clear') {
    done(clearAll());
  } else if (d.type === 'settings') {
    done(setSettings({ enabled: !!d.enabled }).then(() => (d.enabled ? null : clearAll().then(() => setSettings({ enabled: false })))));
  } else if (d.type === 'maintain') {
    done(purgeExpired());
  }
});

self.addEventListener('push', (event) => {
  let d = {};
  try { d = event.data ? event.data.json() : {}; } catch (e) { d = { body: event.data ? event.data.text() : '' }; }
  if (d.kind === 'appel' || d.kind === 'appel-manque') { event.waitUntil(notifierAppel(d)); return; }
  // Un message est arrivé sur cet appareil : l'expéditeur voit la double coche (le relevé des non-lus le note)
  if (String(d.tag || '').startsWith('conv-')) event.waitUntil(fetch('/messages/unread-count', { credentials: 'same-origin', headers: { Accept: 'application/json' } }).catch(() => {}));
  // Si le site est ouvert et visible, l'information arrive déjà en temps réel : pas de notification en double
  event.waitUntil(self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((list) => {
    if (list.some((c) => c.visibilityState === 'visible' && c.focused)) return;
    return self.registration.showNotification(d.title || 'Attasa', {
    body: d.body || '',
    icon: d.icon || '/icons/icon-192.png',
    badge: '/icons/badge-96.png',
    tag: d.tag || undefined,
    renotify: !!d.tag,
    data: { url: d.url || '/' },
    });
  }));
});

/* Appel entrant : la notification reste à l'écran, vibre longuement et propose Décrocher / Refuser.
 * Le site déjà sous les yeux sonne de lui-même : pas de notification en plus. */
async function notifierAppel(d) {
  (await self.registration.getNotifications({ tag: d.tag })).forEach((n) => n.close());
  const fenetres = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
  if (fenetres.some((c) => c.visibilityState === 'visible' && c.focused)) return;
  const sonne = d.kind === 'appel';
  return self.registration.showNotification(d.title || 'Attasa', {
    body: d.body || '',
    icon: d.icon || '/icons/icon-192.png',
    badge: '/icons/badge-96.png',
    tag: d.tag,
    renotify: sonne,
    requireInteraction: sonne,
    vibrate: sonne ? [800, 400, 800, 400, 800, 400, 800, 400, 800, 400, 800] : [200],
    actions: sonne ? d.actions || [] : [],
    data: { url: d.url || '/', answer: d.answer, refuse: d.refuse },
  });
}

self.addEventListener('notificationclick', (event) => {
  event.notification.close();
  const donnees = event.notification.data || {};
  // « Refuser » : on répond au serveur sans ouvrir l'application
  if (event.action === 'refuser' && donnees.refuse) {
    const lien = new URL(donnees.refuse, self.location.origin);
    if (lien.origin === self.location.origin) event.waitUntil(fetch(lien.href, { method: 'POST', headers: { Accept: 'application/json' } }).catch(() => {}));
    return;
  }
  // Seules les pages de ce site sont ouvertes
  let url = (event.action === 'decrocher' && donnees.answer) || donnees.url || '/';
  try { const u = new URL(url, self.location.origin); url = u.origin === self.location.origin ? u.pathname + u.search + u.hash : '/'; } catch (e) { url = '/'; }
  event.waitUntil(self.clients.matchAll({ type: 'window', includeUncontrolled: true }).then((list) => {
    for (const c of list) { if ('focus' in c) { c.navigate(url).catch(() => {}); return c.focus(); } }
    return self.clients.openWindow(url);
  }));
});
