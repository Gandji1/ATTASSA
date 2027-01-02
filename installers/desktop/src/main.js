'use strict';
const { app, BrowserWindow, Menu, Tray, shell, session, desktopCapturer, nativeImage, dialog } = require('electron');
const fs = require('node:fs');
const path = require('node:path');
const policy = require('./policy');

const pkg = require('../package.json');
const APP_URL = policy.resolveAppUrl(pkg.attasa.url, process.env.ATTASA_URL, app.isPackaged);
const AUTH_HOSTS = pkg.attasa.extraAuthHosts || [];
const ICON = path.join(__dirname, '..', 'build', 'icon.png');

let win = null;
let tray = null;
let quitting = false;

// ── Une seule fenêtre : relancer l'application ramène la fenêtre existante ──
if (!app.requestSingleInstanceLock()) { app.quit(); } else {
  app.on('second-instance', (_e, argv) => {
    showWindow();
    const link = argv.find((a) => a.startsWith('attasa://'));
    if (link) openDeepLink(link);
  });
}

// ── Taille et position de la fenêtre mémorisées entre deux lancements ──
const stateFile = () => path.join(app.getPath('userData'), 'window-state.json');
function loadState() {
  try { return JSON.parse(fs.readFileSync(stateFile(), 'utf8')); } catch { return {}; }
}
function saveState() {
  if (!win || win.isDestroyed()) return;
  try {
    const b = win.getNormalBounds();
    fs.writeFileSync(stateFile(), JSON.stringify({ ...b, maximized: win.isMaximized() }));
  } catch { /* disque en lecture seule : sans importance */ }
}

function userAgent() {
  // Chrome « pur » + signature : Google refuse les connexions depuis un agent « Electron » ; le site reconnaît « AttasaDesktop ».
  const base = session.defaultSession.getUserAgent().replace(/\s(Electron|AttasaBook|attasa-book-desktop)\/[\d.]+/gi, '');
  return `${base} AttasaDesktop/${app.getVersion()}`;
}

function createWindow() {
  const st = loadState();
  win = new BrowserWindow({
    width: st.width || 1280, height: st.height || 820, x: st.x, y: st.y, minWidth: 380, minHeight: 560,
    show: false, backgroundColor: '#fff7ed', title: 'Attasa', icon: ICON, autoHideMenuBar: true,
    webPreferences: { contextIsolation: true, nodeIntegration: false, sandbox: true, spellcheck: true, backgroundThrottling: false },
  });
  if (st.maximized) win.maximize();
  win.once('ready-to-show', () => win.show());

  win.webContents.setUserAgent(userAgent());
  win.loadURL(APP_URL);

  // Liens : le site reste dans la fenêtre, le reste part dans le navigateur du système
  win.webContents.setWindowOpenHandler(({ url }) => {
    if (policy.isInternal(url, APP_URL, AUTH_HOSTS)) return { action: 'allow', overrideBrowserWindowOptions: { autoHideMenuBar: true, icon: ICON } };
    if (policy.canOpenExternally(url)) shell.openExternal(url);
    return { action: 'deny' };
  });
  win.webContents.on('will-navigate', (e, url) => {
    if (policy.isInternal(url, APP_URL, AUTH_HOSTS) || url.startsWith('file://') && url.endsWith('/src/offline.html')) return;
    e.preventDefault();
    if (policy.canOpenExternally(url)) shell.openExternal(url);
  });

  // Serveur injoignable : page claire (et rechargement automatique au retour du réseau) au lieu d'un écran blanc
  win.webContents.on('did-fail-load', (_e, code, desc, url, isMainFrame) => {
    if (!isMainFrame || code === -3 /* annulé */ || !url.startsWith('http')) return;
    win.loadFile(path.join(__dirname, 'offline.html'), { query: { target: APP_URL, reason: `${desc} (${code})` } });
  });

  // Pastille de notifications non lues : « (3) Attasa »
  win.webContents.on('page-title-updated', (_e, title) => app.setBadgeCount(policy.unreadFromTitle(title)));

  win.on('resize', saveState); win.on('move', saveState);
  // Fermer la fenêtre réduit dans la zone de notification : la connexion temps réel (messages, lives) reste active
  win.on('close', (e) => { saveState(); if (!quitting && tray) { e.preventDefault(); win.hide(); } });
  win.on('closed', () => { win = null; });
}

function showWindow() {
  if (!win) createWindow();
  if (win.isMinimized()) win.restore();
  win.show(); win.focus();
}

function openDeepLink(link) {
  // attasa://chemin → https://site/chemin (seul le chemin est repris : jamais une autre adresse)
  try {
    const u = new URL(link);
    const target = new URL((u.hostname ? '/' + u.hostname : '') + u.pathname + u.search, APP_URL);
    if (target.origin === new URL(APP_URL).origin) { showWindow(); win.loadURL(target.toString()); }
  } catch { /* lien invalide : ignoré */ }
}

function setupMenu() {
  const template = [
    ...(process.platform === 'darwin' ? [{ role: 'appMenu' }] : []),
    { label: 'Fichier', submenu: [
      { label: 'Accueil', accelerator: 'CmdOrCtrl+H', click: () => win?.loadURL(APP_URL) },
      { label: 'Actualiser', accelerator: 'CmdOrCtrl+R', click: () => win?.webContents.reload() },
      { type: 'separator' },
      { label: 'Quitter', accelerator: process.platform === 'darwin' ? 'Cmd+Q' : 'Ctrl+Q', click: () => { quitting = true; app.quit(); } },
    ] },
    { role: 'editMenu', label: 'Édition' },
    { label: 'Affichage', submenu: [
      { role: 'resetZoom', label: 'Zoom normal' }, { role: 'zoomIn', label: 'Zoom avant' }, { role: 'zoomOut', label: 'Zoom arrière' },
      { type: 'separator' }, { role: 'togglefullscreen', label: 'Plein écran' },
    ] },
    { label: 'Aide', submenu: [
      { label: 'Conditions d\'utilisation', click: () => shell.openExternal(APP_URL + '/terms') },
      { label: 'Confidentialité', click: () => shell.openExternal(APP_URL + '/privacy') },
      { label: `Version ${app.getVersion()}`, enabled: false },
    ] },
  ];
  Menu.setApplicationMenu(Menu.buildFromTemplate(template));
}

function setupTray() {
  try {
    const img = nativeImage.createFromPath(ICON).resize({ width: 22, height: 22 });
    tray = new Tray(img);
    tray.setToolTip('Attasa');
    tray.setContextMenu(Menu.buildFromTemplate([
      { label: 'Ouvrir Attasa', click: showWindow },
      { label: 'Quitter', click: () => { quitting = true; app.quit(); } },
    ]));
    tray.on('click', showWindow);
  } catch { tray = null; /* pas de zone de notification (certains bureaux Linux) : la fenêtre se ferme normalement */ }
}

// Petite fenêtre de choix, sans script : chaque vignette est un lien que l'on intercepte
function choisirSource(sources) {
  return new Promise((resolve) => {
    let choix = null;
    const selecteur = new BrowserWindow({
      parent: win ?? undefined, modal: !!win, width: 760, height: 580, title: 'Partager votre écran', icon: ICON, autoHideMenuBar: true, minimizable: false,
      webPreferences: { contextIsolation: true, nodeIntegration: false, sandbox: true, javascript: false },
    });
    selecteur.setMenu(null);
    selecteur.webContents.on('will-navigate', (e, url) => {
      e.preventDefault();
      const i = policy.pickedSource(url);
      if (i !== null) choix = sources[i] || null;
      selecteur.close();
    });
    selecteur.on('closed', () => resolve(choix));
    const page = policy.pickerPage(sources.map((s) => ({ name: s.name, image: s.thumbnail.toDataURL() })));
    selecteur.loadURL('data:text/html;charset=utf-8,' + encodeURIComponent(page));
  });
}

function setupPermissions() {
  const ses = session.defaultSession;
  ses.setPermissionRequestHandler((wc, permission, cb, details) => cb(policy.isPermissionAllowed(permission, details.requestingUrl || wc.getURL(), APP_URL)));
  ses.setPermissionCheckHandler((wc, permission, origin) => policy.isPermissionAllowed(permission, origin || wc?.getURL() || '', APP_URL));
  // Partage d'écran (lives, appels) : la personne choisit l'écran ou la fenêtre ; macOS récent affiche son propre sélecteur
  ses.setDisplayMediaRequestHandler(async (request, cb) => {
    if (!policy.isPermissionAllowed('display-capture', request.securityOrigin || '', APP_URL)) return cb({});
    try {
      const moi = win?.getMediaSourceId();
      const sources = (await desktopCapturer.getSources({ types: ['screen', 'window'], thumbnailSize: { width: 320, height: 180 } }))
        .filter((s) => s.id !== moi).slice(0, 30);
      const source = await choisirSource(sources);
      // Le son de l'ordinateur ne peut être repris que sous Windows
      cb(source ? { video: source, ...(request.audioRequested && process.platform === 'win32' ? { audio: 'loopback' } : {}) } : {});
    } catch { cb({}); }
  }, { useSystemPicker: true });
}

function setupUpdates() {
  if (!app.isPackaged) return;
  try {
    const { autoUpdater } = require('electron-updater');
    autoUpdater.autoDownload = true;
    autoUpdater.on('error', () => { /* hors ligne, ou application non signée sur macOS : on réessaiera au prochain lancement */ });
    autoUpdater.on('update-downloaded', async (info) => {
      const r = await dialog.showMessageBox(win ?? undefined, {
        type: 'info', buttons: ['Redémarrer maintenant', 'Plus tard'], defaultId: 0, cancelId: 1,
        title: 'Mise à jour prête', message: `Attasa ${info.version} est prête.`, detail: 'Redémarrez l\'application pour l\'installer.',
      });
      if (r.response === 0) { quitting = true; autoUpdater.quitAndInstall(); }
    });
    autoUpdater.checkForUpdates().catch(() => {});
    setInterval(() => autoUpdater.checkForUpdates().catch(() => {}), 6 * 3600 * 1000);
  } catch { /* module absent en développement */ }
}

app.setAppUserModelId('com.attasabook.desktop');
app.setAsDefaultProtocolClient('attasa');
app.on('open-url', (e, link) => { e.preventDefault(); openDeepLink(link); });

app.whenReady().then(() => {
  setupMenu(); setupPermissions(); setupTray(); createWindow(); setupUpdates();
  app.on('activate', showWindow);
});
app.on('before-quit', () => { quitting = true; });
app.on('window-all-closed', () => { if (process.platform !== 'darwin' && !tray) app.quit(); });
