# 🌍 Attasa Book — Réseau Social Complet

> Réseau social ultra-moderne Laravel 11 · Bilingue FR/EN · Dual-thème · 26 modules

---

## 🚀 Démarrage rapide avec XAMPP

### Prérequis
- XAMPP avec PHP 8.2+ et MySQL
- Node.js 20+ et npm
- Composer

### Installation

```bash
# 1. Copier le dossier dans htdocs
cp -r attasabook/ /xampp/htdocs/attasabook/
cd /xampp/htdocs/attasabook/

# 2. Copier le .env XAMPP
cp .env.xampp .env

# 3. Générer la clé
php artisan key:generate

# 4. Installer les dépendances PHP
composer install

# 5. Installer les dépendances JS et compiler
npm install
npm run build

# 6. Créer le lien de stockage
php artisan storage:link

# 7. Créer la DB dans phpMyAdmin
# → Ouvrir http://localhost/phpmyadmin
# → Créer une base "attasabook" (utf8mb4_unicode_ci)

# 8. Importer le SQL de base OU lancer les migrations
php artisan migrate --seed
# OU importer database/attasabook_backup.sql dans phpMyAdmin

# 9. Lancer le serveur Laravel (optionnel — ou utiliser XAMPP Apache)
php artisan serve
```

### Accès
- **Application** : http://localhost:8000 (ou http://localhost/attasabook/public)
- **Admin** : admin@attasabook.com / Admin@2024!
- **Demo** : demo@attasabook.com / Demo@2024!

### Comptes de démonstration (après seeding)
10 profils africains avec publications, amis, pages, groupes et événements.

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
