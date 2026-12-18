# 🚀 Installation Attasa Book sur XAMPP (Windows/Mac)

## Prérequis
- XAMPP avec PHP 8.3+ et MySQL 8.0+
- Node.js 20+ + npm
- Composer 2+

---

## Étape 1 — Placer le projet

```
C:\xampp\htdocs\attasabook\
```

---

## Étape 2 — Configurer l'environnement

```bash
# Dans le dossier du projet :
cp .env.xampp .env
```

Ouvrir phpMyAdmin → Créer la base `attasabook` (charset : utf8mb4_unicode_ci)

---

## Étape 3 — Créer la base de données

Dans phpMyAdmin, créez une base vide `attasabook` (interclassement `utf8mb4_unicode_ci`).
Ne rien importer : les tables sont créées à l'étape suivante par `php artisan migrate --seed`,
qui est la seule source de vérité du schéma.

---

## Étape 4 — Installer les dépendances

```bash
cd C:\xampp\htdocs\attasabook

# PHP
composer install

# Générer la clé Laravel
php artisan key:generate

# Lien stockage
php artisan storage:link

# Node.js / assets
npm install
npm run build
```

---

## Étape 5 — Accéder au projet

Ouvrir : **http://localhost/attasabook/public**

Comptes par défaut :
| Rôle | Email | Mot de passe |
|------|-------|--------------|
| Super Admin | admin@attasabook.com | Admin@2024! |
| Utilisateur démo | demo@attasabook.com | Demo@2024! |

---

## Étape 6 — Développement en temps réel (optionnel)

```bash
# Terminal 1 — Assets
npm run dev

# Terminal 2 — Serveur (alternative à XAMPP)
php artisan serve
```

---

## Problèmes courants

**Erreur 500 ?**
```bash
php artisan config:clear
php artisan cache:clear
chmod -R 775 storage bootstrap/cache
```

**Assets non chargés ?**
```bash
npm run build
php artisan storage:link
```

**Base vide ?**
```bash
php artisan migrate --seed
```

**Queue / Jobs (sans Redis) ?**
Le `.env.xampp` utilise `QUEUE_CONNECTION=sync` — les jobs s'exécutent immédiatement, pas besoin de `queue:work`.

**WebSocket (Reverb) ?**
Sur XAMPP local, `BROADCAST_CONNECTION=log` — les notifications temps réel sont désactivées mais toutes les autres fonctionnalités marchent.
