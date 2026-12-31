/**
 * File d'attente hors ligne : ce que la personne fait sans réseau (j'aime, réaction, commentaire, publication)
 * est gardé dans le navigateur (IndexedDB, fichiers compris) et envoyé tout seul dès que la connexion revient.
 *
 *  - rien n'est perdu si l'application est fermée : la file survit au redémarrage du téléphone ;
 *  - l'ordre est respecté (premier arrivé, premier envoyé) et une action refusée par le serveur est signalée, pas répétée sans fin ;
 *  - une réaction remplace la précédente sur la même publication (on n'envoie pas dix allers-retours) ;
 *  - tout est effacé à la déconnexion, comme le reste du contenu hors ligne.
 */
const DB_NAME = 'attasa-outbox';
const STORE = 'jobs';
const MAX_TRIES = 5;

let dbp = null;
function db() {
    if (dbp) return dbp;
    dbp = new Promise((resolve, reject) => {
        if (!('indexedDB' in window)) { reject(new Error(trad('IndexedDB indisponible'))); return; }
        const req = indexedDB.open(DB_NAME, 1);
        req.onupgradeneeded = () => { if (!req.result.objectStoreNames.contains(STORE)) req.result.createObjectStore(STORE, { keyPath: 'id', autoIncrement: true }); };
        req.onsuccess = () => resolve(req.result);
        req.onerror = () => reject(req.error);
    }).catch((e) => { dbp = null; throw e; });
    return dbp;
}

function tx(mode, run) {
    return db().then((d) => new Promise((resolve, reject) => {
        const t = d.transaction(STORE, mode);
        const store = t.objectStore(STORE);
        let out;
        try { out = run(store); } catch (e) { reject(e); return; }
        t.oncomplete = () => resolve(out && out.result !== undefined ? out.result : out);
        t.onerror = () => reject(t.error);
        t.onabort = () => reject(t.error);
    }));
}

const req2promise = (r) => new Promise((res, rej) => { r.onsuccess = () => res(r.result); r.onerror = () => rej(r.error); });

async function allJobs() {
    try { return (await tx('readonly', (s) => s.getAll())).sort((a, b) => a.id - b.id); }
    catch { return []; }
}
const putJob = (job) => tx('readwrite', (s) => s.put(job));
const delJob = (id) => tx('readwrite', (s) => s.delete(id));
const clearJobs = () => tx('readwrite', (s) => s.clear()).catch(() => {});

/* ───────────── état partagé avec l'interface ───────────── */
const state = { items: [], sending: false, lastError: null };
const listeners = new Set();
function emit() {
    for (const fn of listeners) { try { fn(state); } catch { /* un écouteur fautif ne bloque pas les autres */ } }
    window.dispatchEvent(new CustomEvent('outbox-changed', { detail: { count: state.items.length } }));
}
async function reload() {
    state.items = (await allJobs()).map(({ id, kind, label, createdAt, tries, error, meta }) => ({ id, kind, label, createdAt, tries, error, meta: meta || {} }));
    emit();
    return state.items;
}

/* ───────────── mise en file ─────────────
   job : { url, method, kind, label, json, form, meta, replaceKey }
   - json : objet envoyé en JSON ;
   - form : [{ name, value }] où value est une chaîne ou un File/Blob (publication avec photos, vidéo, audio) ;
   - replaceKey : une nouvelle action portant la même clé remplace celle en attente (réaction sur une publication). */
async function enqueue(job) {
    const row = {
        url: job.url, method: (job.method || 'POST').toUpperCase(), kind: job.kind || 'action',
        label: job.label || trad('Action'), json: job.json || null, form: job.form || null,
        meta: job.meta || {}, replaceKey: job.replaceKey || null, createdAt: Date.now(), tries: 0, error: null,
    };
    if (row.replaceKey) {
        for (const old of await allJobs()) if (old.replaceKey === row.replaceKey) await delJob(old.id);
    }
    await putJob(row);
    await reload();
    return true;
}

/* ───────────── envoi ───────────── */
/** Jeton CSRF frais : une page ouverte hors ligne peut en avoir un périmé. */
async function freshToken() {
    try {
        const r = await fetch('/session/jeton', { headers: { Accept: 'application/json' }, credentials: 'same-origin' });
        if (!r.ok) return null;
        const d = await r.json();
        if (d && d.token) { window.csrfToken = d.token; document.querySelector('meta[name="csrf-token"]')?.setAttribute('content', d.token); return d.token; }
    } catch { /* toujours hors ligne */ }
    return null;
}

function bodyOf(job) {
    if (job.form) {
        const fd = new FormData();
        for (const part of job.form) { if (part.filename) fd.append(part.name, part.value, part.filename); else fd.append(part.name, part.value); }
        return { body: fd, headers: {} };
    }
    return { body: job.json ? JSON.stringify(job.json) : null, headers: job.json ? { 'Content-Type': 'application/json' } : {} };
}

let flushing = false;
async function flush({ silent = false } = {}) {
    if (flushing || !navigator.onLine) return 0;
    const jobs = await allJobs();
    if (!jobs.length) return 0;
    flushing = true; state.sending = true; state.lastError = null; emit();
    let done = 0;
    try {
        await freshToken();
        for (const job of jobs) {
            const { body, headers } = bodyOf(job);
            let res;
            try {
                res = await fetch(job.url, { method: job.method, credentials: 'same-origin', headers: { 'X-CSRF-TOKEN': window.csrfToken, Accept: 'application/json', ...headers }, body });
            } catch {
                break;   // réseau reparti : on garde la suite pour plus tard
            }
            if (res.ok) { await delJob(job.id); done++; continue; }
            if (res.status === 419) { await freshToken(); job.tries = (job.tries || 0) + 1; }
            else if (res.status >= 400 && res.status < 500 && res.status !== 408 && res.status !== 429) {
                // Refusé pour de bon (droits, validation, contenu supprimé) : inutile de réessayer
                let msg = trad('Action refusée par le serveur');
                try { const d = await res.json(); msg = d.message || msg; } catch { /* réponse non JSON */ }
                await delJob(job.id);
                state.lastError = `${job.label} : ${msg}`;
                if (!silent) window.toast?.(`${job.label} n'a pas pu être envoyé. ${msg}`, 'error');
                continue;
            } else { job.tries = (job.tries || 0) + 1; }
            if (job.tries >= MAX_TRIES) { await delJob(job.id); state.lastError = `${job.label} : envoi abandonné`; if (!silent) window.toast?.(`${job.label} : envoi abandonné après plusieurs essais.`, 'error'); }
            else { await putJob(job); break; }
        }
    } finally {
        flushing = false; state.sending = false;
        await reload();
    }
    if (done && !silent) {
        window.toast?.(done > 1 ? `${done} actions faites hors ligne ont été envoyées.` : trad('Votre action faite hors ligne a été envoyée.'), 'success');
        window.dispatchEvent(new CustomEvent('outbox-flushed', { detail: { count: done } }));
    }
    return done;
}

/* ───────────── lecture par l'interface ───────────── */
/** Réaction en attente sur une publication (pour que l'écran montre le bon état même après rechargement hors ligne). */
async function pendingReaction(postId) {
    const job = (await allJobs()).find((j) => j.kind === 'reaction' && Number(j.meta?.postId) === Number(postId));
    return job ? (job.meta.type ?? null) : undefined;   // undefined = rien en attente ; null = réaction retirée
}
async function pendingComments(postId) {
    return (await allJobs()).filter((j) => j.kind === 'comment' && Number(j.meta?.postId) === Number(postId))
        .map((j) => ({ id: 'pending-' + j.id, pending: true, content: j.json?.content || '', sticker: j.meta?.sticker || null, created_human: 'à l\'instant' }));
}

export const outbox = {
    enqueue, flush, reload, clear: clearJobs, pendingReaction, pendingComments,
    cancel: async (id) => { await delJob(id); await reload(); },
    get items() { return state.items; },
    get count() { return state.items.length; },
    get sending() { return state.sending; },
    subscribe(fn) { listeners.add(fn); return () => listeners.delete(fn); },
    supported: typeof indexedDB !== 'undefined',
};

export function registerOutbox(Alpine) {
    window.outbox = outbox;

    Alpine.store('outbox', {
        count: 0, items: [], sending: false, open: false,
        init() {
            outbox.subscribe((s) => { this.count = s.items.length; this.items = s.items; this.sending = s.sending; });
            reload();
        },
        send() { return outbox.flush(); },
        cancel(id) { return outbox.cancel(id); },
    });
    // Reconnexion, retour sur l'application, et toutes les 2 minutes : on vide la file
    window.addEventListener('online', () => setTimeout(() => flush(), 1200));
    document.addEventListener('visibilitychange', () => { if (!document.hidden) flush({ silent: true }); });
    window.addEventListener('load', () => setTimeout(() => flush({ silent: true }), 2500));
    setInterval(() => flush({ silent: true }), 120000);
}
