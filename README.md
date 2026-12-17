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
- Les tests utilisent PostgreSQL (`attasabook_test`). Pour MySQL :
  `DB_CONNECTION=mysql php artisan test`.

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

L'application a besoin de **quatre processus** (ou quatre services Coolify, avec la même image) :

| Processus | Commande | Rôle |
|-----------|----------|------|
| Web | PHP-FPM + Nginx (ou `php artisan serve`) | Les pages du site. Santé : `GET /up` |
| Temps réel | `php artisan reverb:start --host=0.0.0.0 --port=8080` | Messagerie instantanée, lives, appels |
| File d'attente | `php artisan queue:work redis --sleep=3 --tries=3 --max-time=3600` | E-mails, notifications, rappels |
| Planificateur | `php artisan schedule:work` | Stories expirées, messages éphémères, anniversaires, rappels d'événements, entretien |

Sans le planificateur et le worker, les tâches planifiées ne s'exécutent pas et les e-mails ne partent pas.

À chaque déploiement : `php artisan migrate --force` puis `php artisan optimize`.
Le premier déploiement lance aussi `php artisan db:seed --force` (rôles, réglages, super administrateur).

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
- **Échecs** : défis ouverts Lichess, sans clé ni compte.
- **Tâches planifiées ajoutées** : `ads:settle` (toutes les heures), `creator:accrue` (03 h 30), `calls:expire` (chaque minute).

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
