# Journal de passation — à lire en premier

> **Règle** : chaque session (quel que soit le compte) ajoute une entrée en HAUT de « Journal » avant de terminer,
> et vérifie que ce qui est écrit est bien poussé sur `master` ET déployé en production.
> Le propriétaire veut que rien ne soit livré à moitié : si une étape dépend de lui (clés, comptes), le code est
> livré complet et l'entrée dit précisément ce qui reste.

## Comment ça marche (état permanent)

- **Dépôt** : `Gandji1/ATTASSA`, branche **`master`** (la production la suit). Plusieurs comptes Claude y poussent :
  toujours `git fetch` et lire `git log origin/master` avant de commencer et avant de pousser.
- **Pile** : Laravel 12 / PHP 8.3, Blade + Alpine + Tailwind, Vite, Reverb, Spatie permission, PostgreSQL (MariaDB aussi
  testée en CI : utiliser `App\Support\Sql` pour le SQL spécifique).
- **Production** : Coolify `https://coolify.artbenshow.com` (jeton injecté par le proxy du bac à sable, `curl` simple).
  Applications : `attasa-web` kpgr0k6yfnsvq9b3k4pngzxz (lance les migrations au démarrage), `attasa-reverb`
  7inypn18kh8c8upze9aeqokv, `attasa-queue` pknopxwy3wtdx2uuxcafpivh, `attasa-scheduler` lfiu8n5gqiagcsjrxfopxgjh.
  Site : https://attasa.169.58.169.169.sslip.io (non joignable depuis le bac à sable).
- **Déployer** : `git push origin master`, puis `POST /api/v1/deploy?uuid=<uuid>&force=false` pour web, queue, scheduler ;
  suivre `GET /api/v1/deployments/<deployment_uuid>` jusqu'à `finished` ; vérifier `GET /api/v1/applications/<uuid>`
  = `running:healthy` et les journaux (`/logs?lines=80`). Le premier build après un changement est long (~12 min) :
  ne pas relancer un déploiement `in_progress`.
- **Assets** : `public/build` est commité exprès. Après tout changement de JS/CSS/classes Blade : `npm run build`
  puis commiter `public/build` (la CI vérifie).
- **Tests** : PHPUnit sur PostgreSQL (`php vendor/bin/phpunit`), ~715 tests ; `RoutesProtegeesTest` liste les seules routes
  publiques autorisées (ajouter ici toute nouvelle route ouverte aux visiteurs) ; `SmokeTest` ; `VisiteursTest`.
- **Pièges** : Alpine + objets LiveKit → `window.noReactive` ; `{{ '@'.$x }}` dans Blade ; pas de Redis dans les migrations ;
  `assertSee(..., false)` pour les apostrophes ; GitHub GraphQL bloqué (utiliser `gh api repos/Gandji1/ATTASSA/...`).
- **Ne jamais** écrire de secret dans le dépôt ou le chat.

## À faire par le propriétaire (le code est prêt)

Clés CinetPay (`CINETPAY_API_KEY`, `CINETPAY_SITE_ID`, `CINETPAY_SECRET_KEY`), fournisseur SMTP, clés Google/Apple,
DNS `attasa.artbenshow.com`, release GitHub v1.0.0 + secrets de signature Android, décision d'arrêt de Neon,
vérifier la première sauvegarde nocturne `db:backup`.

## Journal (le plus récent en premier)

### 2026-12-20 (soir) — Profils et vidéos ouverts aux visiteurs (session Sonnet)
- Fait : `/{identifier}` (profil) est ouvert aux visiteurs (`VisiteurController::profile`) : carte de visite + publications
  publiques ; profil « amis/privé » = carte seule, sans bio ni publications. `/videos` = vidéos publiques (équivalent visiteur
  de Reels/Watch). Boutons Ajouter/Message/Suivre ouvrent l'invitation à se connecter. Défilement infini factorisé dans
  `visiteur/_defilement.blade.php` (paramètres `user=` et `videos=1` de `/decouvrir/plus`).
- Ajouté : `CLAUDE.md` + ce journal. Tests : 720 OK.
- **Reste / par où commencer** : lives visibles sans compte (`/lives` est derrière `auth`) ; `/hashtag/{name}` et pages
  (`/pages/{slug}`) pour visiteurs ; page de détail d'annonce `/marketplace/{id}` pour visiteurs (aujourd'hui : aperçu
  `/s/annonce/{id}`) ; idées : vendeur vérifié, parrainage, mode économie de données, SEO par profil (sitemap).

### 2026-12-20 — Visiteurs sans compte, favoris, émotions (session Sonnet)
- Fait et déployé (4f932b1) : accueil ouvert aux visiteurs (`VisiteurController`, `/`, `/recherche`, `/annonces`),
  contenu **public uniquement** (`Post::publicToAll()`), invitation à se connecter à toute action
  (`$store.login`, `partials/login-modal`, paramètre `?next=` sécurisé), publications publiques par défaut (migration),
  bouton ⭐ Favori + page « Mes favoris », émotions déployées au toucher (mobile), recherche en tête du fil,
  filtres Marketplace repliés, `sitemap.xml` + `robots.txt`.
- Repris du compte « Aben » (Claude Opus) après relecture : partage Facebook/WhatsApp (`ShareController`, `/s/...`),
  CI portable (`app/Support/Sql.php`), appels qui sonnent, vidéo courte sur annonces. Tout conservé.
- La production suit désormais `master` (elle suivait `claude/phase1-postgres`).
- **Reste / idée de suite** : voir l'entrée suivante si présente ; sinon : lives visibles sans compte, étiquettes de
  vendeur vérifié, parrainage/invitations, mode économie de données.
