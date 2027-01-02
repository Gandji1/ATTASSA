'use strict';
/**
 * Règles de sécurité de l'application de bureau (sans dépendance à Electron : testables seules).
 * - L'application n'affiche que le site Attasa ; tout autre lien s'ouvre dans le navigateur du système.
 * - Les autorisations (caméra, micro, notifications…) ne sont accordées qu'au site Attasa.
 */

const ALLOWED_PERMISSIONS = new Set([
  'media', 'mediaKeySystem', 'notifications', 'fullscreen', 'clipboard-sanitized-write', 'display-capture', 'pointerLock', 'audioCapture', 'videoCapture',
]);
const EXTERNAL_PROTOCOLS = new Set(['https:', 'http:', 'mailto:', 'tel:']);

function originOf(url) { try { return new URL(url).origin; } catch { return null; } }

/** Le lien reste-t-il dans la fenêtre ? (site Attasa, ou fournisseur de connexion déclaré) */
function isInternal(url, appUrl, extraAuthHosts = []) {
  let u; try { u = new URL(url); } catch { return false; }
  if (u.protocol === 'file:' || u.protocol === 'about:') return false;
  if (u.origin === originOf(appUrl)) return true;
  return u.protocol === 'https:' && extraAuthHosts.includes(u.hostname);
}

/** Lien externe sûr à confier au navigateur du système (jamais file:, javascript:, data:…). */
function canOpenExternally(url) {
  try { return EXTERNAL_PROTOCOLS.has(new URL(url).protocol); } catch { return false; }
}

/** Autorisation accordée seulement au site Attasa et seulement pour la liste ci-dessus. */
function isPermissionAllowed(permission, requestingUrl, appUrl) {
  return ALLOWED_PERMISSIONS.has(permission) && originOf(requestingUrl) === originOf(appUrl);
}

/** L'adresse du site : variable d'environnement (développement uniquement) ou package.json ; HTTPS imposé hors localhost. */
function resolveAppUrl(pkgUrl, envUrl, isPackaged) {
  const candidate = (!isPackaged && envUrl) ? envUrl : pkgUrl;
  const u = new URL(candidate);
  const local = ['localhost', '127.0.0.1', '[::1]'].includes(u.hostname);
  if (u.protocol !== 'https:' && !(local && u.protocol === 'http:')) throw new Error('Adresse du site invalide : HTTPS requis.');
  return u.origin;
}

/** Nombre de notifications non lues d'après le titre de la page « (3) Attasa ». */
function unreadFromTitle(title) {
  const m = /^\((\d{1,3})\+?\)/.exec(title || '');
  return m ? Number(m[1]) : 0;
}

const echapper = (s) => String(s).replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));

/** Page du choix de l'écran à partager. Les titres de fenêtres viennent d'autres programmes : toujours échappés. */
function pickerPage(sources) {
  const cartes = sources.map((s, i) => `<a href="https://choix.invalid/${i}"><img src="${echapper(s.image)}" alt=""><span>${echapper(s.name)}</span></a>`).join('');
  return `<!doctype html><html lang="fr"><meta charset="utf-8"><title>Partager votre écran</title>
<meta http-equiv="Content-Security-Policy" content="default-src 'none'; img-src data:; style-src 'unsafe-inline'">
<style>body{margin:0;padding:16px;font:14px system-ui,sans-serif;background:#111;color:#fff}h1{font-size:16px;margin:0 0 12px}
div{display:grid;grid-template-columns:repeat(auto-fill,minmax(210px,1fr));gap:12px}a{color:#fff;text-decoration:none;border:1px solid #333;border-radius:10px;overflow:hidden;background:#1c1c1c}
a:hover,a:focus{border-color:#1877f2}img{width:100%;aspect-ratio:16/9;object-fit:contain;background:#000;display:block}span{display:block;padding:8px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis}
p a{display:inline-block;padding:8px 14px;margin-top:14px}</style>
<h1>Choisissez l'écran ou la fenêtre à montrer</h1><div>${cartes}</div><p><a href="https://choix.invalid/annuler">Annuler</a></p></html>`;
}

/** Numéro de la vignette touchée, ou null (annulation, adresse inconnue). */
function pickedSource(url) {
  const m = /^https:\/\/choix\.invalid\/(\d{1,3})$/.exec(url || '');
  return m ? Number(m[1]) : null;
}

module.exports = { isInternal, canOpenExternally, isPermissionAllowed, resolveAppUrl, unreadFromTitle, pickerPage, pickedSource, ALLOWED_PERMISSIONS };
