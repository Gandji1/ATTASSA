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

/** Nombre de notifications non lues d'après le titre de la page « (3) Attasa Book ». */
function unreadFromTitle(title) {
  const m = /^\((\d{1,3})\+?\)/.exec(title || '');
  return m ? Number(m[1]) : 0;
}

module.exports = { isInternal, canOpenExternally, isPermissionAllowed, resolveAppUrl, unreadFromTitle, ALLOWED_PERMISSIONS };
