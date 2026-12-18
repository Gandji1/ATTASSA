// Génère toutes les icônes (PWA, Apple, favicon, Android, bureau) à partir de resources/branding/*.svg.
// Usage : NODE_PATH=$(npm root -g) node scripts/build-icons.cjs   (nécessite Playwright et ImageMagick)
const { chromium } = require('playwright');
const { readFileSync, mkdirSync, copyFileSync } = require('node:fs');
const { execFileSync } = require('node:child_process');

const any = readFileSync('resources/branding/icon.svg', 'utf8');
const mask = readFileSync('resources/branding/icon-maskable.svg', 'utf8');
const out = [
  [any, 'public/icons/icon-192.png', 192], [any, 'public/icons/icon-512.png', 512],
  [mask, 'public/icons/maskable-192.png', 192], [mask, 'public/icons/maskable-512.png', 512],
  [mask, 'public/images/apple-touch-icon.png', 180],          // iOS arrondit lui-même : pleine page, sans transparence
  [any, 'public/icons/badge-96.png', 96],
  [any, 'public/icons/favicon-16.png', 16], [any, 'public/icons/favicon-32.png', 32], [any, 'public/icons/favicon-48.png', 48],
  [any, 'installers/desktop/build/icon.png', 1024],
];
mkdirSync('public/icons', { recursive: true });
mkdirSync('installers/desktop/build', { recursive: true });
(async () => {
const browser = await chromium.launch();
for (const [svg, file, size] of out) {
  const page = await browser.newPage({ viewport: { width: size, height: size }, deviceScaleFactor: 1 });
  await page.setContent(`<style>html,body{margin:0;background:transparent}svg{display:block;width:${size}px;height:${size}px}</style>${svg}`);
  await page.screenshot({ path: file, omitBackground: true, clip: { x: 0, y: 0, width: size, height: size } });
  await page.close();
}
await browser.close();
copyFileSync('resources/branding/icon.svg', 'public/favicon.svg');
execFileSync('convert', ['public/icons/favicon-16.png', 'public/icons/favicon-32.png', 'public/icons/favicon-48.png', 'public/favicon.ico']);
// Icônes Android antérieures à l'icône adaptative (Android 6 et 7)
for (const [dir, px] of [['mdpi', 48], ['hdpi', 72], ['xhdpi', 96], ['xxhdpi', 144], ['xxxhdpi', 192]]) {
  mkdirSync(`installers/android/app/src/main/res/mipmap-${dir}`, { recursive: true });
  execFileSync('convert', ['public/icons/icon-512.png', '-resize', `${px}x${px}`, `installers/android/app/src/main/res/mipmap-${dir}/ic_launcher.png`]);
}
console.log('Icônes générées.');
})();
