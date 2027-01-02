'use strict';
const test = require('node:test');
const assert = require('node:assert/strict');
const p = require('../src/policy');
const APP = 'https://attasabook.com';

test('le site reste dans la fenêtre, le reste non', () => {
  assert.equal(p.isInternal('https://attasabook.com/live/3', APP), true);
  assert.equal(p.isInternal('https://evil.attasabook.com.pirate.io/', APP), false);
  assert.equal(p.isInternal('http://attasabook.com/', APP), false, 'protocole différent');
  assert.equal(p.isInternal('https://accounts.google.com/o/oauth2/v2/auth', APP, ['accounts.google.com']), true);
  assert.equal(p.isInternal('https://accounts.google.com/', APP, []), false);
  assert.equal(p.isInternal('file:///etc/passwd', APP), false);
  assert.equal(p.isInternal('pas une adresse', APP), false);
});

test('seuls http(s), mailto et tel partent vers le navigateur du système', () => {
  for (const ok of ['https://exemple.org', 'http://exemple.org', 'mailto:a@b.c', 'tel:+22900000000']) assert.equal(p.canOpenExternally(ok), true, ok);
  for (const ko of ['file:///C:/Windows/System32/calc.exe', 'javascript:alert(1)', 'data:text/html,x', 'ms-msdt:/id', 'smb://serveur/partage', 'vbscript:x']) assert.equal(p.canOpenExternally(ko), false, ko);
});

test('les autorisations ne sont accordées qu\'au site Attasa', () => {
  assert.equal(p.isPermissionAllowed('media', 'https://attasabook.com/live', APP), true);
  assert.equal(p.isPermissionAllowed('notifications', 'https://attasabook.com/', APP), true);
  assert.equal(p.isPermissionAllowed('media', 'https://autre-site.com/', APP), false);
  assert.equal(p.isPermissionAllowed('geolocation', 'https://attasabook.com/', APP), false);
  assert.equal(p.isPermissionAllowed('openExternal', 'https://attasabook.com/', APP), false);
});

test('adresse du site : HTTPS imposé, variable d\'environnement ignorée une fois installée', () => {
  assert.equal(p.resolveAppUrl('https://attasabook.com/x', undefined, true), 'https://attasabook.com');
  assert.equal(p.resolveAppUrl('https://attasabook.com', 'http://localhost:8000', false), 'http://localhost:8000');
  assert.equal(p.resolveAppUrl('https://attasabook.com', 'http://localhost:8000', true), 'https://attasabook.com', 'ATTASA_URL ignorée en production');
  assert.throws(() => p.resolveAppUrl('http://attasabook.com', undefined, true));
  assert.throws(() => p.resolveAppUrl('http://exemple.org', undefined, false));
});

test('pastille de notifications', () => {
  assert.equal(p.unreadFromTitle('(3) Attasa'), 3);
  assert.equal(p.unreadFromTitle('(99+) Attasa'), 99);
  assert.equal(p.unreadFromTitle('Attasa'), 0);
  assert.equal(p.unreadFromTitle(undefined), 0);
});

test('choix de l\'écran à partager : titres échappés, seules les vignettes sont reconnues', () => {
  const page = p.pickerPage([{ name: '<img src=x onerror=1> "Film"', image: 'data:image/png;base64,AA' }]);
  assert.ok(page.includes('&lt;img src=x onerror=1&gt; &quot;Film&quot;'));
  assert.ok(!page.includes('<img src=x'));
  assert.equal(p.pickedSource('https://choix.invalid/2'), 2);
  assert.equal(p.pickedSource('https://choix.invalid/annuler'), null);
  assert.equal(p.pickedSource('https://autre.invalid/2'), null);
});
