/* File d'envoi des messages : ce qu'on écrit sans connexion (texte, photo, vidéo, fichier, message vocal) est gardé dans
   l'appareil et part dès que le réseau le permet — depuis n'importe quelle page, et même application fermée (le service
   worker lit ce même fichier). Le serveur ignore un envoi répété (client_id) : jamais de doublon. */
(function (ici) {
  'use strict';
  const BASE = 'attasa-messages', RAYON = 'file';

  const ouvrir = () => new Promise((ok, ko) => {
    const d = ici.indexedDB.open(BASE, 1);
    d.onupgradeneeded = () => d.result.createObjectStore(RAYON, { keyPath: 'cid' });
    d.onsuccess = () => ok(d.result);
    d.onerror = () => ko(d.error);
  });
  const faire = async (mode, action) => {
    const db = await ouvrir();
    try {
      return await new Promise((ok, ko) => {
        const t = db.transaction(RAYON, mode);
        const demande = action(t.objectStore(RAYON));
        t.oncomplete = () => ok(demande ? demande.result : undefined);
        t.onerror = () => ko(t.error);
        t.onabort = () => ko(t.error);
      });
    } finally { db.close(); }
  };

  const tous = () => faire('readonly', (r) => r.getAll()).then((l) => (l || []).sort((a, b) => a.ordre - b.ordre)).catch(() => []);
  const mettre = (item) => faire('readwrite', (r) => r.put(item));
  const retirer = (cid) => faire('readwrite', (r) => r.delete(cid)).catch(() => {});
  const vider = () => faire('readwrite', (r) => r.clear()).catch(() => {});

  async function partir(signaler, socket) {
    const liste = (await tous()).filter((i) => !i.echec);
    if (!liste.length) return 'vide';
    if (ici.navigator.onLine === false) return 'reseau';
    let jeton;
    try {
      const j = await ici.fetch('/session/jeton', { credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' } });
      if (!j.ok || j.redirected) return j.status >= 500 ? 'plus-tard' : 'session';
      jeton = await j.json();
    } catch (e) { return 'reseau'; }

    for (const it of liste) {
      if (String(it.moi) !== String(jeton.user)) continue;     // écrit sous un autre compte : ne part pas sous celui-ci
      const f = new ici.FormData();
      f.append('conversation_id', it.convId);
      f.append('client_id', it.cid);
      if (it.content) f.append('content', it.content);
      if (it.fichier) f.append('attachments[]', it.fichier, it.nom || 'fichier');
      (it.champs || []).forEach(([cle, valeur]) => f.append(cle, valeur));
      const entetes = { Accept: 'application/json', 'X-CSRF-TOKEN': jeton.token };
      if (socket) entetes['X-Socket-ID'] = socket;
      let r;
      try { r = await ici.fetch('/messages', { method: 'POST', body: f, credentials: 'same-origin', headers: entetes }); }
      catch (e) { return 'reseau'; }
      if (r.ok) {
        const message = await r.json().catch(() => null);
        await retirer(it.cid);
        await signaler({ cid: it.cid, convId: it.convId, message });
      } else if ([401, 408, 419, 429].includes(r.status) || r.status >= 500) {
        return 'plus-tard';
      } else {
        // Refus définitif (bloqué, fichier interdit…) : gardé avec son explication, à réessayer ou retirer
        const d = await r.json().catch(() => ({}));
        it.echec = (d.errors ? Object.values(d.errors)[0][0] : d.message) || 'Envoi impossible.';
        await mettre(it);
        await signaler({ cid: it.cid, convId: it.convId, erreur: it.echec });
      }
    }
    return 'fini';
  }

  // Un seul envoi à la fois, même entre plusieurs onglets et le service worker : les messages partent dans l'ordre
  let enCours = null;
  function envoyer(signaler = () => {}, socket = null) {
    const lancer = () => partir(signaler, socket);
    if (ici.navigator.locks) return ici.navigator.locks.request('attasa-messages', lancer);
    return (enCours = (enCours || Promise.resolve()).catch(() => {}).then(lancer));
  }

  ici.AttasaFile = { tous, mettre, retirer, vider, envoyer };
})(self);
