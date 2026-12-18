# Installateurs Attasa Book

Trois façons d'installer l'application, toutes branchées sur le **même site** (mêmes comptes, mêmes données, mêmes fonctions : lives, appels, messages, Attasa Pay, notifications). La page publique **`/installer`** détecte l'appareil et propose la bonne option.

| Plateforme | Dossier | Technologie | Fichier publié |
|---|---|---|---|
| Tous (navigateur) | `public/` (manifeste, `sw.js`) | PWA installable | – |
| Android | `android/` | Activité web de confiance (Chrome plein écran) | `Attasa-Book.apk`, `Attasa-Book.aab` |
| Windows / macOS / Linux | `desktop/` | Electron | `Attasa-Book-Setup.exe`, `Attasa-Book.dmg`, `Attasa-Book.AppImage`, `Attasa-Book.deb` |
| iPhone / iPad | – | PWA (« Sur l'écran d'accueil ») | – |

## Ce qui est vérifié, et ce qui demande vos comptes

| | État |
|---|---|
| PWA : manifeste, icônes, service worker, page hors ligne, invite d'installation | Vérifié dans Chromium (aucune erreur d'installabilité) + tests automatiques |
| Android : compilation, lint, APK/AAB signés | Compilé ici (SDK Android réel) ; la **signature** demande votre clé (ci-dessous) |
| Linux : AppImage + .deb | Construits et lancés ici |
| Windows / macOS | Construits par GitHub Actions (impossibles sur Linux) ; **signature** = certificat à acheter |
| iOS | Pas d'application App Store sans compte Apple Developer (99 $/an) : la PWA fait le travail |

## 1. Application Android

1. Générez la clé **une seule fois** (gardez le fichier en lieu sûr : le perdre interdit toute mise à jour) :
   ```bash
   installers/android/make-keystore.sh attasa-release.jks
   ```
2. Enregistrez les 4 secrets affichés dans GitHub (Settings → Secrets and variables → Actions) : `ANDROID_KEYSTORE_BASE64`, `ANDROID_KEYSTORE_PASSWORD`, `ANDROID_KEY_ALIAS`, `ANDROID_KEY_PASSWORD`.
3. Dans Coolify (variables du site) : `ANDROID_SHA256_FINGERPRINTS=<empreinte affichée>` et `ANDROID_PACKAGE=com.attasabook.app`. Le site publie alors `/.well-known/assetlinks.json` : **sans lui, Android affiche une barre d'adresse** au lieu du plein écran.
4. Google Play (facultatif, recommandé pour inspirer confiance) : créez un compte développeur (25 $, une fois), envoyez `Attasa-Book.aab`, puis renseignez `INSTALLER_PLAY_URL`. Si vous activez la signature par Google Play, ajoutez aussi l'empreinte « Signature de l'application » de la console Play à `ANDROID_SHA256_FINGERPRINTS`.

Sans ces secrets, le workflow compile et contrôle (debug + lint) mais ne produit **aucun** APK publiable : il le signale par un message clair.

## 2. Application de bureau

`desktop/` ouvre le site (`attasa.url` dans `package.json`, remplacé par `APP_URL` au build) dans une fenêtre dédiée :

- caméra, micro, partage d'écran et notifications accordés **au site Attasa uniquement** ;
- tout lien externe s'ouvre dans le navigateur du système, jamais dans la fenêtre ;
- icône dans la zone de notification (fermer = réduire, la connexion temps réel reste active), pastille de notifications non lues, taille de fenêtre mémorisée, une seule instance ;
- page claire si le serveur est injoignable, rechargement automatique au retour du réseau ;
- mises à jour automatiques depuis les releases GitHub.

Limites à connaître : les notifications « push » du navigateur (service worker) ne sont pas livrées par Electron quand l'application est fermée ; la connexion Google/Apple dans la fenêtre dépend des règles de ces fournisseurs (la connexion par e-mail fonctionne toujours).

```bash
cd installers/desktop && npm ci && npm test && npm start      # développement (ATTASA_URL=http://localhost:8000 npm start pour un site local)
npm run dist:linux                                            # AppImage + .deb dans dist/
```

### Signature (supprime les avertissements « éditeur inconnu »)

Sans signature, Windows SmartScreen et macOS Gatekeeper affichent un avertissement : c'est exactement le sentiment de « suspect » que l'installateur doit faire disparaître. Il faut des comptes qui vous appartiennent :

- **Windows** : certificat de signature de code (OV ou EV, ~100–400 €/an) → secrets `WIN_CSC_LINK` (fichier .pfx en base64) et `WIN_CSC_KEY_PASSWORD`.
- **macOS** : compte Apple Developer → secrets `MAC_CSC_LINK`, `MAC_CSC_KEY_PASSWORD` (certificat « Developer ID Application »), `APPLE_ID`, `APPLE_APP_SPECIFIC_PASSWORD`, `APPLE_TEAM_ID` (notarisation).

Ensuite, mettez `INSTALLERS_WINDOWS_SIGNED=true` / `INSTALLERS_MACOS_SIGNED=true` pour retirer la note d'avertissement de la page `/installer`.

## 3. Publier une version

```bash
git tag v1.0.0 && git push origin v1.0.0
```

Le workflow **Applications** construit tout, puis publie une release GitHub aux noms de fichiers fixes. Renseignez ensuite `INSTALLERS_GITHUB_REPO=Gandji1/ATTASSA` (dépôt **public** requis pour des liens de téléchargement publics) : la page `/installer` pointe vers `releases/latest/download/<fichier>` en passant par le site (`/installer/telecharger/<plateforme>`).

## Icônes

`resources/branding/*.svg` → `NODE_PATH=$(npm root -g) node scripts/build-icons.cjs` régénère toutes les icônes (PWA, Apple, favicon, Android, bureau).
