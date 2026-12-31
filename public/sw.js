/* Service worker d'Attasa.
   0. Messages écrits sans connexion : envoyés dès le retour du réseau, même application fermée (/file-messages.js).
   1. Notifications push : affichage et ouverture de la bonne page au clic.
   2. Installation (PWA) : fichiers statiques (/build, /icons, /images) mis en cache, page « hors ligne » de secours.
   3. MODE HORS LIGNE (membre connecté ou visiteur : pages publiques) : tout ce que la personne a VRAIMENT vu (page ouverte, image affichée,
      vidéo lancée) reste disponible 7 jours ; ce qui n'a été que préchargé (sections du menu, vignettes de stories…) 1 h. Réseau d'abord : en ligne, le contenu est toujours le plus récent ; la copie ne sert que
      si le réseau est coupé ou trop lent. Les pages ne sont stockées que si le serveur les marque « membre connecté »
      (X-Attasa-Auth) et jamais celles de paiement, de réglages ou d'administration. Tout est effacé à la déconnexion.
      • une image déjà vue est affichée depuis l'appareil (instantané, sans consommer de données) ;
      • une vidéo est gardée par morceaux PENDANT qu'on la regarde : rien n'est téléchargé deux fois.
   Jamais mis en cache : envois (POST…), WebSocket, données financières. */
try { importScripts('/file-messages.js'); } catch (e) { /* les messages partiront à la réouverture de l'application */ }
const VERSION = 'attasa-v8';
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
const BLOC = 512 * 1024;                    // taille d'un morceau de vidéo ou d'audio gardé
const LENT = 2800;                          // au-delà, on montre la copie gardée pendant que le réseau continue
const PRECACHE = ['/offline', '/favicon.svg', '/icons/icon-192.png', '/icons/icon-512.png', '/icons/badge-96.png', '/file-messages.js'];

// Pages qui ne sont JAMAIS conservées hors ligne (argent, réglages, administration, authentification, liens d'invitation)
const DENY = /^\/(settings|wallet|ads|admin|logout|login|register|auth|payments?|verification|appeals?|messages\/(join|search)|calls|webhooks|broadcasting|installer|push|offline|forgot-password|reset-password|two-factor|password|sw\.js)(\/|$)/;
// Données JSON de lecture rejouables hors ligne (défilement du fil, commentaires, discussions)
const JSON_OK = /^\/(feed\/(more|chronological)|decouvrir\/plus|posts\/\d+\/comments|comments\/\d+\/replies|messages\/\d+\/messages|messages\/liste|conversations\/\d+\/info|stickers)$/;
// Envois sans effet sur ce qu'affichent les pages (compteurs de vues…)
const SANS_EFFET = /^\/(posts\/(views|impressions)|posts\/\d+\/view|temps-de-lecture|live\/\d+\/(visiteur|ecoute))$/;

const stamp = () => String(Date.now());
const isFresh = (ts, seen) => ts && Date.now() - Number(ts) < (seen ? TTL_SEEN : TTL);

self.addEventListener('install', (e) => {
  e.waitUntil(caches.open(STATIC).then((c) => c.addAll(PRECACHE)).catch(() => {}).then(() => self.skipWaiting()));
});

self.addEventListener('activate', (e) => {
  e.waitUntil((async () => {
    const keys = await caches.keys();
    for (const k of keys.filter((k) => k.startsWith('attasa-v') && k !== STATIC)) {
      // L'habillage des pages déjà gardées hors ligne est conservé : sans lui, elles s'afficheraient toutes nues
      try {
        const ancien = await caches.open(k), neuf = await caches.open(STATIC);
        for (const req of await ancien.keys()) if (new URL(req.url).pathname.startsWith('/build/')) await neuf.put(req, await ancien.match(req));
      } catch (err) { /* plus de place : les pages se referont à la prochaine visite */ }
      await caches.delete(k);
    }
    // Anciens « débuts de vidéo » : remplacés par les morceaux
    await updateIndex(async (idx) => {
      const media = await caches.open(MEDIA);
      for (const [url, m] of Object.entries(idx)) if (m.partial && !m.blocs) await supprimer(media, idx, url);
    });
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

// Index des médias : url → { ts, size, kind, seen [, blocs, total, type] }. Gardé en mémoire (lu à chaque image) et écrit
// par petits paquets ; les modifications sont mises en file pour ne jamais s'écraser.
let indexMemo = null;
let indexQueue = Promise.resolve();
let ecriture = null;
async function index() {
  if (indexMemo) return indexMemo;
  const hit = await (await caches.open(META)).match('/__media-index');
  const lu = hit ? await hit.json().catch(() => ({})) : {};
  return (indexMemo = indexMemo || lu);
}
function ecrireIndex() {
  return (ecriture = ecriture || new Promise((fini) => setTimeout(async () => {
    ecriture = null;
    try {
      if (indexMemo) await (await caches.open(META)).put('/__media-index', new Response(JSON.stringify(indexMemo), { headers: { 'Content-Type': 'application/json' } }));
    } catch (e) { /* plus de place : on réessaiera */ }
    fini();
  }, 700)));
}
function updateIndex(mutator) {
  const fait = indexQueue.then(async () => mutator(await index())).catch(() => {});
  indexQueue = fait;
  return fait.then(ecrireIndex);
}
const cleBloc = (url, i) => url + (url.includes('?') ? '&' : '?') + '__bloc=' + i;
async function supprimer(media, idx, url) {
  await media.delete(url, { ignoreVary: true });
  for (const i of (idx[url] && idx[url].blocs) || []) await media.delete(cleBloc(url, i), { ignoreVary: true });
  delete idx[url];
}
/** Ce qui est revu est gardé à nouveau 7 jours (une écriture par heure au plus). */
function toucher(url) {
  return index().then((idx) => {
    const m = idx[url];
    if (!m || (m.seen && Date.now() - m.ts < 3600000)) return null;
    return updateIndex((i) => { if (i[url]) { i[url].ts = Date.now(); i[url].seen = true; } });
  });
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
        if (!isFresh(m.ts, m.seen)) await supprimer(media, idx, url);
      }
      for (const req of await media.keys()) if (!idx[req.url.replace(/[?&]__bloc=\d+$/, '')]) await media.delete(req);   // entrée orpheline
    });
  } catch (e) { /* purge best-effort */ }
}
async function clearAll() {
  settingsMemo = null;
  indexMemo = null;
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

let derniereEcriture = 0;          // un envoi vient d'avoir lieu : la copie gardée serait périmée
const patienter = (ms) => new Promise((r) => setTimeout(r, ms));

async function handleNavigate(event) {
  const req = event.request;
  const url = new URL(req.url);
  const permis = !DENY.test(url.pathname) && (await getSettings()).enabled;
  const reseau = (async () => {
    const pre = await event.preloadResponse;
    const res = pre || await fetch(req);
    if (res.status >= 502 && res.status <= 504) throw new Error('serveur indisponible');
    if (permis && storable(res)) event.waitUntil(remember(normalize(req.url), res.clone(), true, true).then(maybePurge).catch(() => {}));
    return res;
  })();
  reseau.catch(() => {});
  const copie = permis ? await recall(normalize(req.url)) : null;
  try {
    // « Je touche, ça s'ouvre » : réseau lent → la page déjà vue s'affiche, et se met ensuite à jour en direct
    if (copie && req.cache !== 'reload' && req.cache !== 'no-cache' && Date.now() - derniereEcriture > 15000) {
      const res = await Promise.race([reseau, patienter(LENT)]);
      if (res) return res;
      event.waitUntil(reseau.catch(() => {}));
      return copie;
    }
    return await reseau;
  } catch (e) {
    if (copie) return copie;
    const c = await caches.open(STATIC);
    return (await c.match('/offline')) || new Response('Vous êtes hors ligne.', { status: 503, headers: { 'Content-Type': 'text/plain; charset=utf-8' } });
  }
}

const fraiches = new Map();        // réponses arrivées APRÈS qu'on a montré la copie : servies telles quelles une fois
async function handleJson(event) {
  const req = event.request;
  const key = normalize(req.url);
  const actif = (await getSettings()).enabled;
  const vientDArriver = Date.now() - (fraiches.get(key) || 0) < 10000;
  fraiches.delete(key);
  if (actif && vientDArriver) { const neuve = await recall(key); if (neuve) return neuve; }
  let garder = Promise.resolve();
  const reseau = fetch(req).then((res) => {
    if (actif && storable(res)) { garder = remember(key, res.clone(), false, true).catch(() => {}); event.waitUntil(garder); }
    return res;
  });
  reseau.catch(() => {});
  const copie = actif ? await recall(key) : null;
  try {
    if (copie && Date.now() - derniereEcriture > 15000) {
      const res = await Promise.race([reseau, patienter(LENT)]);
      if (res) return res;
      // La page est prévenue quand la version à jour est là : elle se complète toute seule
      event.waitUntil(reseau.then(async (tard) => {
        if (!tard.ok) return;
        await garder;
        fraiches.set(key, Date.now());
        const page = event.clientId && await self.clients.get(event.clientId);
        if (page) page.postMessage({ type: 'fraiche', url: req.url });
      }).catch(() => {}));
      return copie;
    }
    return await reseau;
  } catch (e) {
    if (copie) return copie;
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

/** Autres images (hors fichiers des membres) : réseau, et la copie préchargée en secours. */
async function handleAutre(event) {
  try { return await fetch(event.request); }
  catch (e) {
    const hit = (await getSettings()).enabled ? await (await caches.open(MEDIA)).match(event.request.url, { ignoreVary: true }) : null;
    if (hit) return hit;
    throw e;
  }
}

/** Fichier publié par un membre : son nom n'est jamais réutilisé, la copie gardée reste donc juste. */
function estMedia(url) {
  if (url.origin === self.location.origin) return /^\/(storage|apercu)\//.test(url.pathname);
  return url.hostname.includes('.storage.') && !/signature/i.test(url.search);
}

async function garderImage(url, res) {
  const blob = await res.blob();
  if (!blob.size || blob.size > 15 * 1024 * 1024) return;
  await (await caches.open(MEDIA)).put(url, new Response(blob, { status: 200, headers: { 'Content-Type': res.headers.get('content-type') || 'image/jpeg', 'Content-Length': String(blob.size) } }));
  await updateIndex((i) => { i[url] = { ts: Date.now(), size: blob.size, kind: 'image', seen: true }; });
  await maybePurge();
}

/** Image : déjà vue → tout de suite depuis l'appareil ; sinon elle est gardée au passage (un seul téléchargement). */
async function handleImage(event, url) {
  const req = event.request;
  if (!(await getSettings()).enabled) return fetch(req);
  const hit = await (await caches.open(MEDIA)).match(req.url, { ignoreVary: true });
  if (hit && hit.type !== 'opaque') { event.waitUntil(toucher(req.url)); return hit; }
  try {
    const res = await fetch(req.url, { mode: 'cors', credentials: url.origin === self.location.origin ? 'same-origin' : 'omit' });
    if (res.status === 200 && /^image\//.test(res.headers.get('content-type') || '')) event.waitUntil(garderImage(req.url, res.clone()).catch(() => {}));
    return res;
  } catch (e) {
    if (hit) return hit;
    return fetch(req);
  }
}

/* Vidéos et audios : gardés par morceaux de 512 Ko au fil de la lecture. Ce qui a été regardé se revoit sans réseau. */
const plage = (corps, type, debut, fin, total) => new Response(corps, { status: 206, headers: {
  'Content-Type': type, 'Content-Length': String(fin - debut + 1), 'Content-Range': `bytes ${debut}-${fin}/${total}`, 'Accept-Ranges': 'bytes',
} });

const regardees = new Set();     // lecture lancée avant que le premier morceau ne soit rangé
async function poserBloc(url, i, blob, total, type, kind) {
  const idx = await index();
  if (idx[url] && idx[url].size + blob.size > MAX_VIDEO) return;
  await (await caches.open(MEDIA)).put(cleBloc(url, i), new Response(blob));
  await updateIndex((tout) => {
    const m = (tout[url] && tout[url].blocs) ? tout[url] : (tout[url] = { ts: Date.now(), size: 0, kind, seen: regardees.has(url), blocs: [] });
    m.total = total; m.type = type; m.ts = Date.now();
    if (!m.blocs.includes(i)) { m.blocs.push(i); m.size += blob.size; }
  });
}

/** Range dans l'appareil les morceaux complets d'un flux qui commence à l'octet « debut ». */
async function ranger(url, debut, flux, total, type, kind) {
  const lecteur = flux.getReader();
  let i = Math.ceil(debut / BLOC);
  let sauter = i * BLOC - debut;     // début d'un morceau incomplet : ignoré
  let attente = [], taille = 0;
  const poser = async () => {
    const tout = new Blob(attente);
    const reste = tout.slice(BLOC);
    await poserBloc(url, i, tout.slice(0, BLOC), total, type, kind);
    i++; attente = reste.size ? [reste] : []; taille = reste.size;
  };
  for (;;) {
    const { done, value } = await lecteur.read();
    if (done) break;
    let v = value;
    if (sauter) { const n = Math.min(sauter, v.length); v = v.subarray(n); sauter -= n; if (!v.length) continue; }
    attente.push(v); taille += v.length;
    while (taille >= BLOC) await poser();
  }
  if (taille && i * BLOC + taille >= total) await poser();     // dernier morceau du fichier
}

/** Taille d'un fichier : un autre domaine ne laisse pas lire « Content-Range », on demande l'en-tête seul. */
async function tailleDe(url) {
  const r = await fetch(url, { method: 'HEAD', mode: 'cors', credentials: 'omit' });
  return r.ok ? Number(r.headers.get('content-length')) || 0 : 0;
}
const totalDe = (res) => Number((/\/(\d+)\s*$/.exec(res.headers.get('content-range') || '') || [])[1]) || 0;

async function handleLecture(event, url) {
  const req = event.request;
  const adresse = req.url.split('#')[0];
  const reglages = await getSettings();
  if (!reglages.enabled || (reglages.videos === 'never' && req.destination === 'video')) return fetch(req);
  const media = await caches.open(MEDIA);
  const meta = (await index())[adresse];
  const entete = req.headers.get('range');

  // Fichier gardé en entier par une version précédente
  if (meta && !meta.blocs) {
    const entier = await media.match(adresse, { ignoreVary: true });
    if (entier && entier.type !== 'opaque') {
      event.waitUntil(toucher(adresse));
      return (entete && rangeResponse(await entier.blob(), entier.headers.get('content-type'), entete)) || entier;
    }
  }
  const m = /^bytes=(\d+)-(\d*)$/.exec(entete || 'bytes=0-');
  if (!m) return fetch(req);
  const debut = Number(m[1]);
  const voulue = m[2] === '' ? null : Number(m[2]);
  const i0 = Math.floor(debut / BLOC);

  // 1. Ce qui est déjà dans l'appareil, à la suite : aucun réseau
  if (meta && meta.blocs && meta.total && debut < meta.total) {
    const parts = [];
    let i = i0;
    while (i - i0 < 4 && meta.blocs.includes(i) && !(voulue !== null && i * BLOC > voulue)) {
      const h = await media.match(cleBloc(adresse, i));
      if (!h) break;
      parts.push(await h.blob()); i++;
    }
    if (parts.length) {
      let fin = Math.min(i * BLOC, meta.total) - 1;
      if (voulue !== null) fin = Math.min(fin, voulue);
      event.waitUntil(toucher(adresse));
      return plage(new Blob(parts).slice(debut - i0 * BLOC, fin - i0 * BLOC + 1), meta.type, debut, fin, meta.total);
    }
  }

  // 2. Le réseau : quelques morceaux à la fois, affichés et gardés en même temps
  let finFenetre = (i0 + (debut === 0 ? 1 : 2)) * BLOC - 1;     // peu à la fois : on ne paie que ce qu'on regarde
  if (voulue !== null) finFenetre = Math.min(finFenetre, voulue);
  const memeSite = url.origin === self.location.origin;
  const taille = (meta && meta.total) || memeSite ? null : tailleDe(adresse).catch(() => 0);
  let res;
  try {
    res = await fetch(adresse, { mode: 'cors', credentials: memeSite ? 'same-origin' : 'omit', headers: { Range: `bytes=${debut}-${finFenetre}` } });
  } catch (e) {
    return meta ? Response.error() : fetch(req);
  }
  if (res.status !== 206) return res;
  const total = (meta && meta.total) || totalDe(res) || (taille ? await taille : 0);
  if (!total) return fetch(req);
  const type = res.headers.get('content-type') || 'video/mp4';
  const [pourLecteur, pourAppareil] = res.body.tee();
  const kind = req.destination === 'audio' ? 'audio' : 'video';
  event.waitUntil(ranger(adresse, debut, pourAppareil, total, type, kind).then(maybePurge).catch(() => {}));
  return plage(pourLecteur, type, debut, Math.min(finFenetre, total - 1), total);
}

/** Télécharge à l'avance le début (ou la totalité) d'une vidéo ou d'un audio, morceau par morceau. */
async function precharger(url, kind, portion, vu) {
  const meta = (await index())[url];
  if (meta && !meta.blocs) return;
  const memeSite = new URL(url).origin === self.location.origin;
  const options = (debut, fin) => ({ mode: 'cors', credentials: memeSite ? 'same-origin' : 'omit', headers: { Range: `bytes=${debut}-${fin}` } });
  let total = (meta && meta.total) || 0;
  if (!total) {
    if (memeSite) { const t = await fetch(url, options(0, 1)); if (t.status !== 206) return; total = totalDe(t); try { t.body.cancel(); } catch (e) {} }
    else total = await tailleDe(url);
  }
  if (!total || total > (kind === 'audio' ? MAX_AUDIO : MAX_VIDEO)) return;
  const jusqua = portion ? Math.min(Math.ceil(total * portion), MAX_PARTIAL) : total;
  for (let i = 0; i * BLOC < jusqua; i++) {
    const deja = (await index())[url];
    if (deja && deja.blocs && deja.blocs.includes(i)) continue;
    const res = await fetch(url, options(i * BLOC, Math.min((i + 1) * BLOC, total) - 1));
    if (res.status !== 206) return;
    await poserBloc(url, i, await res.blob(), total, res.headers.get('content-type') || 'video/mp4', kind);
  }
  if (vu) await updateIndex((i) => { if (i[url]) i[url].seen = true; });
}

async function precacheMedia(items) {
  if (!(await getSettings()).enabled) return;
  const media = await caches.open(MEDIA);
  let next = 0;
  const worker = async () => {
    while (next < items.length) {
      const { url, kind, portion, seen } = items[next++];
      try {
        const m = (await index())[url];
        if (kind === 'video' || kind === 'audio') {
          await precharger(url, kind, portion, seen);
          if (seen) await toucher(url);
          continue;
        }
        if (m && isFresh(m.ts, m.seen)) { await updateIndex((i) => { if (i[url]) { i[url].ts = Date.now(); if (seen) i[url].seen = true; } }); continue; }
        let res;
        try { res = await fetch(url, { mode: 'cors', credentials: 'omit' }); }
        catch (e) { res = await fetch(url, { mode: 'no-cors', credentials: 'omit' }); }
        if (res.type !== 'opaque' && (!res.ok || res.status === 206)) continue;
        const len = Number(res.headers.get('content-length')) || 2e5;
        await media.put(url, res);
        await updateIndex((i) => { i[url] = { ts: Date.now(), size: len, kind: 'image', seen: !!seen }; });
      } catch (e) { /* injoignable, refusé (CORS) ou trop lourd : on passe au suivant */ }
    }
  };
  await Promise.all([worker(), worker(), worker()]);
  await enforceBudget();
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
      const res = await fetch(url.href, { credentials: 'same-origin', headers: { Accept: 'text/html', 'X-Attasa-Prefetch': '1' } });
      if (!storable(res)) continue;
      const html = await res.clone().text();
      await remember(normalize(url.href), res, true);
      await precacheMedia(mediaFromHtml(html, url.href, withVideos).slice(0, 40));
      if (url.pathname === '/messages') await prechargerDiscussions(html);
    } catch (e) { /* section injoignable : on passe à la suivante */ }
  }
}

/** Les dernières discussions se lisent sans réseau, même pas encore ouvertes (elles ne sont PAS marquées comme lues). */
async function prechargerDiscussions(html) {
  const ids = [...new Set([...html.matchAll(/href="(?:https?:\/\/[^"\/]+)?\/messages\/(\d+)"/g)].map((m) => m[1]))].slice(0, 10);
  for (const id of ids) {
    try {
      // L'écran de la discussion change peu : repris seulement s'il n'est plus gardé (les messages, eux, sont relus)
      const cle = normalize(self.location.origin + '/messages/' + id);
      if (!(await recall(cle))) {
        const page = await fetch(cle, { credentials: 'same-origin', headers: { Accept: 'text/html', 'X-Attasa-Prefetch': '1' } });
        if (storable(page)) await remember(cle, page, true);
      }
      const adresse = self.location.origin + '/messages/' + id + '/messages?page=1';
      const fil = await fetch(adresse, { credentials: 'same-origin', headers: { Accept: 'application/json' } });
      if (!storable(fil)) continue;
      const d = await fil.clone().json();
      await remember(normalize(adresse), fil, false);
      const photos = (d.data || []).filter((m) => m.type === 'image' && m.attachment_url).slice(0, 12)
        .map((m) => ({ url: new URL(m.attachment_url, self.location.origin).href, kind: 'image' }));
      if (photos.length) await precacheMedia(photos);
    } catch (e) { /* discussion suivante */ }
  }
}

async function enforceBudget() {
  const media = await caches.open(MEDIA);
  await updateIndex(async (idx) => {
    let total = Object.values(idx).reduce((a, m) => a + (m.size || 0), 0);
    for (const [url, m] of Object.entries(idx).sort((a, b) => (a[1].seen ? 1 : 0) - (b[1].seen ? 1 : 0) || a[1].ts - b[1].ts)) {
      if (total <= MEDIA_BUDGET) break;
      total -= m.size || 0;
      await supprimer(media, idx, url);
    }
  });
}

/* ───────────── Interception ───────────── */
const isStatic = (url) => url.origin === self.location.origin && (/^\/(build|icons|images|expressions)\//.test(url.pathname) || url.pathname === '/favicon.svg' || url.pathname === '/manifest.webmanifest' || url.pathname === '/file-messages.js');

self.addEventListener('fetch', (event) => {
  const req = event.request;
  const url = new URL(req.url);
  const same = url.origin === self.location.origin;
  if (req.method !== 'GET') {
    if (same && !SANS_EFFET.test(url.pathname)) derniereEcriture = Date.now();
    return;
  }
  if (!/^https?:$/.test(url.protocol)) return;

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

  if (req.destination === 'video' || req.destination === 'audio') event.respondWith(handleLecture(event, url));
  else if (req.destination === 'image') event.respondWith(estMedia(url) ? handleImage(event, url) : handleAutre(event));
});

/* Messages en attente : envoyés par le système dès que le réseau revient, même si l'application est fermée */
self.addEventListener('sync', (event) => {
  if (event.tag !== 'attasa-messages' || !self.AttasaFile) return;
  event.waitUntil(self.AttasaFile.envoyer(async (info) => {
    (await self.clients.matchAll({ type: 'window', includeUncontrolled: true })).forEach((c) => c.postMessage({ type: 'message-file', info }));
  }).then((etat) => { if (etat === 'reseau' || etat === 'plus-tard') throw new Error(etat); }));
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
  } else if (d.type === 'seen' && typeof d.url === 'string') {
    regardees.add(d.url);
    done(toucher(d.url));
  } else if (d.type === 'clear') {
    done(clearAll());
  } else if (d.type === 'settings') {
    done(setSettings({ enabled: !!d.enabled, videos: d.videos }).then(() => (d.enabled ? null : clearAll().then(() => setSettings({ enabled: false })))));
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
