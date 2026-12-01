# 🚀 Démarrage Attasa Book — Prompt Windsurf Cascade (anti-erreurs)

Copie-colle EXACTEMENT ce prompt dans Cascade. Il est conçu pour qu'un agent
autonome n'improvise rien et ne laisse passer aucune erreur d'affichage.

---

## PROMPT À COLLER

```
Tu es dans le projet Laravel 11 "Attasa Book". XAMPP tourne déjà
(Apache + MySQL actifs, vérifiable sur http://localhost). PHP 8.2+ et
Node.js 18+ sont déjà installés. NE PAS installer PHP, XAMPP, MySQL ou Node.

Exécute CHAQUE étape dans l'ordre, vérifie le résultat avant de passer à la
suivante, et corrige toute erreur toi-même sans t'arrêter pour demander.
Ne saute aucune étape, même si elle te semble redondante.

### ÉTAPE 1 — Environnement
cp .env.xampp .env
Vérifie que le fichier .env existe et contient DB_DATABASE=attasabook.

### ÉTAPE 2 — Base de données
Crée la base si elle n'existe pas :
mysql -u root -e "CREATE DATABASE IF NOT EXISTS attasabook CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"

Importe le schéma complet (97 tables) :
mysql -u root attasabook < database/attasabook_backup.sql

Vérifie que l'import a réussi en comptant les tables (doit afficher ~97) :
mysql -u root attasabook -e "SHOW TABLES;" | wc -l

Si le compte est inférieur à 90, le SQL a échoué en cours de route : relis
les erreurs MySQL affichées, corrige le fichier SQL fautif, et réimporte.

### ÉTAPE 3 — Dépendances PHP
composer install --no-interaction --prefer-dist
Si composer.lock n'existe pas encore, c'est normal, il sera généré.
Si une extension PHP manque (ex: mbstring, gd, fileinfo), installe-la via
le panneau XAMPP (php.ini) puis redémarre Apache avant de continuer.

### ÉTAPE 4 — Clé applicative et stockage
php artisan key:generate
php artisan storage:link
Vérifie que public/storage est bien un lien symbolique vers storage/app/public
(pas un dossier vide) — sinon les images/avatars ne s'afficheront pas.

### ÉTAPE 5 — Migrations restantes (si le SQL n'a pas tout couvert)
php artisan migrate --force
Si "Nothing to migrate", c'est normal : le SQL backup a déjà tout créé.

### ÉTAPE 6 — Seeders (comptes de démo + rôles + settings)
php artisan db:seed --force
Vérifie qu'il existe bien un utilisateur admin après le seed :
mysql -u root attasabook -e "SELECT email FROM users WHERE email='admin@attasabook.com';"

### ÉTAPE 7 — Vider tous les caches AVANT le build
php artisan config:clear
php artisan route:clear
php artisan view:clear
php artisan cache:clear
Cette étape est CRITIQUE : sans elle, Laravel peut servir une config ou des
vues compilées obsolètes même après les étapes suivantes, ce qui cause des
pages blanches ou un CSS qui ne charge pas.

### ÉTAPE 8 — Dépendances et build frontend
npm install
npm run build

Vérifie ensuite que le build a généré les fichiers attendus :
ls public/build/manifest.json
ls public/build/assets/*.css
ls public/build/assets/*.js

Si manifest.json n'existe PAS après npm run build, le build a échoué :
relis la sortie de la commande, corrige l'erreur Vite/Tailwind affichée
(souvent une classe Tailwind invalide ou un import cassé dans app.js),
puis relance npm run build. NE PASSE PAS à l'étape suivante tant que
manifest.json n'existe pas, sinon l'application s'affichera SANS AUCUN
STYLE (HTML brut) — c'est l'erreur d'affichage la plus fréquente.

### ÉTAPE 9 — Permissions (uniquement si erreur 500 liée à storage/)
Sur Windows/XAMPP cette étape est généralement inutile. Sur Mac/Linux :
chmod -R 775 storage bootstrap/cache

### ÉTAPE 10 — Vérification visuelle automatisée
Ouvre http://localhost/attasabook/public dans le navigateur intégré ou via
curl et VÉRIFIE CES 5 POINTS UN PAR UN avant de déclarer le projet prêt :

1. Le code HTTP de la réponse est 200 (pas 500, pas 404) :
   curl -s -o /dev/null -w "%{http_code}" http://localhost/attasabook/public

2. La réponse contient bien la balise <link> vers le CSS compilé (pas de
   chemin cassé /build/assets/app-XXXX.css) :
   curl -s http://localhost/attasabook/public | grep -o 'href="[^"]*\.css"'

3. La réponse contient le script JS compilé :
   curl -s http://localhost/attasabook/public | grep -o 'src="[^"]*\.js"'

4. Aucune trace d'erreur PHP visible dans le HTML (Whoops, Exception,
   "Class not found", "Undefined variable") :
   curl -s http://localhost/attasabook/public | grep -iE "exception|fatal error|undefined variable|class.*not found"
   → Cette commande NE DOIT RIEN retourner. Si elle retourne du texte,
   lis l'erreur exacte, corrige le fichier concerné, vide les caches
   (étape 7) et reteste.

5. Si tout est vert, navigue vers la page de connexion et vérifie
   visuellement que la navbar orange, les polices Inter, et les boutons
   arrondis s'affichent — pas du HTML sans aucun style.

### ÉTAPE 11 — Si tout est vert, connecte-toi
URL    : http://localhost/attasabook/public
Admin  : admin@attasabook.com / Admin@2024!
Démo   : demo@attasabook.com  / Demo@2024!

Si la connexion échoue avec "CSRF token mismatch", vide le cache
navigateur et les cookies du domaine localhost, puis réessaie.

### EN CAS D'ERREUR PERSISTANTE
Si après 2 tentatives une erreur revient, AFFICHE-MOI le message d'erreur
exact (stack trace complète, pas un résumé) avant de continuer à corriger
à l'aveugle. Ne devine jamais une cause sans avoir lu le message d'erreur
complet dans storage/logs/laravel.log :
tail -50 storage/logs/laravel.log
```

---

## Pourquoi ce prompt évite les erreurs d'affichage classiques

| Erreur fréquente | Cause | Parade dans le prompt |
|---|---|---|
| Page blanche / HTML sans style | `npm run build` a échoué silencieusement ou `manifest.json` absent | Étape 8 bloque explicitement la suite tant que le manifest n'existe pas |
| CSS "à moitié" appliqué | Cache de vues Blade compilées (`storage/framework/views`) obsolète | Étape 7 vide tous les caches AVANT le build, pas après |
| Erreur 500 invisible à l'œil | L'agent regarde juste "ça charge" sans lire le code HTTP | Étape 10 vérifie le code HTTP, le CSS, le JS et l'absence d'exception en 4 commandes séparées |
| Avatars / images cassés | `storage:link` non exécuté ou écrasé par un dossier vide | Étape 4 vérifie explicitement que c'est un lien symbolique |
| Connexion admin impossible | Seeders non exécutés ou échoués silencieusement | Étape 6 vérifie en SQL direct que l'admin existe après seed |
| Table SQL manquante en cours d'usage | Import SQL interrompu à mi-chemin sans que l'agent le remarque | Étape 2 compte les tables et fixe un seuil (90) en dessous duquel l'agent doit ré-investiguer |

## Accès rapides
- **URL** : http://localhost/attasabook/public
- **Admin** : admin@attasabook.com / Admin@2024!
- **Démo** : demo@attasabook.com / Demo@2024!
- **Logs** : `storage/logs/laravel.log`
- **phpMyAdmin** : http://localhost/phpmyadmin
