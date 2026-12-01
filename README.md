# 🌍 Attasa Book — Réseau Social Complet

> Réseau social ultra-moderne Laravel 11 · Bilingue FR/EN · Dual-thème · 26 modules

---

## 🚀 Démarrage rapide sous Windows (XAMPP)

### Prérequis
- **XAMPP avec PHP 8.2 ou plus** (Laravel 11 refuse PHP 8.0/8.1)
- **Composer** : https://getcomposer.org/Composer-Setup.exe
- **Node.js LTS** : https://nodejs.org
- Dans le panneau XAMPP : **MySQL démarré** (bouton *Start*). Apache n'est pas nécessaire.

### Installation (une seule fois)
Double-cliquez sur **`install-windows.bat`**. Le script vérifie PHP, les extensions,
Composer, Node et MySQL, crée la base `attasabook`, installe tout et charge les
données de démonstration. S'il s'arrête, il indique exactement quoi corriger.

### Lancement (à chaque fois)
Double-cliquez sur **`start-windows.bat`** puis ouvrez **http://127.0.0.1:8000**.
⚠️ Laissez la fenêtre noire ouverte : la fermer arrête le site.

> N'utilisez pas les commandes Linux (`cp`, `&&`) dans l'invite Windows : elles échouent
> sans lancer le serveur, d'où une page « site inaccessible ».
> Utilisez `php artisan migrate --seed`, pas l'import de `database/attasabook_backup.sql`.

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
