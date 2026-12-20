# 🌍 Attasa Book — Réseau Social Complet

> Réseau social ultra-moderne Laravel 11 · Bilingue FR/EN · Dual-thème · 26 modules

---

## 🚀 Démarrage (Windows + XAMPP)

### Une seule chose à faire

Double-cliquez sur **`DEMARRER-ATTASSA.bat`**, puis connectez-vous.

Le navigateur s'ouvre tout seul sur **http://127.0.0.1:8000** :

| Rôle | Email | Mot de passe |
|------|-------|--------------|
| Super Admin | admin@attasabook.com | Admin@2024! |
| Démo | demo@attasabook.com | Demo@2024! |

_Comptes de démonstration créés uniquement en `local`/`staging` ; en production, l'administrateur n'existe que si `ADMIN_PASSWORD` est défini._

⚠️ **Laissez la fenêtre noire ouverte** : la fermer arrête le site.
Pour relancer plus tard, double-cliquez à nouveau sur le même fichier.

### Ce que le script fait tout seul

1. trouve PHP dans XAMPP (`C:\xampp\php`), même s'il n'est pas dans le PATH ;
2. vérifie les extensions PHP et **les active dans `php.ini`** si elles manquent
   (sauvegarde : `php.ini.attasa-backup`), puis redémarre PHP ;
3. crée le fichier `.env` à partir de `.env.xampp` ;
4. **démarre MySQL** s'il est arrêté, et crée la base `attasabook` ;
5. installe Composer **s'il est absent**, puis les dépendances PHP ;
6. génère la clé applicative ;
7. crée les tables et les données de démonstration (seulement si la base est vide) ;
8. crée le lien `public/storage`, avec repli en jonction si Windows refuse ;
9. lance le serveur et ouvre le navigateur.

Node.js n'est **pas** nécessaire : l'interface compilée est fournie dans `public/build`.
Elle n'est à recompiler (`npm install && npm run build`) qu'après modification du CSS/JS.

### Si le script s'arrête

Il affiche la cause et la marche à suivre. Les deux seuls cas possibles sont :
PHP absent ou trop ancien (installez XAMPP avec PHP 8.2+), et MySQL introuvable
(démarrez-le depuis le panneau XAMPP).

### Mise à jour

Le script récupère automatiquement les dernières corrections au lancement.
Pour l'en empêcher : `DEMARRER-ATTASSA.bat --no-update`.

### Activer le temps réel (messagerie instantanée, lives)

Dans `.env`, remplacez `BROADCAST_CONNECTION=log` par `BROADCAST_CONNECTION=reverb`,
puis relancez `DEMARRER-ATTASSA.bat` : le serveur WebSocket démarre tout seul dans
une seconde fenêtre. Aucune recompilation n'est nécessaire.

Sans cette modification, le site fonctionne normalement : les nouveaux messages
apparaissent au rafraîchissement plutôt qu'instantanément.

### Lancer les tests

63 tests couvrent les pages principales, le portefeuille et la publication.
Ils ont besoin des dépendances de développement et d'une base `attasabook_test` :

```bash
composer install
php artisan test
```

### Base de données : PostgreSQL (Neon) ou MySQL

La cible de production est **PostgreSQL** (Neon). Le code est écrit pour fonctionner
sur les deux moteurs : `DB_CONNECTION=pgsql` (défaut de `.env.example`) ou `mysql`
(`.env.xampp`, pour le poste Windows).

- Neon : `DB_HOST=<projet>-pooler.<région>.aws.neon.tech`, `DB_SSLMODE=require`.
- Le mode strict est actif par défaut (`DB_STRICT=true`), comme sur PostgreSQL.
- La suite de tests complète passe sur **PostgreSQL 16** et sur **MariaDB 10.11** (MySQL 8 n'a pas été essayé,
  mais ses fonctions SQL utilisées sont les mêmes). Seuls les tests de sauvegarde (`db:backup`, PostgreSQL uniquement) sont ignorés sur MariaDB.
  Pour essayer MySQL/MariaDB : `DB_CONNECTION=mysql php artisan test`.
- Le schéma vient uniquement des migrations (`php artisan migrate --seed`) : aucun dump SQL n'est versionné.

### Voir la base de données

phpMyAdmin : http://localhost/phpmyadmin (démarrez Apache dans XAMPP), base `attasabook`.

---

## 🏗️ Structure des modules

| # | Module | Routes | Controller | Vues |
|---|--------|--------|------------|------|
| 1 | Authentification | `/login`, `/register`, `/forgot-password` | AuthController | ✅ |
| 2 | Profil | `/{username}`, `/profile/edit` | ProfileController | ✅ |
| 3 | Feed | `/`, `/feed/more` | FeedController | ✅ |
| 4 | Amis & Abonnés | `/friends`, `/users/{id}/follow` | FriendController | ✅ |
| 5 | Messagerie | `/messages`, WebSocket | ConversationController | ✅ |
| 6 | Pages | `/pages` | PageController | ✅ |
| 7 | Groupes | `/groups` | GroupController | ✅ |
| 8 | Événements | `/events` | EventController | ✅ |
| 9 | Lives | `/live` | LiveController | ✅ |
| 10 | Stories | `/stories` | StoryController | ✅ |
| 11 | Reels | `/reels` | ReelController | ✅ |
| 12 | Watch | `/watch` | WatchController | ✅ |
| 13 | Notifications | `/notifications` | NotificationController | ✅ |
| 14 | Recherche | `/search` | SearchController | ✅ |
| 15 | Marketplace | `/marketplace` | MarketplaceController | ✅ |
| 16 | Emplois | `/jobs` | JobController | ✅ |
| 17 | Publicités | `/ads` | AdController | ✅ |
| 18 | Monétisation | `/creator` | CreatorController | ✅ |
| 19 | Appels WebRTC | `/rooms/{token}` | CallController | ✅ |
| 20 | Jeux | `/games` | GamesController | ✅ |
| 21 | Anniversaires | `/birthdays` | BirthdayController | ✅ |
| 22 | Portefeuille | `/wallet` | WalletController | ✅ |
| 23 | Langue | Middleware SetLocale | — | ✅ |
| 24 | Paramètres | `/settings` | SettingsController | ✅ |
| 25 | Modération | Admin panel | Admin/ModerationController | ✅ |
| 26 | Administration | `/admin` | Admin/DashboardController | ✅ |

---

## 🎨 Design System

- **Thème orange** (défaut) : `data-theme="orange"`
- **Thème bleu** : `data-theme="blue"`
- **Mode sombre orange** : `data-theme="dark"`
- **Mode sombre bleu** : `data-theme="dark-blue"`

Basculement via le sélecteur dans la navbar.

---

## 🌐 Langues

- 🇫🇷 Français (défaut)
- 🇬🇧 English
- Changement via le menu profil ou `PUT /settings/language`

---

## 🚢 Déploiement production

**Architecture retenue** : toute l'application tourne sur **Coolify** (une seule image Docker, quatre services),
la base sur **Neon** (PostgreSQL), les médias sur **Cloudflare R2 / AWS S3**, le cache/sessions/file sur **Redis**.
**Vercel** ne sert qu'à rediriger un domaine secondaire (voir plus bas) : l'application ne peut pas y être hébergée.

| Service Coolify | `CONTAINER_ROLE` | Ce que fait le conteneur | Port | Santé |
|-----------------|------------------|--------------------------|------|-------|
| Web | `web` (défaut) | migrations → `optimize` → PHP-FPM + nginx | 80 | `GET /up` |
| Temps réel | `reverb` | `php artisan reverb:start` (messagerie instantanée, lives, appels) | 8080 | port TCP |
| File d'attente | `queue` | `php artisan queue:work` (e-mails, notifications, rappels) | — | processus |
| Planificateur | `scheduler` | `php artisan schedule:work` (tâches planifiées ci-dessous) | — | processus |
| Redis | image `redis:7` | sessions, cache, file d'attente, verrous `onOneServer` | 6379 | `redis-cli ping` |

Sans le worker, les e-mails ne partent pas ; sans le planificateur, les abonnements, règlements et rappels ne tournent pas.

### Neon : ce qu'il faut relever

Dans la console Neon, *Connect* du projet (base et rôle de l'application, pas le rôle propriétaire du projet si vous en avez créé un autre) :

| Variable Coolify | Valeur à copier |
|------------------|-----------------|
| `DB_HOST` | hôte avec **`-pooler`** (ex. `ep-xxx-pooler.eu-central-1.aws.neon.tech`) : trafic web, worker, planificateur |
| `DB_MIGRATION_HOST` | le même hôte **sans** `-pooler` : migrations au démarrage et `db:backup` |
| `DB_DATABASE` / `DB_USERNAME` / `DB_PASSWORD` | base, rôle et mot de passe affichés |
| `DB_SSLMODE` | `require` |
| `DB_PORT` | `5432` |
| `PG_CLIENT_VERSION` (build arg) | version majeure PostgreSQL du projet Neon (`pg_dump` doit être ≥ au serveur) |

Points propres à Neon : la base se met **en veille** après quelques minutes sans trafic (première requête plus lente ; délai de connexion
`DB_CONNECT_TIMEOUT=15` s) ; l'extension `pg_trgm` (recherche) est créée par la migration, ce qui demande un rôle autorisé à créer des extensions
(le rôle par défaut de Neon l'est) ; le plan gratuit limite stockage, temps de calcul et durée de l'historique de restauration. Ne mettez jamais ces
valeurs dans le dépôt ni dans une conversation : uniquement dans les variables d'environnement Coolify. Validation : `app:preflight` (section « Base de données »).

### Déploiement sur Coolify (pas à pas)

1. **Neon** : créer le projet. Relever deux chaînes de connexion : l'hôte *pooled* (`…-pooler….neon.tech`) et l'hôte
   *direct* (sans `-pooler`).
2. **Redis** : dans Coolify, ajouter une base *Redis* ; noter son nom d'hôte interne et son mot de passe.
3. **Application « web »** : *New resource → Public/Private repository*, dépôt `Gandji1/attassa`, branche de production,
   *Build Pack = Dockerfile* (le `Dockerfile` est à la racine), port exposé **80**, domaine `https://attasabook.com`,
   chemin de santé `/up`.
4. **Application « reverb »** : même dépôt et même Dockerfile ; variable `CONTAINER_ROLE=reverb` ; port **8080** ;
   domaine dédié `https://ws.attasabook.com` (Coolify/Traefik gère déjà les WebSockets et le TLS).
5. **Applications « queue » et « scheduler »** : même dépôt et même Dockerfile ; `CONTAINER_ROLE=queue` puis
   `CONTAINER_ROLE=scheduler` ; aucun domaine ni port.
6. **Variables d'environnement** : les saisir dans les quatre applications (variables partagées de l'équipe/projet
   pour ne les écrire qu'une fois). Valeurs propres à ce montage :

   | Variable | Valeur |
   |----------|--------|
   | `APP_KEY` | `php artisan key:generate --show` (**identique** sur les 4 services, sinon les sessions/liens signés cassent) |
   | `APP_URL` | `https://attasabook.com` |
   | `DB_HOST` | hôte Neon *pooled* ; `DB_SSLMODE=require` ; `DB_MIGRATION_HOST` = hôte Neon *direct* (migrations) |
   | `REDIS_HOST` / `REDIS_PASSWORD` | ceux de la base Redis Coolify |
   | `REVERB_HOST` / `REVERB_PORT` / `REVERB_SCHEME` | `ws.attasabook.com` / `443` / `https` (adresse publique : le navigateur **et** le web l'utilisent) |
   | `REVERB_APP_ID` / `_KEY` / `_SECRET` | trois valeurs aléatoires, identiques sur web et reverb |
   | `ADMIN_PASSWORD` | 12 caractères minimum (crée `admin@attasabook.com` au premier démarrage) |
   | `MEDIA_DISK=s3`, `PRIVATE_DISK=s3_private`, `AWS_*` | R2/S3 (voir `.env.example`) |
   | `VAPID_PUBLIC_KEY` / `VAPID_PRIVATE_KEY` | (facultatif) notifications push : générer **une fois** avec `attasa-entrypoint php artisan webpush:keys` ; sans elles le bouton push n'est pas proposé |

7. Déployer **d'abord le service web** : il applique les migrations (`RUN_MIGRATIONS=true`, défaut), les seeders
   idempotents (rôles, réglages, administrateur) puis sert le site. Déployer ensuite reverb, queue et scheduler.
8. Déclarer les webhooks : CinetPay → `https://attasabook.com/webhooks/cinetpay`, LiveKit → `https://attasabook.com/webhooks/livekit`.

### Contrôle de mise en ligne : `app:preflight`

Après chaque changement de variables ou de service, lancer dans le conteneur *web* (terminal Coolify) :

```bash
attasa-entrypoint php artisan app:preflight
```

La commande utilise les vraies variables du conteneur et vérifie : clés et HTTPS, connexion Neon (SSL, hôte direct, migrations,
rôles, administrateur), Redis, cache, sessions, file d'attente et tâches échouées, **battement du planificateur**, écriture/lecture/suppression
sur les disques média et privé (R2/S3), transport e-mail, joignabilité de Reverb et de LiveKit, configuration CinetPay, Google/Apple,
sauvegarde. `✗` = bloquant (code de sortie 1), `⚠` = à regarder, `·` = information. Options : `--json`, `--strict`, `--skip-network`.
Elle affiche aussi les adresses de webhook à déclarer chez CinetPay et LiveKit.

Variables de pilotage du conteneur : `RUN_MIGRATIONS` (`true`/`false`), `RUN_SEEDERS`, `DB_MIGRATION_HOST`,
`FPM_MAX_CHILDREN` (défaut 20), `QUEUE_NAMES` (défaut `REDIS_QUEUE,default,media` : la file `media` convertit les vidéos avec ffmpeg, présent dans l'image), `REVERB_SERVER_PORT`.
La commande d'un conteneur peut aussi être remplacée : `attasa-entrypoint php artisan app:preflight`.

> **Plusieurs instances web** : possible (sessions et cache sont dans Redis, médias dans R2/S3). Garder **une seule**
> instance `reverb`, `scheduler` ; plusieurs `queue` sont possibles. Pour plusieurs instances Reverb, activer
> `REVERB_SCALING_ENABLED=true`.

### Essai local avec Docker

```bash
cp .env.example .env     # renseigner APP_KEY, DB_*, REVERB_APP_*, ADMIN_PASSWORD
docker compose --profile localdb up -d --build     # avec un PostgreSQL local
docker compose up -d --build                       # avec Neon (DB_HOST dans .env)
```

Le site répond sur `http://localhost:8000`, Reverb sur `localhost:8080`. Dans ce mode, le serveur web publie vers le
service interne `reverb` pendant que le navigateur utilise `REVERB_CLIENT_HOST/PORT/SCHEME`.

### Tâches planifiées (exécutées par le service `scheduler`)

| Commande | Fréquence |
|----------|-----------|
| `calls:expire` | chaque minute |
| messages éphémères | toutes les 5 minutes |
| stories expirées, `ads:settle`, `events:settle-tickets`, `hashtags:trending` | chaque heure |
| `pages:renew-subscriptions` | 03 h 00 |
| `creator:accrue` | 03 h 30 |
| anniversaires | 08 h 00 |
| `events:send-reminders` (J-7, J-1) | 09 h 00 |
| entretien des files et du cache | quotidien / hebdomadaire |

Les heures sont celles de `APP_TIMEZONE` (`Africa/Abidjan`). `onOneServer()` s'appuie sur Redis.

### Vercel (domaine secondaire uniquement)

L'application a besoin de processus permanents (WebSocket, worker, planificateur), d'envois de fichiers volumineux
(512 Mo) et d'un système de fichiers inscriptible : le modèle *serverless* de Vercel ne le permet pas, et PHP n'y est
disponible que par un runtime communautaire. Elle n'y est donc **pas** déployée.
`deploy/vercel/vercel.json` redirige (308) un domaine secondaire (ex. `attasabook.net`, `www`) vers le domaine
principal : créer un projet Vercel avec `deploy/vercel` comme dossier racine, y rattacher le domaine, et adapter la
destination dans le fichier si le domaine principal diffère.

### Mise à jour d'un serveur classique (sans Docker)

`DEPLOY_BRANCH=main bash scripts/deploy.sh` : maintenance, `git merge --ff-only`, `composer install --no-dev`,
migrations, `optimize`, redémarrage de la file et de Reverb, remise en ligne (même en cas d'échec).
Il faut alors lancer soi-même (systemd/Supervisor) PHP-FPM + nginx, `reverb:start`, `queue:work` et `schedule:work`.

À chaque déploiement : `php artisan migrate --force` puis `php artisan optimize` (faits automatiquement par l'image Docker).

### Sauvegardes et restauration

- **Neon** garde un historique et permet de revenir à un instant donné (*Restore*, selon la durée de rétention du forfait).
- **Copie indépendante** : `php artisan db:backup` (planifiée chaque nuit à 02 h 15 en production) fait un `pg_dump`
  compressé, le relit avec `pg_restore --list`, le dépose dans `backups/db/` du **disque privé** (bucket R2/S3 non public)
  et ne garde que les `BACKUP_KEEP` plus récentes (14 par défaut). Elle utilise l'hôte direct `DB_MIGRATION_HOST`.
  Un échec sort en erreur (visible dans les journaux et Sentry). Test manuel : `attasa-entrypoint php artisan db:backup`.
- **Restaurer** dans une base vide (récupérer le fichier `.dump` du bucket) :
  ```bash
  createdb attasabook_restore
  pg_restore --no-owner --dbname=attasabook_restore attasa-AAAAMMJJ-HHMMSS.dump
  ```
  Puis pointer `DB_DATABASE`/`DB_HOST` vers cette base. Faites un essai de restauration une fois par trimestre.
- Les **médias** vivent sur R2/S3 : activer le versionnage du bucket (ou la réplication) côté Cloudflare/AWS.
- `pg_dump` doit être de version ≥ celle du serveur : `--build-arg PG_CLIENT_VERSION=…` dans le Dockerfile (17 par défaut).

### Sécurité et performances (durcissement)

- **En-têtes** posés par l'application (`SecurityHeaders`) : `nosniff`, anti-clickjacking (`frame-ancestors`), `Referrer-Policy`,
  `Permissions-Policy`, HSTS en HTTPS de production. nginx isole en plus les fichiers envoyés (`/storage/`, CSP `sandbox`) et
  n'exécute que `index.php`.
- **Fichiers envoyés** : types autorisés listés partout (messagerie, publicités, publications, stories, reels…) ; jamais de HTML, SVG ni script.
- **Index** : la migration `…000027_foreign_key_indexes` indexe toutes les clés étrangères (PostgreSQL ne le fait pas seul).
- **Requêtes** : fil d'actualité 97 → 23 requêtes SQL, liste des conversations 23 → 4, recherche 52 → 12, profil 25 → 9
  (jeu de 40 membres, 150 publications). `PerformanceTest` empêche le retour des requêtes en boucle.
- **Charge** (nginx + PHP-FPM, 8 requêtes simultanées, 1 machine d'essai à ressources limitées, 0 erreur) : 50 à 160 requêtes/s selon la page,
  p99 ≤ 250 ms sur le fil. À refaire sur l'infrastructure réelle avant un lancement public ; la limitation de débit (300 requêtes/min par
  membre) répond `429` au-delà.

### Effacement du compte (RGPD)

*Paramètres → Supprimer le compte* efface réellement les données personnelles (publications, commentaires, messages
envoyés, amis, médias et fichiers, CV, pièces d'identité…) et anonymise le compte. Sont **conservés**, rattachés au compte
anonymisé : portefeuille et historique financier (obligation comptable), signalements, sanctions et recours.
La suppression est refusée tant qu'il reste un solde, un retrait en cours, une campagne publicitaire financée ou des
billets d'événement non reversés. Pages et groupes sont transmis à un autre administrateur, ou supprimés s'il n'y en a pas.
L'export de données (RGPD art. 15/20) est dans *Paramètres → Mes données*.

### Variables d'environnement

Voir `.env.example`, commenté. Les points qui bloquent la mise en ligne s'ils sont oubliés :

- **Base de données** : `DB_CONNECTION=pgsql`, hôte Neon (`…-pooler…`), `DB_SSLMODE=require`.
- **Administrateur** : `ADMIN_PASSWORD` (12 caractères minimum) est **obligatoire** ; le seeder refuse de s'exécuter sans.
  Aucun compte de démonstration n'est créé hors des environnements `local` et `staging`.
- **Médias** : `MEDIA_DISK=s3` et les variables `AWS_*` (Cloudflare R2 ou AWS S3). Le disque d'un conteneur est
  effacé à chaque déploiement : sans stockage objet, les photos et vidéos disparaissent.
  `PRIVATE_DISK=s3_private` + `AWS_PRIVATE_BUCKET` : bucket **distinct et non public** pour les CV des candidats.
- **E-mails** : `MAIL_MAILER=resend` + `RESEND_API_KEY`, ou `smtp` (Brevo, SES, Mailgun…). Sans fournisseur,
  l'inscription fonctionne mais personne ne reçoit son e-mail de vérification.
- **Proxy** : `TRUSTED_PROXIES=*` derrière Coolify (valeur par défaut). Sans cela, l'adresse IP des visiteurs et le
  HTTPS sont mal détectés.
- **Supervision** : `SENTRY_LARAVEL_DSN` pour recevoir les erreurs ; vide = désactivé.
- **Variables réelles** : sur Coolify, saisir les variables dans l'interface (variables d'environnement du conteneur),
  pas dans un fichier `.env` : `php artisan optimize` met la configuration en cache.

### Services externes à créer (Phase 3)

- **CinetPay** (recharge Mobile Money / cartes) : `CINETPAY_API_KEY`, `CINETPAY_SITE_ID`, `CINETPAY_SECRET_KEY`.
  Adresse de notification à déclarer : `https://VOTRE-DOMAINE/webhooks/cinetpay`. Le webhook ne fait jamais confiance
  au contenu reçu : il re-vérifie chaque paiement auprès de CinetPay (`/payment/check`) et contrôle le montant.
  Les retraits sont validés à la main par un administrateur (Admin → Finance) puis payés hors plateforme.
- **LiveKit** (lives avec invités, appels audio/vidéo) : `LIVEKIT_URL` (wss://…), `LIVEKIT_API_KEY`, `LIVEKIT_API_SECRET`.
  Webhook à déclarer côté LiveKit : `https://VOTRE-DOMAINE/webhooks/livekit`. Sans ces variables, lives et appels répondent « indisponible ».
- **Lives « façon TikTok »** (`/live`) : écran vertical plein cadre, cœurs en rafale, cadeaux virtuels payés avec le portefeuille
  (catalogue et prix dans `config/live.php`, 80 % reversés au créateur, niveaux de fan, combos, animations plein écran pour les gros cadeaux),
  objectif de cadeaux, duels entre l'hôte et un invité, message épinglé, mode lent, modérateurs, silence/expulsion, signalement d'un live,
  glisser (ou molette / flèches) pour passer au live suivant, grille de découverte, studio de préparation (aperçu caméra, filtres,
  compte à rebours 3-2-1, objectif, programmation) et bilan de fin. Le temps réel passe par Reverb ; sans Reverb, un instantané est relu toutes les 10 s.
  Les filtres sont appliqués dans un canvas (Chrome, Edge, Firefox ; pas Safari) et la caméra filtrée est publiée à la place de la caméra brute.
  Pas d'enregistrement/replay des lives (il faudrait LiveKit Egress).
- **Échecs** : défis ouverts Lichess, sans clé ni compte.
- **Tâches planifiées ajoutées** : `ads:settle` (toutes les heures), `creator:accrue` (03 h 30), `calls:expire` (chaque minute).

### Appels audio et vidéo

Les boutons d'appel sont dans l'en-tête de chaque conversation : messagerie entre amis
comme discussion avec un vendeur Marketplace, le chemin est le même.

La sonnerie passe par Reverb (événement `CallStarted` sur le canal privé de l'appelé).
Sans Reverb joignable, personne ne recevait l'appel : le navigateur interroge désormais
aussi `GET /calls/pending`, toutes les 4 secondes sans temps réel, toutes les 15 avec.
Mesuré : **22 ms avec Reverb, 1,3 s sans**.

Chez la personne appelée : fenêtre d'appel, sonnerie (préparée au premier clic de la
page, sinon le navigateur bloque le son), vibration, et notification du système quand
l'onglet est en arrière-plan.

Qualité audio : suppression d'écho, réduction de bruit et contrôle de gain sont demandés
au micro lui-même ; la voix est émise en DTX (rien pendant les silences) et en RED
(paquets doublés, pour résister aux pertes). La vidéo est capturée en 540p, qui se
négocie plus vite que du 720p sur un réseau mobile.

Les médias transitent par LiveKit : sans `LIVEKIT_URL`, `LIVEKIT_API_KEY` et
`LIVEKIT_API_SECRET`, lancer un appel répond « Les appels ne sont pas encore disponibles ».
La latence réelle dépend de la distance au serveur LiveKit : choisir la région la plus
proche des utilisateurs est ce qui pèse le plus.

### Vidéo courte sur une annonce Marketplace

Une annonce accepte jusqu'à 10 médias : des photos et **une vidéo**. Quelle que soit la
vidéo envoyée, seules ses **15 premières secondes** sont conservées (réglable par
`LISTING_VIDEO_SECONDS`), converties en MP4 H.264 lisible partout, avec une image
d'aperçu. Le vendeur n'a aucun montage à faire. Taille acceptée à l'envoi :
`LISTING_VIDEO_MAX_MB`, 60 Mo par défaut. Nécessite ffmpeg.

### Partage vers les réseaux sociaux (Facebook, WhatsApp, X, Telegram)

Chaque annonce Marketplace et chaque publication publique dispose de boutons de partage.
Juste après la mise en ligne d'une annonce, le vendeur arrive sur sa fiche avec l'invitation
à la faire connaître.

Les réseaux sociaux ne sont pas connectés au site : ils lisent eux-mêmes la page partagée.
Le lien envoyé pointe donc sur un **aperçu public**, consultable sans compte :

- `/s/annonce/{id}` et son image `/s/annonce/{id}/image.jpg`
- `/s/publication/{id}` et son image `/s/publication/{id}/image.jpg`

Ces pages portent les balises Open Graph et Twitter Card. L'image d'aperçu fait 1200×630,
elle est fabriquée à la demande puis gardée une semaine en cache :

| Contenu | Image affichée chez le destinataire |
|---------|--------------------------------------|
| Annonce Marketplace | **la photo du produit, et elle seule**, recadrée plein cadre |
| Publication avec photo | la photo de la publication |
| Publication sans photo | **la photo de profil de l'auteur**, posée sur un fond flouté |
| Aucune des deux | fond aux couleurs du site avec son icône |

Le message WhatsApp d'une annonce reprend le produit, le prix, le lieu et une invitation à agir.

Seul du contenu déjà public sort du site : une annonce en ligne hors groupe, ou une publication
dont la confidentialité est « tout le monde ». Tout le reste répond 404 aux robots comme aux visiteurs.

### Limitation de débit

Connexion (5 essais/minute par identifiant, 20 par IP), inscription, mot de passe oublié, double authentification,
publications, commentaires, messages, envois de fichiers, signalements, recherche et toutes les opérations du
portefeuille (5/minute et 40/heure : le code PIN n'a que 4 chiffres). Les limites sont définies dans
`app/Providers/AppServiceProvider.php`.

### Installation sur un serveur classique

```bash
cp .env.example .env     # puis remplir les variables ci-dessus
bash scripts/setup.sh    # clé, migrations, seeders
```

---

## 👤 Comptes de démonstration (poste local uniquement)

Créés seulement quand `APP_ENV` vaut `local` ou `staging` (installation XAMPP, voir plus haut).
**Jamais en production.**

| Rôle | Email | Mot de passe |
|------|-------|-------------|
| Super Admin | admin@attasabook.com | Admin@2024! (`local` uniquement) |
| Utilisateur démo | demo@attasabook.com | Demo@2024! |

## Médias, consentement, notifications et intégration continue

- **Images** : toute photo JPEG/PNG/WebP est décodée puis ré-encodée (redressée, réduite, sans EXIF/GPS) avec miniature pour les publications ; les GIF sont conservés tels quels. Réglages : `config/media.php`.
- **Vidéos** (publications et reels) : tâche `ProcessPostVideoJob` sur la file `media` : MP4 H.264/AAC 720 p au plus, démarrage rapide, sans métadonnées, aperçu et durée réels ; la vidéo d'origine reste en place si la conversion échoue. `VIDEO_TRANSCODE=false` désactive.
- **Consentement** : bandeau « Tout accepter / Tout refuser / Personnaliser », journal des choix (`cookie_consents`), ciblage publicitaire (genre, âge, ville) seulement avec accord. Aucun script ni police tiers (polices hébergées).
- **Notifications** : cloche, e-mail (opt-in par catégorie, un par 10 min, lien de désinscription) et push navigateur (`public/sw.js`, VAPID), plus push des nouveaux messages aux membres hors ligne.
- **Applications installables** : PWA (manifeste, service worker avec page hors ligne, invite d'installation), page publique `/installer`, application Android (activité web de confiance) et application de bureau Electron (Windows, macOS, Linux) construites par `.github/workflows/apps.yml` : **mode hors ligne d'1 h** (pages, images, vidéos), tout est expliqué, avec ce qui demande vos comptes (clé Android, certificats de signature), dans [`installers/README.md`](installers/README.md).
- **CI** : `.github/workflows/ci.yml` exécute la suite sur PostgreSQL 16 et MariaDB 10.11, vérifie que `public/build` est à jour et la syntaxe PHP.
