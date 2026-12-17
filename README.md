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

```bash
# Copier .env.example en .env et remplir les variables
cp .env.example .env
bash scripts/setup.sh   # Génère la clé, migre, seede
# OU avec Docker
docker-compose up -d
```

---

## 👤 Comptes par défaut

| Rôle | Email | Mot de passe |
|------|-------|-------------|
| Super Admin | admin@attasabook.com | Admin@2024! |
| Utilisateur démo | demo@attasabook.com | Demo@2024! |
