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
- **Tests** : PHPUnit sur PostgreSQL (`php vendor/bin/phpunit`), ~991 tests ; `RoutesProtegeesTest` liste les seules routes
  publiques autorisées (ajouter ici toute nouvelle route ouverte aux visiteurs) ; `SmokeTest` ; `VisiteursTest`.
- **Pièges** : Alpine + objets LiveKit → `window.noReactive` ; `{{ '@'.$x }}` dans Blade ; pas de Redis dans les migrations ;
  `assertSee(..., false)` pour les apostrophes ; GitHub GraphQL bloqué (utiliser `gh api repos/Gandji1/ATTASSA/...`).
- **Ne jamais** écrire de secret dans le dépôt ou le chat.

## À faire par le propriétaire (le code est prêt)

**Clés des prestataires de paiement (FedaPay en premier, puis CinetPay, PayDunya, KKiaPay) : à saisir dans Administration → Passerelles de paiement
(`docs/PASSERELLES.md`) ; solde du prestataire approvisionné pour les retraits automatiques (sans cela les retraits restent payés à la main)**, fournisseur SMTP, clés Google/Apple,
DNS `attasa.artbenshow.com`, release GitHub v1.0.0 + secrets de signature Android, décision d'arrêt de Neon,
vérifier la première sauvegarde nocturne `db:backup`.

## Journal (le plus récent en premier)

### 2027-01-02 — Lives : partage d'écran et diffusion de liens ; application Android réparée

**Demande** : montrer son écran dans un live, sur téléphone Android et sur ordinateur (on choisit l'application, on l'ouvre,
avec ou sans le son) ; coller un lien (YouTube, Facebook et toute autre plateforme) et le voir dans le live.

**Fait**
- **Application Android réparée** : les APK 27 à 29 plantaient à chaque ouverture (`androidbrowserhelper` 2.6.0 exige
  `androidx.browser` 1.9, figé en 1.8.0). Revenu en 2.5.0. Nouvel APK 1.2.0 (versionCode 30, même clé). Qui a une
  ancienne version doit retélécharger l'APK depuis `/installer` et l'installer par-dessus (la bannière de mise à jour ne
  peut pas s'afficher dans une application qui ne s'ouvre pas). Rien à désinstaller.
- **Lien diffusé** : YouTube, Facebook, TikTok, Vimeo, fichiers vidéo / audio / HLS, images, pages ; un site qui refuse
  l'intégration est montré en carte avec un bouton d'ouverture. L'animateur lance, met en pause, avance, retire ; les
  spectateurs suivent ; la rediffusion liste les liens. (`app/Services/Live/LienDiffuse.php`, `resources/js/live-lien.js`,
  migration `lives.lien` / `lives.liens`.)
- **Écran, ordinateur** : navigateur (`resources/js/live-ecran.js`) et application de bureau 1.1.0 (choix de la fenêtre).
  Le son d'une application entière n'existe que sous Windows ; ailleurs, un onglet du navigateur.
- **Écran, Android** : la page donne à l'application un code à usage unique (`attasa://ecran`), échangé sur
  `/ecran-android/echange` contre un jeton qui ne peut qu'émettre (identité `u{id}:screen`). Code natif `Ecran*.kt`.
- Limites : pas de partage d'écran sur iPhone ; les applications protégées (banque, films) restent noires ;
  l'écran d'un téléphone n'entre pas dans la rediffusion.
- **Déployé** le 2027-01-02 : commit `56772ec` sur web, queue et scheduler (tous `running:healthy`, migration passée,
  CI GitHub verte). Le site lui-même n'est pas joignable depuis le bac à sable : à regarder sur un vrai appareil.
- **Release de bureau** : l'application 1.1.0 n'est proposée qu'après une release GitHub `v1.1.0` (à créer par le
  propriétaire).

**Pour construire l'APK** : `ANDROID_KEYSTORE_*`, `-PSITE_URL=… -PVERSION_CODE=… assembleRelease lintRelease`. Une
dépendance (`com.github.davidliu:audioswitch`) ne vient que de JitPack.

**Vérifié** : 1159 tests PHP ; navigateur (ordinateur, liens) ; Android 14 émulé (ouverture de l'application, écran reçu par
un spectateur, page rouverte, arrêt depuis la page). Le son d'une autre application n'a pas été entendu sur l'émulateur.

**Reste** : essai sur un vrai téléphone par le propriétaire (surtout le son de l'application partagée) ; application de bureau 1.1.0 à publier (créer la release
GitHub `v1.1.0`, le workflow « Applications » la construit).

### 2026-12-31 (6) — La dotation s'affiche à part de l'argent, partout

**Demande du propriétaire** : la dotation totalement séparée ; « on doit voir dotation », dans les menus et les comptes, pour les nouveaux comme pour les anciens ; un cadeau payé avec la dotation arrive comme dotation.

**Fait** (affichage seulement : le calcul du registre était déjà séparé, rien n'y change) :
- « Ma dotation » : page `/wallet/dotation` (montant, seuils et progression, mouvements de dotation seuls), entrée de menu avec le montant (menu mobile, barre latérale, menu du profil), carte sur l'accueil.
- Attasa Pay : deux cases « Mon argent » et « Ma dotation », plus de total ; les lignes d'historique qui touchent la dotation portent « 🎁 Dotation » ou « Cadeau de dotation ».
- Feuille des cadeaux du live, studio créateur, pages publicité, achat Marketplace : les deux sommes à part. Notifications de cadeau / pourboire / étoiles : « provient d'une dotation ».
- Administration (finances, comptabilité, fiche membre, export CSV) : argent des membres d'un côté, dotation de l'autre. Le contrôle d'intégrité reste sur le total.
- `Wallet::partArgent()` / `partDotation()` : à utiliser pour tout nouvel affichage d'un solde. Le catalogue d'autocollants et les réponses JSON des pourboires / étoiles / virements renvoient encore le total (non affiché comme solde à part).

### 2026-12-31 (5) — Dotation versée aux membres déjà inscrits

**Demande** : appliquer la dotation de bienvenue à tous les membres actuels.

**Fait**
- `Dotation::rattraper()` + migration `2027_02_24_090000_dotation_aux_membres_deja_inscrits` : versement unique, au montant
  réglé, à chaque membre ni banni ni désactivé qui ne l'avait pas. Mêmes règles que pour les nouveaux (non retirable avant
  les seuils créateur). Bilan dans les journaux du web au démarrage : ligne `[dotation]`.
- La notification ne dit plus « Bienvenue ! ».

### 2026-12-31 (4) — Lives : son après la montée sur scène, interface de l'invité, cadeaux

**Demande** : ceux qui rejoignent un live n'entendent plus rien ; leur écran est difficile à manier ; des personnes présentes
sont introuvables au moment de leur offrir un cadeau.

**Fait** (commit `6054da6`)
- Montée sur scène **sans reconnexion** : `acceptGuest` / `answerRequest` appellent `setPublishSources`, le navigateur attend
  `participantPermissionsChanged` (4 s, sinon il se reconnecte comme avant). Après l'ouverture du micro les sons sont
  relancés (`relancerSon`), surveillés toutes les 3 s (`veillerSon`), et le bouton « Son » les relance à la main.
- Invité : barre `.lv-guestbar` (micro, caméra, retourner, son, descendre), un seul bouton « rejoindre », pas de glissement
  vers un autre live sur scène, confirmations avant de descendre ou de fermer. Dans un live, les messages sont en haut.
- Présence (cause prouvée) : `participant_left` d'une ancienne connexion fermait la ligne `live_viewers` d'une personne
  encore là. Il est ignoré si elle est dans la salle ; `participant_joined`, `snapshot?present=1` et `audience` (qui compare
  avec la salle) la remettent. Recherche par nom, bouton cadeau dans la liste des spectateurs et dans le menu d'un cadre.

**Non vérifié** : le silence n'a pas pu être reproduit ici (Chromium de bureau seulement ; les journaux montrent des
Android). La coupure de la connexion est supprimée et le son est relancé, mais **il faut un essai sur de vrais téléphones**.
Si le silence persiste : noter le modèle du téléphone, si « Son » ou des écouteurs le rétablissent, et regarder
`echoCancellation` / le mode « appel » d'Android (`live-sound.js`, `micCapture`).

### 2026-12-31 (3) — Dotation de bienvenue

**Demande** : chaque nouvel inscrit reçoit 500 F, utilisables sur Attasa mais non retirables ; montant réglable (ou 0)
depuis un menu à part, hors Finances. Précisions du propriétaire : offerte en cadeau, elle reste bloquée jusqu'aux seuils
créateur de celui qui la détient ; elle ne doit **pas** servir à acheter sur le Marketplace (faux comptes).

**Fait** (commit `517d9cd`)
- Administration → **Dotation de bienvenue** (`Admin/DotationController`, réglage `welcome_bonus_amount`, défaut 500).
  Versée aux deux inscriptions (formulaire et réseau social), une fois par membre (`welcome_bonuses`). Les membres déjà
  inscrits ne reçoivent rien.
- Deux poches dans un seul solde : `wallets.dotation_balance`, `wallet_transactions.dotation_amount`. La dotation est
  dépensée en premier.
- Autorisé : cadeaux, pourboires, étoiles (la part reste de la dotation chez le destinataire), stickers, boost, publicité.
  Refusé tant que les seuils ne sont pas atteints : retrait, envoi d'argent, Marketplace, billets, abonnements de pages.
- Seuils = ceux des gains d'abonnés (`monetization.creator.follower_min` et `follower_min_minutes`), réglés dans Finances.
- Comptabilité : source `dotation` classée en dépense. Suppression de compte : la dotation restante est reprise.

**Règle pour tout nouveau paiement** : s'il paie un autre membre pour une vente, débiter avec
`sansDotation: app(Dotation::class)->bloquee($membre) > 0` ; un remboursement doit rendre `dotationDepensee($reference)`.

**À savoir** (dit au propriétaire) : un membre déjà au-dessus des seuils pourrait créer de faux comptes pour s'offrir leur
dotation puis la retirer (inscription sans vérification du numéro, limitée à 10 par heure et par adresse). Parade
actuelle : baisser le montant ou le mettre à 0.

**Déployé** : web, queue, scheduler sur `517d9cd` (migration passée, services `running:healthy`) ; CI verte sur `4751f60`
(même code). Non essayé sur un vrai téléphone ni sur le site en ligne (inaccessible depuis l'environnement de travail).

### 2026-12-31 (2) — Stickers et GIF (messages, commentaires, réponses), couleurs des bulles, champ toujours visible

**Demande** : couleurs distinctes entre envoyé et reçu ; stickers, emojis et GIF partout (acheter, garder, réutiliser,
comme WhatsApp) ; ne plus avoir à tirer l'écran pour trouver l'icône d'envoi.

**Fait**
- Panneau unique « Emojis, stickers, GIF » (`resources/js/expressions.js`, `partials/expressions`) : messagerie,
  commentaires, réponses. Favoris, récents, « Les miens » (image du téléphone), « Garder ce sticker » sur un message reçu.
- Images originales dans `public/expressions` (34 stickers, 12 GIF). Le dossier ne doit pas s'appeler `public/stickers` :
  il masquerait la route `/stickers`.
- Packs : « Fête » et « Amour » à 100 F, les autres offerts. Achat unique avec le portefeuille, recette
  `autocollants` dans les comptes de la plateforme. Administration → **Stickers et GIF** : prix, packs, images.
- Messagerie aux **couleurs de WhatsApp** (demande expresse du propriétaire, qui a refusé les bulles orange foncé) :
  envoyées `#d9fdd3` / reçues blanc (sombre : `#005c4b` / `#202c33`), appels et envoi en vert, rouge réservé à l'appel
  manqué. Variables en tête du bloc `.wa` de `app.css` ; l'orange reste la couleur du reste de l'application.
- Petit écran : hauteur du champ et du panneau calculée sur l'écran réel (`--ecran`, `clavier.js`) ; les invitations
  (installation, notifications, économie de données) ne se posent plus sur le champ d'une discussion.
- Hors connexion : stickers déjà vus proposés, envoi en attente comme un message.

**Vérifié** : PHPUnit complet (1147 tests), navigateur en 320 à 412 px (clavier simulé) et paysage, envoi sans réseau.
**Déployé** : `4243abd` puis `941163a` (couleurs) sur web, queue et scheduler (`running:healthy` le 2026-12-31, CI verte,
migration passée).
**Reste** : essai sur un vrai téléphone. Ensuite : dotation de 500 F aux nouveaux inscrits — **plan à faire valider
par le propriétaire avant tout code** (demande du 2026-12-31).

### 2026-12-31 — Plateforme en direct, hors connexion (messages, images et vidéos vues), ouverture plus rapide

**Demande** : tout doit s'actualiser sans tirer l'écran ; envoyer des messages sans connexion ; revoir hors ligne ce qui a
déjà été vu ; un site plus léger (« je touche, ça s'ouvre »).

**Lenteur — cause trouvée** : à l'affichage, les miniatures manquantes interrogeaient le stockage distant (Neon), 0,3 à
0,6 s par image. `media_apercu` ne l'interroge plus ; `/apercu/…` rapatrie la miniature sur le serveur.

**Fait**
- En direct (`direct.js`, `Services/Direct/CompteursDirects`, évènement `PostUpdated`) : j'aime, commentaires, partages,
  vues ; stories, lives, notifications, amis (zones `data-direct`). Sondage de secours si le temps réel est coupé.
- Hors connexion (`public/sw.js` v8) : images gardées au passage ; vidéos et audios gardés par morceaux de 512 Ko pendant
  la lecture (rien n'est téléchargé deux fois) ; discussions lisibles, les 10 dernières préparées sans les marquer lues.
- Messages écrits sans réseau (`public/file-messages.js`, IndexedDB, partagé avec le service worker) : envoi au retour du
  réseau depuis n'importe quelle page, et application fermée là où « Background Sync » existe (pas sur iPhone).
- La préparation hors ligne visait `/lives` (404) au lieu de `/live`.

**Pièges** : le serveur PHP de développement ignore les demandes partielles (Range) — tester la vidéo hors ligne derrière
nginx. Toute page préparée d'avance envoie `X-Attasa-Prefetch` : elle ne doit rien marquer comme lu.

**Déployé** : commit `99ae623` sur web, queue et scheduler (`running:healthy` le 2026-12-31). La construction a pris
environ 30 min (cache Docker vide, PHP recompilé). La CI GitHub a signalé un échec : `InstallationApplicationTest` exige
la ligne exacte `k.startsWith('attasa-v') && k !== STATIC` dans `public/sw.js` (protection des applications installées) ;
la variable avait été renommée. Corrigé dans le commit suivant, sans changement de comportement : il partira en
production avec la prochaine livraison.

**Reste** : essai sur un vrai téléphone (mode avion).

### 2026-12-30 (8) — Guide de présentation en PDF (aucun changement de l'application)

- Remis au propriétaire : un guide PDF en français (fonctions, mode d'emploi, scripts vidéo, captures faites sur une base
  de démonstration avec des dessins originaux). Le document n'est **pas** dans le dépôt ; rien à déployer.
- En vérifiant le code : l'inscription demande le **numéro de téléphone**, pas d'adresse e-mail.
- Reste : avant de promouvoir recharge et retrait, faire un petit essai réel (clés dans Administration → Passerelles de
  paiement). Confirmer sur un vrai téléphone que l'image du Studio s'affiche en live (voir l'entrée 7).

### 2026-12-30 (7) — Lives : image noire après le choix d'un fichier dans le Studio (corrigé)

**Signalé** : en chargeant une photo ou une vidéo, écran noir chez l'animateur, seul le son passe ; rallumer la caméra ne change rien.

**Cause** (reproduite en imitant un Android) : après 5 s en arrière-plan sur téléphone, `livekit-client` met
`enabled=false` sur la piste « caméra » et ne la rétablit pas quand elle vient d'un canvas. Le sélecteur de fichiers
suffit. Touchait aussi les invités, et quiconque changeait d'application pendant un live.

**Fait** : `keepAlight()` (`live-camera.js`) sur la piste publiée ; la vidéo cachée de la caméra est relancée au retour.
Pendant l'absence, les spectateurs voient maintenant une image figée ou saccadée au lieu du noir.

**À savoir pour les essais** : un navigateur d'ordinateur ne montre pas ce défaut. Imiter un téléphone (agent Android,
`isMobile`) et simuler `visibilitychange` (page cachée plus de 5 s) avant de charger un fichier.

**Déployé** : commit `74ed546` sur web, queue, scheduler (running:healthy, CI verte). 1 145 essais, 1 ignoré.

**Vérifié ensuite** (Android imité, personne à l'image) : devant photo et vidéo, photo seule, moi en petit, musique
en plus, caméra fermée par le téléphone puis rouverte, spectateur arrivé après, invité revenu d'une absence. Rien à corriger.

**Reste** : essai sur un vrai téléphone.

### 2026-12-30 (6) — Lives fluides avec arrière-plan, reprise des coupures ; Studio créateur complet

**Constat de départ** (demande : « images fluides, sons clairs, arrière-plan, live très fluide » ; « le studio de créateur
n'a pas l'air implémenté »)
- Arrière-plan derrière soi : 14 images/s au lieu de 30. Cause : le découpage bloquait le navigateur ~50 ms par masque.
- Live n° 32 : un invité (Chrome 119) coupé 45 s puis ~1 min 30. **Cause non prouvée**, non reproduite avec Chrome 119.

**Fait — lives**
- Découpage sur un fil à part : `public/detourage/v2/` (MediaPipe Tasks 1.5.0, `fil.js` est à nous), ~4 Mo compressés,
  chargés seulement par l'animateur qui met un arrière-plan. L'ancien moteur reste en secours (navigateur sans
  OffscreenCanvas, ou échec). Mesuré en laboratoire : 30 images/s avec photo, 29 avec vidéo ; processeur ralenti ×4 :
  12–14 au lieu de 6.
- `live-link.js` `watchReception` : invité ou spectateur connecté qui ne reçoit plus un octet → reconnexion
  (12 s, puis 45 s, puis 2 min, puis on arrête). Jamais l'animateur. Reprise après coupure : 8 s au plus entre essais.
- `POST /live/{live}/incident` : chaque coupure subie laisse une ligne `[live] coupure|fige live= membre= motif= duree=
  navigateur=` dans les journaux de `attasa-web`. **Les lire après un live signalé comme mauvais.**
- « X a rejoint » non répété à la reconnexion ; bouton Studio visible même avec des invités.

**Fait — Studio créateur** (`/creator`, affichage seulement, aucun mouvement d'argent modifié)
- Ouvert à tous : audience, **argent reçu net** (lu sur le portefeuille : références `BADGE|TIP|STAR-…-CR`), derniers
  versements, liste des vidéos et audios avec leurs chiffres, avancement vers les critères, statut en français.
- Avant : cadeaux/pourboires/étoiles affichés bruts, « Vues (30j) » = total depuis toujours. Corrigé.
- Ajout de `lang/*/pagination.php` (les boutons de page affichaient « pagination.next » partout).

- **Déployé** : commits `0b993bf` et `8fe1a6b` sur web, queue, scheduler (running:healthy, CI verte). 1 145 essais, 1 ignoré.

**Reste**
- Essai des lives sur de vrais téléphones (arrière-plan, son du studio chez l'animateur, iPhone et Android).
- Pas de relais TURN et serveur loin des utilisateurs (125–300 ms) : dépense à décider par le propriétaire.

### 2026-12-30 (5) — Réglage des gains d'abonnés dans Paramètres ; profil en petits cadres

**Fait**
- Administration → Paramètres → **Programme créateur** : gain par abonné, abonnés requis, visionnage éligible requis,
  gain pour 1 000 vues. Ce sont les mêmes valeurs que dans Finances, enregistrées une seule fois (`SiteConfig::SHARED`
  → `FinanceRates`). Migration `2026_12_30_000002` : reporte dans Finances un ancien `creator_rate` saisi dans Paramètres.
- Profil du titulaire : compteurs en cadres, carte « Mes revenus d'abonnés » (**non actif** = virtuel à valider,
  **actif** = versé), conditions avec barres, visionnage total, puis carte « Mes statistiques ». Cadres partagés avec
  l'espace créateur : `resources/views/creator/_tuiles_abonnes.blade.php`.
- **Déployé** : commit `295732d` sur web, queue, scheduler (running:healthy, CI verte, migration appliquée).
  1 143 essais, 1 ignoré.

**Reste**
- Essai des lives sur un vrai téléphone (retour du son chez l'animateur, iPhone et Android).

## 2026-12-30 (4) — Gains d'abonnés virtuels puis validés ; lives : fond visible caméra coupée, retour son de l'animateur

**Rémunération par abonné** (demande du propriétaire) :
- Tout membre voit, sur `/creator` et sur son profil, ce que ses abonnés lui rapportent en **virtuel** (hors portefeuille,
  donc ni retirable ni utilisable en cadeaux), et le **visionnage total** à côté du **visionnage éligible** (membres
  inscrits, abonnés ou non, hors lui-même). Aucune inscription au programme créateur requise pour cette part.
- À 1 000 abonnés ET 4 000 minutes éligibles, il demande le versement ; l'administration valide ou refuse dans
  Finances → « Gains d'abonnés à valider » (`FollowerPayoutService`, table `follower_payout_requests`). Le versement
  automatique de nuit des abonnés est supprimé ; les abonnés déjà payés ne le sont pas de nouveau.
- 2 XOF par abonné : la migration `2026_12_30_000001` écrit 2 / 1 000 / 4 000 dans le réglage `finance.rates`
  (modifiable dans Administration → Finances).
- **Inchangé** : paiement des vues (100 XOF les 1 000, programme créateur, automatique). Pas de plafond mensuel
  (aucun montant donné) : la validation par l'administration sert de garde-fou.

**Lives** :
- Caméra coupée (ou absente/refusée), la photo ou la vidéo du studio continue d'être envoyée, sans la personne
  (`FilteredCamera.noPerson` / `startBlank`) ; avant, l'image devenait noire.
- L'arrière-plan n'a plus jamais de son (bouton retiré pour lui) ; « Jouer un son ou une vidéo » montre et fait entendre.
- Retour son de l'animateur : lecteur `<audio>` (même chemin que les voix des invités) au lieu de la sortie directe
  Web Audio, souvent muette sur téléphone.
- Essais au navigateur avec LiveKit local (hôte + spectateur, avec et sans caméra). **À vérifier sur un vrai téléphone**,
  surtout que l'animateur entend bien sa musique (iPhone et Android) : le navigateur d'essai ne reproduit pas ce défaut.
- **Déployé** : commit `d4b2514` sur web, queue, scheduler (running:healthy, CI verte, migration `2026_12_30_000001`
  appliquée). 1 142 essais, 1 ignoré.

### 2026-12-30 (3) — Bandes du téléphone neutres, orange plus jamais figé

Demande du propriétaire : la couleur de l'en-tête ne doit pas couvrir la bande de l'heure, ni le bas ; haut et bas
identiques (blanc en clair, noir en sombre) ; l'orange ne doit pas rester quand on a choisi une autre couleur.
- `meta theme-color` neutre (serveur, `app.js`, `partials/theme-precoce` pour les pages sans compte), manifeste blanc.
  Sur un site vérifié, la couleur de la page l'emporte sur celle de l'application Android : pas de nouvel APK nécessaire.
- Variables `--c-bar`, `--c-grad-a/b`, `--c-primary-rgb` par thème ; bandes CSS si la page passe sous les barres
  (`env(safe-area-inset-*)`). Thèmes sombres : `--c-primary-l/xl` définis (les annonces gardaient un fond orangé).
- L'orange reste là où c'est un code couleur (catégorie Marketplace, courbes, camps d'un match, avatars) et sur le logo.
- Sources Android à jour (barre blanche) : prise en compte à la prochaine version de l'application ; d'ici là l'écran de
  démarrage garde la bande orange une seconde.
- À vérifier sur un vrai téléphone, surtout en thème sombre avec la barre à trois boutons (sa couleur vient de
  l'application installée, blanche).
- **Déployé** : commit `31bd169` sur web, queue, scheduler (running:healthy, CI verte). 1 142 essais, 1 ignoré.
  L'application Android compile et passe `lintDebug` avec les nouveaux styles (non publiée).
- La proposition de rémunération faite ensuite a été acceptée et appliquée : entrée ci-dessus.

### 2026-12-30 (2) — Bienvenue, meilleur membre de la semaine, message à tous, export Excel / PDF

Demandes du propriétaire : message automatique aux nouveaux inscrits ; meilleur membre publié par le système chaque
mercredi pendant 6 heures ; liste des membres plus lisible (une ligne par membre), téléchargeable en Excel et PDF ;
message à tous les membres avec leur nom. Les annonces écrites à la main ne changent pas.
- Bienvenue (`app/Services/Bienvenue.php`) : message privé envoyé par le premier super-administrateur ; la discussion
  reste hors de sa liste tant que le membre n'a pas répondu. Texte modifiable dans Administration → Paramètres.
- Meilleur membre (`app/Services/MeilleurMembre.php`, commande `membres:meilleur` toutes les 15 min) : moyenne des vues,
  minutes regardées et revenu des 7 jours précédant la parution, chacun rapporté au maximum (publications publiques ;
  équipe exclue). Encadré en tête du fil, membres et visiteurs. Jour, heure, durée réglables (défaut : mercredi 18 h, 6 h).
  La commande et les règles du planificateur font qu'une semaine sans activité ne publie rien.
- Message aux membres (`/admin/messages`, table `diffusions`, job `EnvoyerDiffusion` par lots de 50) : tous ou un pays,
  `{prenom}` `{nom}` `{nom_complet}`, « Bonjour Prénom, » par défaut.
- Liste (`/admin/users`) : une ligne par membre, actions en icônes ; la colonne de droite vide ne recouvre plus le contenu
  (tableau et messagerie). Export `.xlsx` et `.pdf` sans dépendance (`app/Support/Xlsx.php`, `PdfTableau.php`), avec les
  filtres de l'écran, administrateurs seulement, inscrit au journal d'audit.
- Migration `2027_02_21` (tables `distinctions`, `diffusions`, réglages).
- Entrée précédente (pays, fiche des membres) : commit `a10f541`, déployé et vérifié.
- **Déployé** : commit `5432d5b` sur web, queue, scheduler (running:healthy, CI verte, migration passée, la commande
  `membres:meilleur` tourne chez le planificateur). 1 141 essais, 1 ignoré.
- **À suivre** : première parution possible ce mercredi 30/12 à 18 h (rien si aucune activité ; voir « Dernière parution »
  dans les paramètres). Sans adresse e-mail à l'inscription, un membre qui oublie son mot de passe ne peut pas le
  retrouver : proposer au propriétaire un bouton de réinitialisation dans l'administration.

### 2026-12-30 — Pays à l'inscription, sans adresse e-mail ; fiche des membres dans l'administration

Demande du propriétaire : voir tous les membres et leurs informations (numéro, région) ; ajouter le pays ; retirer l'adresse
e-mail de l'inscription (elle fait peur).
- Inscription : liste « Pays » obligatoire (`app/Support/Pays.php`), son indicatif est ajouté au numéro tapé sans « + » ;
  plus de champ e-mail. Le pays se modifie dans le profil. Colonne `users.country` (migration `2027_02_20`), déduite de
  l'indicatif pour les comptes existants. Pas de choix de ville (le pays seulement, à la demande du propriétaire).
- Connexion : un numéro tapé sans indicatif est cherché dans tous les pays ; le mot de passe désigne le compte.
- Administration → Utilisateurs : total, numéro, pays / région, filtre par pays, recherche par numéro, fiche complète
  (`/admin/users/{id}`). Numéro et fiche : administrateurs seulement, pas les modérateurs. La région est déduite de la
  ville du profil (liste de `config/targeting.php`), donc vide tant que le membre n'a pas saisi sa ville.
- **Conséquence à connaître** : sans adresse e-mail, « Mot de passe oublié » ne peut rien envoyer à un nouveau membre
  (sauf s'il ajoute une adresse dans ses paramètres), et l'administration n'a pas encore de bouton pour redéfinir un mot
  de passe.
- Inchangé : envoi d'argent par numéro (un numéro sans indicatif y reçoit toujours +229).

### 2026-12-29 — Enregistrement des lives seulement à la demande, anciens enregistrements effacés

Décision du propriétaire : rien n'est enregistré sans que l'hôte le demande (le serveur ne doit pas être chargé pour rien).
- Au lancement, « Enregistrer ce live ? » (**Non** par défaut) ; pendant le live, bouton « Enregistrer » / « Arrêter »
  (`record` dans `PATCH /live/{live}/settings`). Le serveur met `record` à faux si rien n'est demandé, quoi que dise la base.
  Le choix de fin (rediffuser, garder, supprimer) et la conservation 7 jours ne concernent que les lives enregistrés.
- Migration `2027_02_19_090000` (**effacement définitif**) : tous les enregistrements présents, de tous les hôtes, avec
  leurs vignettes et morceaux. Les lives, statistiques et cadeaux restent. Le bilan est écrit dans les journaux
  d'`attasa-web` (« Enregistrements de lives effacés : … »).
- `lives:replays-entretien` clôt aussi les lives **non enregistrés** abandonnés : hôte absent de la salle vidéo (LiveKit)
  pendant une dizaine de minutes. Sans réponse du serveur vidéo, rien n'est clos.

**Déployé** (`998a1a7`, web + queue + scheduler `running:healthy`), CI verte, 1136 tests. Effacement constaté en
production : 9 lives, 104 fichiers, 44,9 Mo. Essai en navigateur local : rien sans demande, démarrage, arrêt, reprise,
choix de fin. **Pas essayé sur un vrai téléphone.**

### 2026-12-29 — Lives : animateur toujours entendu, écoute depuis le fil, flux allégé

Cause constatée dans les journaux LiveKit de production : la connexion de l'animateur tombait (`PEER_CONNECTION_DISCONNECTED`)
et ne revenait jamais ; le live restait « en direct » sans son pour ceux qui entraient.
- `resources/js/live-link.js` : reprise automatique (attente croissante, au retour sur l'application et au retour du réseau),
  écran maintenu allumé, caméra rouverte si le téléphone l'a fermée, bandeau « Connexion perdue ». Ce qu'on avait coupé
  reste coupé. Pas de reprise si le live est fini, si on a été retiré ou si le live est ouvert sur un autre appareil.
- `resources/js/live-preview.js` + `POST /live/{live}/ecoute` : le live visible dans le fil ou la liste se voit et s'entend
  sans y entrer (jeton invisible, réception seule, non compté comme spectateur). Un seul à la fois ; voix seule en mode
  économie ; les vidéos du fil se taisent pendant ce temps. Sur un navigateur neuf : « Toucher pour entendre ».
- Flux : envoi max 900 kb/s (au lieu de 1,2 Mb/s), couches 120/350, VP8 limité à 24 i/s, enregistrement 450 kb/s, image
  demandée plus petite sur réseau faible, voix prioritaire, entrée plus rapide (`singlePeerConnection: false`).

**Déployé** (`7578cc2`, web + queue + scheduler), CI verte, 1133 tests.

Vérifié en navigateur local (coupure forcée, serveur vidéo tué 75 s puis relancé, aperçu fil/liste/visiteur). **Non mesuré
sur de vrais téléphones ni sur réseau mobile.** À surveiller : les journaux `attasa-livekit` après quelques vrais lives
(motifs de départ des animateurs). Tampon UDP : réglé le 2026-12-29 sur le serveur (`/etc/sysctl.d/99-livekit.conf`,
5000000), `attasa-livekit` redémarré, avertissement disparu.

### 2026-12-29 — Enregistrements des lives conservés 7 jours

Choix du propriétaire : **7 jours pour tous les lives, anciens compris** (le serveur ne doit pas héberger les vidéos),
rediffusés ou non (`LIVE_REPLAY_DAYS`, défaut 7). Les morceaux des assemblages en échec sont effacés au même délai. La date
d'effacement est affichée à l'hôte (fin de live, « Mes enregistrements », page de lecture). La colonne
`lives.replay_keep_days` (migration `2027_02_18_090000`) n'est plus utilisée. **Déployé** (`92c7c37`), CI verte.

### 2026-12-29 — Fin de live : rediffusion seulement si l'hôte le choisit

**Fait** (demande du propriétaire) : un live n'est plus jamais rediffusé de lui-même. À la fin : « Rediffuser », « Garder
pour moi seul » ou « Supprimer définitivement » ; sans choix, l'enregistrement reste privé. Onglet Lives → Rediffusions →
**Mes enregistrements** (rediffuser, retirer, télécharger, supprimer), mêmes choix sur la page d'un enregistrement.
Colonne `lives.replay_public` (migration additive `2027_02_17_090000`) : les rediffusions déjà en ligne restent publiées.
La durée de conservation ne change pas (`LIVE_REPLAY_DAYS`, 30 jours), elle vaut aussi pour les enregistrements privés.
Un essai dans `LiveRediffusionTest` ; parcours vérifié au navigateur (fin de live, choix, téléchargement, suppression).
**Déployé** (`f11bdab`). **Reste** : essai sur un vrai téléphone (lives, son, studio).

### 2026-12-29 — Son des lives : coupure au chat corrigée, déblocage au toucher, latence, mixeur

**Constats** (reproduits au navigateur) : (1) `video-feed.js` mettait en pause **tous** les `<audio>` de la page à chaque
défilement : un message dans le chat d'un live coupait le son des spectateurs et de l'animateur, sans rien signaler ;
(2) son bloqué par le navigateur tant qu'on n'a pas touché la page, bouton peu visible qui disparaissait même en cas
d'échec ; (3) réserve de lecture de 0,6 s ajoutée aux spectateurs ; (4) réduction de bruit / isolement de la voix qui
étouffaient la musique d'un autre appareil.

**Fait** : les flux en direct (`srcObject`) ne sont plus jamais mis en pause par le fil ; premier appui n'importe où =
son débloqué ; réserve retirée (attente mesurée 10 à 50 ms en local, `dtx` coupé) ; micro « Musique et ambiance » par
défaut (anti-écho seulement quand le téléphone joue un son) ou « Voix seule » ; **mixeur** (bouton « Son » : vumètres,
volume du micro 0–200 %, volumes du studio, haut-parleur, parler par-dessus) pour l'animateur et les invités
(`live-sound.js`). Le serveur LiveKit passe bien en UDP (7882) ; la distance au serveur reste le plancher de latence.
**Déployé** (`11b27ef`). **À vérifier sur de vrais téléphones** (iPhone et Android), surtout la musique d'un autre appareil.

### 2026-12-29 — Live : arrière-plan et studio son/vidéo ; domaines d'intérêt repliables ; qualité diffusée au choix

**Fait** (déployé, `e8c362e`) :
- **Studio de l'hôte** (bouton « Studio » du rail) : photo ou vidéo en arrière-plan (devant : découpe de la personne avec
  MediaPipe, fichiers dans `public/detourage/`, voir `v2/` (entrée 2026-12-30 (6)) ; repli « petit » si l'appareil ne peut pas),
  diffusion d'un son ou d'une vidéo (lecture, début, boucle, volume). Le son diffusé coupe le micro (option « Parler
  par-dessus »). Piste LiveKit à part (`screen_share_audio`, nom `studio`) : les anciens clients l'entendent aussi.
  Modules `live-media.js`, `live-cutout.js`, `live-camera.js`. La rediffusion garde ce son.
- **Publication** : « Domaine d'intérêt » replié, qui s'ouvre au toucher ; **qualité diffusée** au choix (Économique 360,
  Standard 480 = réglage habituel, HD 720, Full HD 1080) pour les publications et le studio de reels
  (`post_media.quality`, migration additive `2027_02_16_090000`, `media.video.qualites`).
- Tests : 1130 verts ; essais au navigateur (hôte + spectateur avec LiveKit local, publication HD puis Standard).
  Pas d'essai sur un vrai téléphone.

**Ensuite** : son des lives et choix de rediffusion, faits le même jour (entrées ci-dessus).

### 2026-12-29 — Lives fluides : H.264, 540×960, enregistrement allégé, tampon spectateur

Demande : « quand on lance un live, les caméras ne sont plus fluides, ça coupe, ça rame ».

**Fait et déployé** (commit `965f773`, web/queue/scheduler `running:healthy`, CI verte, 1129 tests ; première série
ci-dessous : commit `787e364`, migrations passées).

**Constat** (journaux LiveKit de production + mesures locales, navigateur de l'hôte limité à 1 cœur) : le téléphone
encodait en VP8 (3 copies, en logiciel) **et** enregistrait la rediffusion en VP9 ; la grande image n'était presque plus
encodée. Le spectateur recevait 180×320 à 13 images/s. En production : 11 images/s à 130 kbit/s sur un live du 27.

**Changements** (`live-camera.js`, `live.js`, `live-recorder.js`, `app.js`) :
- caméra publiée en **H.264** quand le navigateur l'encode (puce du téléphone), sinon VP8 avec une seule copie réduite ;
- **540×960 à 30 images/s, 1,2 Mbit/s** pour tous (le 720p saturait) ; capture 720p sur téléphone au lieu de 1080p ;
- rediffusion : H.264 puis VP8, VP9 en dernier, 600 kbit/s ; envoi suspendu (2 min au plus) quand la connexion est faible ;
- spectateur : réserve de 0,6 s contre les à-coups (aucune pour les personnes sur scène ni pour les appels) ;
- message « connexion faible » une fois par live ; `backdrop-filter` retiré sur la vidéo ; composition avec invités à 20 i/s.

**Mesuré après** (1 cœur, enregistrement actif) : 540×960 à 27 images/s reçues, aucun gel ; rediffusion assemblée.

**Pas vérifié** : vrais téléphones et réseaux mobiles ; encodeurs H.264 matériels (les mesures utilisent un encodeur
logiciel) ; un réseau montant trop faible ou des pertes (non simulés).
**Par où commencer** : faire un live sur un vrai téléphone, puis lire les statistiques dans les journaux de
`attasa-livekit` (images par seconde de l'animateur, `mime` doit être `video/H264`).

Tampon UDP du serveur : réglé depuis (voir en haut du journal « animateur toujours entendu »).

### 2026-12-29 — Publication rapide avec barre de progression, vidéos jusqu'à 1000 Mo, boutons sur la vidéo

- **Envoi dès le choix de la vidéo** (`resources/js/televersement.js`, `TeleversementController`, middleware
  `televersements`) : la vidéo est allégée sur le téléphone quand le navigateur le permet (WebCodecs, `mediabunny`),
  puis envoyée par morceaux avec reprise après coupure, pendant que la personne écrit. « Publier » ne fait plus
  qu'envoyer le texte et les identifiants. Publications, reels/studio et statuts. Ancien envoi direct conservé en repli.
  Fichiers en attente dans `storage/app/televersements` (purge à 24 h, quota par membre, 2 Go libres exigés) :
  ils sont sur le disque du conteneur web, donc perdus au redéploiement (l'application répond 410 et la personne
  touche « Publier » à nouveau).
- **Barre de progression** (`<x-barre-envoi>`) sur la publication, le studio et le statut.
- **Limite vidéo 300 → 1000 Mo** (migration `2027_02_15_100000`), toujours recodée en version légère ; au-delà de
  300 Mo l'original n'est pas conservé (`media.originals_max_mb`).
- **Cartes vidéo** : boutons collés à la vidéo, bouton rond « vidéos créées » en bas à droite sur la vidéo (masqué
  pendant le toucher), original en petit carré, créations de créations comptées sur la vidéo principale
  (`reels.root_reel_id`, migration `2027_02_15_090000`), republication avec auteur et texte d'origine.

**Pas vérifié** : vrais téléphones ; l'allègement sur le téléphone n'a pas pu être essayé avec l'encodeur AAC
(le navigateur de test n'en a pas : il envoie alors l'original, que le serveur recode).

### 2026-12-26 — Appels : conversation immédiate au décrochage, haut-parleur, glisser pour répondre

**Fait et déployé** (commit `df6c479`, web/queue/scheduler `running:healthy`, CI verte, 1128 tests).

Retour du propriétaire après ses essais : « ça doit commencer dès qu'on décroche ». Les journaux montraient la liaison
directe établie environ 4 s après l'entrée de l'appelé dans la salle (et la page `/calls/{id}` rechargée avant).

- **Préparation pendant la sonnerie** (appel à deux, application ouverte) : l'appelé rejoint la salle avec un jeton
  « d'attente » (ni émettre, ni recevoir ; données seulement), la liaison directe se monte à vide. Au décrochage :
  `repondre()` branche le micro, `join` ouvre les droits (`UpdateParticipant`). Secours : reconnexion complète.
- **Plus de changement de page** : l'écran d'appel (`resources/views/calls/_ecran.blade.php`, partagé avec la page
  d'appel) s'affiche par-dessus la page en cours (`callManager`, `[data-superpose]`), sauf sur /live, /calls, /rooms.
- **Mesuré en local** (deux navigateurs, même machine) : voix dans les deux sens 0,1 à 0,4 s après le geste, 0,7 s en
  arrivant par la notification (application fermée). Sur de vrais réseaux, ajouter le trajet entre les deux téléphones.
- **Haut-parleur / écouteur / casque** : Chrome Android expose ces sorties comme des micros (« Speakerphone »,
  « Headset earpiece »…). Audio : écouteur par défaut ; vidéo : haut-parleur. Sur iPhone et ordinateur le bouton ne
  s'affiche pas. Le volume reste celui des touches du téléphone.
- À l'écouteur, l'écran passe au noir après 10 s (double toucher pour revenir) : le web n'a pas le capteur de proximité.
- **Appel entrant** : glisser le bouton vert ou rouge vers le haut (le toucher marche encore).
- **Webhook LiveKit** : ne raccroche plus quand la connexion est seulement remplacée ou « d'attente ».
- La ligne `[appel]` passe par `error_log` (avant, `Log::info` n'apparaissait pas en production) et ajoute
  `voix-apres-decrocher=…ms sortie=…`.

**Pas vérifié** : vrais téléphones et réseaux mobiles ; les noms des sorties du son viennent du code de Chrome, simulés
dans les essais.

**Par où commencer** : après de vrais appels, lire les lignes `[appel]` d'`attasa-web`. `voie=relais` fréquent → serveur
relais (TURN) plus proche des utilisateurs, décision de coût à prendre avec le propriétaire.

### 2026-12-26 — Appels façon WhatsApp en liaison directe ; « Vu par » et repartage des statuts

**Fait et déployé** (commit `ab772ad`, web/queue/scheduler `running:healthy`, CI verte, migration `2027_02_14` appliquée) :
- Appel à deux en **liaison directe** (WebRTC, STUN Google/Cloudflare), signalisation par le canal de données LiveKit ; le
  serveur LiveKit porte le son dès la première seconde et reste le secours. Coupure possible : `APPEL_DIRECT=false`.
  Groupes et salons : inchangés (LiveKit). Module : `resources/js/appel.js`.
- Filtre micro RNNoise retiré (délai, saccades) : traitements natifs de l'appareil.
- Écran d'appel façon WhatsApp (soi en grand pendant la sonnerie, puis l'autre ; toucher la petite fenêtre échange) ;
  appel entrant plein écran.
- Statuts : panneau « Vu par N » (+ repère sur « Ma story »), « Repartager dans mon statut » (case à la publication,
  statuts publics seulement, mention « Repartagé de … », supprimé avec l'original). Le fichier n'est pas recopié.

**Pas vérifié** : aucun essai sur de vrais téléphones ni réseaux mobiles (essais : deux navigateurs, caméra et micro
simulés). Le son au haut-parleur/écouteur n'est pas réglable depuis le web.

**Par où commencer** : après de vrais appels, lire les journaux d'`attasa-web` (`[appel] n°… voie=direct|relais
aller-retour=…ms`). Si beaucoup d'appels restent en `relais` (opérateurs mobiles qui bloquent la liaison directe), il faudra
un serveur relais plus proche des utilisateurs (le serveur actuel n'a pas de TURN et son aller-retour médian mesuré était
d'environ 150 ms) : décision de coût à prendre avec le propriétaire.

### 2026-12-26 — Messagerie façon WhatsApp ; vidéo republiée visible

**Messagerie** (`resources/js/messagerie.js`, `resources/views/messages/`, `App\Services\Messaging\Messagerie`,
migration `2027_02_13_090000_messagerie_complete`, additive) : coches envoyé / distribué / lu et fiche « Infos » par
membre, réponses (glisser), réactions, transfert, favoris, épingles, modification, suppression pour moi / pour tous,
sondages, contacts, position, vue unique, aperçus de liens, brouillons, envoi hors ligne différé, messages vocaux,
recherche, sourdine / archive / favoris de discussion, messages éphémères, journal des appels. Changements voulus : un
message supprimé pour tous laisse « Ce message a été supprimé » ; les admins d'un groupe peuvent supprimer pour tous.
Vérifié au navigateur (mobile et ordinateur) ; **pas encore essayé sur un vrai téléphone** (micro, caméra, glissement).

**Republication** : la carte partagée montre les photos, **vidéos et sons** d'origine avec leur auteur (composant
`post-media`, commun à la carte) ; même chose dans les statuts. Les droits sur l'original sont vérifiés dans la carte
(groupes, hashtags, favoris, visiteurs compris) ; `/posts/saved` filtre aussi les publications devenues privées.

Déployé et vérifié : `6dfa032` (web, queue, scheduler `running:healthy`, migration passée, CI verte ; Reverb inchangé).
**Reste** : essai par le propriétaire sur son téléphone (messagerie, republication d'une vidéo) ; sauvegarde des fichiers
du serveur (voir l'entrée ci-dessous).

### 2026-12-26 — Publication bloquée (Neon plein) : les fichiers passent sur le serveur

Neon refusait tout nouveau fichier (`QuotaExceeded`). Disques hybrides (`App\Support\DisqueHybride`) : les **nouveaux**
médias vont sur le volume du serveur `/data/attasa/media` (→ `storage/app/public`, servi par nginx sous `/storage/`), les
**anciens** restent lus chez Neon ; les documents privés et sauvegardes restent chez Neon et passent dans
`/data/attasa/prive` s'il refuse. Volumes montés sur web, queue, scheduler. Actif seulement si `MEDIA_DISK=s3` **et** volume
monté ; 8 Go toujours laissés libres. `php artisan stockage:verifier` dit où partent les envois (lancé au démarrage).
**Attention** : les fichiers du serveur ne sont sauvegardés nulle part ailleurs — à organiser. Rien supprimé chez Neon.
Déployé et vérifié : `05ac571` (web, queue, scheduler) puis `6569291` (web, contrôle au démarrage : fichier du serveur
servi en HTTP 200 et 206). Statuts : `28455b6`. **Reste** : confirmation du propriétaire qu'une vidéo se publie ;
sauvegarde des fichiers du serveur (second fournisseur, ex. Backblaze B2 ou Cloudflare R2) ; éventuel déménagement des
anciens fichiers de Neon (sa sortie gratuite est limitée à 5 Go par mois).

### 2026-12-26 — Statuts : passer d'un statut à l'autre au toucher

Toucher à droite = suivant, à gauche (premier tiers) = précédent, doigt maintenu = pause, glisser = personne suivante ou
précédente, tirer vers le bas = fermer. Les flèches n'avaient aucun style (`.story-nav`), d'où l'impression qu'on ne
pouvait pas naviguer. Vérifié au navigateur en mode tactile.

### 2026-12-26 (suite) — Fil : les publications virales remontent

`EngagementRanker` : deux files entrelacées, **tendances** (positions 1, 3, 5…) et **nouveautés** (2, 4, 6…), dans le
fil, les reels et l'accueil visiteur ; ma publication toute fraîche et les mises à la une restent en tête. Score :
réactions (cœur, rire et « waouh » pèsent plus), personnes qui commentent, rires écrits (mdr, 😂…), partages,
enregistrements, élan des 6 h ; les gestes de l'auteur ne comptent plus. Déjà vu depuis 10 min : recule. Virale publique :
proposée aux inconnus 30 jours. Réglages : `config/feed.php` (`viral_*`, `seen_after_minutes`). Migration additive
`content_views.created_at`. Le démarrage du service web journalise le nombre de copies d'origine sur le serveur.
Vérifié en production le 26/12 : 63 copies (1,3 Go) sur le serveur, 60 Go libres. Correctif : le « déjà vu » lit le
type `post` de `content_views`. Piège : la CI rejoue les tests sous MariaDB (présente sur le poste, à lancer avec
`DB_CONNECTION=mysql` et un `APP_KEY`) ; pas de barre oblique inverse dans le SQL brut.
Déployé et vérifié : `cf98383` (copies), `6ff9057` puis `51b34ec` (classement) ; CI au vert, aucune erreur 500, 64 copies
sur le serveur. **Reste** : retour du propriétaire sur un vrai téléphone (ordre du fil, publication) ; offre Neon payante
conseillée (place en ligne limitée) ; les copies d'origine ne sont sauvegardées nulle part ailleurs. Une virale n'est
proposée aux inconnus que 30 jours (`FEED_VIRAL_DAYS`).

### 2026-12-26 (suite) — Place libérée dans le stockage des médias

Les copies « qualité d'origine » (1,3 Go, jamais diffusées) quittent Neon pour le **disque du serveur** :
`/data/attasa/originals`, monté dans web, file d'attente et planificateur (Coolify > Storages, montage de dossier),
disque Laravel `originals`. Commande `videos:deplacer-origines` (toutes les 5 min, vérifie taille et empreinte avant
de retirer le fichier en ligne). Sans ce montage, plus aucune copie d'origine n'est gardée. Ces copies ne sont pas
sauvegardées ailleurs. La limite réelle de Neon reste inexpliquée (refus vers 2 Go, 5 Go annoncés) : l'offre Launch
reste la solution durable, à la charge du propriétaire.

### 2026-12-26 — « Erreur serveur » à la publication : stockage des médias plein (commit a56ccc5)

**Cause** : Neon Object Storage (offre gratuite, projet « attasa ») refuse les gros envois : `QuotaExceeded: The account
storage quota has been exceeded` (journaux web depuis le 25/12 à 22h21). Environ 1,9 Go visibles dans `attasa-media`,
dont 1,3 Go de copies `posts/videos/*/origine/` (61 fichiers, jamais affichés). De petits fichiers passent encore.

**Fait** : publication en tout ou rien, message clair (503), anciennes images gardées si l'envoi échoue, publications
vides retirées (suppression douce).

**Reste, et c'est le propriétaire qui décide** : passer Neon en offre Launch (Billing > Change plan, organisation
GANDJI), ou autoriser la suppression définitive des copies « origine » et `VIDEO_KEEP_ORIGINAL=false`. **Tant que ce
n'est pas fait, l'envoi de vidéos reste refusé.** Ne rien supprimer sans son accord. À surveiller ensuite : l'offre
gratuite limite aussi la sortie de données à 5 Go par mois (les médias sont servis depuis Neon).

### 2026-12-25 — Studio : barre de découpe rétablie (commit 8154725)

Régression de l'entrée précédente : avec plusieurs morceaux, `partials/trim-bar` était masquée et remplacée par deux
curseurs. La même barre porte maintenant sur la vidéo choisie (`clipBar()` / `trimChanged()` dans `app.js`).
Corrigé aussi, plus ancien : en collage, `trimMax = 5` limitait la vidéo du membre à 5 s.

**Règle** : une nouvelle fonction du studio ne retire aucun réglage existant ; vérifier la barre de découpe avec une
vidéo, avec plusieurs, en collage et dans la publication ordinaire.

**Vérifié** : glissement des poignées au doigt (émulé) et à la souris, durées des vidéos publiées, 1115 tests
(1 ignoré). **Non vérifié** : sur un vrai téléphone.

### 2026-12-25 — Studio : plusieurs vidéos et photos enchaînées (commit 8de71f2)

Dans `/reels/create` (les quatre modes), le membre choisit plusieurs vidéos et photos à la fois, en ajoute, réordonne,
coupe, et peut « Filmer la suite ». Avec une seule vidéo, rien ne change (ancienne découpe, champ `video`). Sinon le
navigateur envoie `clips[]` + `clip_start[]` / `clip_end[]`, et `ReelComposer::sequence()` les met bout à bout (entiers
sur fond flouté) avant le montage habituel. Limites : `MAX_CLIPS` 20, 3 min, 300 Mo ; `docker/php.ini`
`max_file_uploads = 60` (sinon PHP coupe en silence à 20 fichiers).

**Piège corrigé** : `video-feed.js` mettait en pause tous les `<audio>` au moindre défilement, musique du studio
comprise. Les sons du studio portent `data-studio-audio`.

**Vérifié** : 1115 tests (1 ignoré) ; en navigateur : 3 vidéos + 2 photos avec un son jusqu'au reel publié, photos
seules, vidéo + prise caméra, duo, collage. **Non vérifié** : sur un vrai téléphone (iPhone surtout : lecture enchaînée
et son dans l'aperçu) ; durée de montage en production pour 3 minutes en Full HD.

### 2026-12-25 — Bouton « Match », manches relancées, duo / collage / son à partir des audios (commit e42cc9c)

**Match en live.** Bouton « Match » (« Gérer le match » ensuite) pour l'animateur dès qu'un invité est sur scène. Case
« Relancer automatiquement » cochée par défaut : après chaque manche, 8 s de pause (vainqueur affiché) puis la suivante,
sans limite, jusqu'à « Arrêter le match » ou le départ de l'adversaire. Manches gagnées : « ★n » à côté du nom.
La manche suivante est créée par `Live::activeBattle()` (appelé par les sondages et les cadeaux), colonnes
`auto_repeat` / `round` / `series_id` (migration `2027_02_09`), pause `config('live.battle.pause')`.

**Audios publiés.** Toute publication audio (anciennes comprises) a « Créer une vidéo » : duo, collage, utiliser ce son.
À la première demande, `ReelService::adoptAudio` convertit le son (10 min au plus) et fabrique une image fixe 720×1280
(pochette, sinon photo de la publication ou de l'auteur, et onde) dans `reels/audio/` : quelques secondes d'attente la
première fois (18 s ici pour 10 min). Réservé aux audios dont l'auteur autorise le téléchargement, comme les vidéos.

**Vérifié** : 1114 tests (1 ignoré) ; en navigateur : duo à partir d'un MP3 jusqu'à la publication, manche 1 puis manche 2
lancée seule ; montages collage / son / dispositions du duo. **Non vérifié** : sur un vrai téléphone ; match à quatre relancé.

### 2026-12-25 — Live « animateur en haut », liste des spectateurs, clavier, statistiques

**Live.** Disposition n°1 (par défaut) : l'animateur occupe la moitié haute, les invités en dessous. Aucun cadre vide :
un cadre n'apparaît que lorsque quelqu'un monte réellement sur scène (`arrangeStage`, `resources/js/live.js`).
L'animateur touche un cadre pour le mettre en grand (le sien aussi). Le réglage « nombre de places » est retiré.

**Qui regarde.** En live, toucher l'œil affiche la liste à droite (second toucher : masquée). Sous SA publication,
même chose (`/posts/{post}/viewers`, réservé à l'auteur et aux administrateurs).

**Clavier.** `resources/js/clavier.js` : la barre du live remonte au-dessus du clavier (variable `--kb`), et
« Commenter » amène le champ au milieu de l'écran.

**Statistiques.** La mesure des durées ne date que du 2026-12-25 : les minutes d'avant n'ont jamais été enregistrées
(on n'en invente pas, elles comptent pour la rémunération). Les vues, elles, existent depuis le début. Ajouté : mesure
sur les rediffusions de lives (`live_watch_stats`, qui compte aussi pour le seuil de minutes du programme),
durée + total sous les publications de l'auteur, bloc sur son profil, total dans le panneau Statistiques, vidéos et
audios séparés. Les lectures de l'auteur ne sont jamais comptées.

**Mise à jour de l'application Android : depuis l'application elle-même.** Exigence du propriétaire : on ne renvoie
jamais les gens vers la page d'installation. L'ancienne application affiche « Mise à jour disponible → Mettre à jour »
(`resources/js/pwa.js`, `partials/pwa.blade.php`). Corrigé : la bannière ne restait que sur le premier écran, et elle
recouvrait le choix des cookies. À CHAQUE nouvel APK : même clé de signature, augmenter `VERSION_CODE` ET
`config/installers.php` (`version_code`). Android demande toujours une confirmation ; une mise à jour sans aucun
geste n'existe que par Google Play (compte développeur du propriétaire à créer).

**Reste.** Retour du propriétaire sur un vrai téléphone (clavier iPhone non testable ici). Question ouverte : veut-il
les écrans « LIVE Shop / tirage au sort » vus dans ses images ?

### 2027-02-07 — Vidéos légères, les appels sonnent, son clair

**Vidéos (données mobiles).** Cause du poids : un MP4 de téléphone, déjà « compatible », était recopié tel quel.
Désormais TOUTE vidéo diffusée est recodée : petit côté 480 px, débit plafonné d'après la durée (≈ 1 Mo pour une
vidéo courte, 2,5 Mo pour 60 s), AAC 64 kbit/s (`VideoProcessor`, réglages `media.video.light_*`). Mesuré :
3,3 → 0,43 Mo (10 s), 9,8 → 1,27 Mo (30 s), 19,6 → 2,55 Mo (60 s). Les anciennes vidéos sont rattrapées
3 toutes les 5 minutes (`videos:alleger`, `post_media.allegee_at`). La qualité d'origine est gardée à part
(`post_media.path_origine`, jamais diffusée ; `VIDEO_KEEP_ORIGINAL=false` pour ne plus la garder).
Caméra du studio : débit d'envoi divisé par deux (HD 2 Mbit/s, Full HD 4 Mbit/s).

**File d'attente.** Le conteneur « queue » lance maintenant DEUX workers (`docker/supervisord-queue.conf`) :
les tâches rapides, et les vidéos (priorité basse, ffmpeg sur 2 cœurs). Avant, un recodage retardait tout.

**Sonnerie.** Retour de sonnerie chez l'appelant, sonnerie en boucle chez l'appelé (`public/sounds/`,
synthétisées), notification push « appel » avec Décrocher / Refuser même site fermé (`CallService::sonner`,
`sw.js`), « Appel manqué » ensuite. Événements d'appel en `ShouldBroadcastNow`.
**APK 29 (1.1.0)** dans `public/apps/` : `AppelService` affiche les notifications du site et fait sonner les appels
avec **la sonnerie du téléphone** (canal « Appels entrants »). Signé avec la même clé. **Pas essayé sur un vrai
téléphone** (pas d'émulateur ici) : à vérifier par le propriétaire ; Android 13+ peut redemander l'autorisation
des notifications après la mise à jour.

**Son et latence.** Filtre de bruit neuronal RNNoise sur l'appareil (`resources/js/call-audio.js`, MIT) : bruit de
fond reçu −56 → −80 dB en test navigateur, micro ordinaire en secours (et sur iPhone). Image 640×360, 500 kbit/s,
une seule couche à deux, voix prioritaire. Page d'appel en plein écran (les bandeaux et la barre du bas
recouvraient les boutons sur téléphone).
**Reste côté latence :** les journaux LiveKit montrent 125 à 300 ms d'aller-retour entre les membres et le
serveur : c'est la distance. Un serveur (au moins LiveKit) plus proche de l'Afrique de l'Ouest est le levier restant.

**En attente (demandé le 25/12, pas encore fait à cette étape)** : disposition du live, liste des spectateurs,
champ de commentaire au-dessus du clavier, statistiques de visionnage et d'écoute.

### 2027-02-06 — Live : on entre en un appui, les places se voient, matchs à 2 et à 4 ; la photo d'annonce s'affiche

**Déployé** : commit `5cbb63a`, CI 4/4 verte, web/queue/scheduler/reverb `running:healthy`, migration
`2027_02_06_090000_matchs_live_a_plusieurs` passée en production. La production n'est pas consultable depuis
une session distante : l'affichage sur le site reste à contrôler par le propriétaire. Une annonce ancienne
restée sans photo est à supprimer puis republier avec le fichier.

**Live — adhésion simplifiée.** `LiveController::answerRequest` passe la personne acceptée directement en
`joined` (avant : retour en `invited`, d'où une seconde acceptation à faire, et l'impression que rien ne se
passait). Le client (`resources/js/live.js`) écoute `guest_joined` pour lui-même : il se reconnecte avec les
droits de publication sans un clic de plus. L'invitation reçue est désormais une carte en plein écran
(`.lv-invite-card`) avec la photo de l'hôte et un gros bouton « Accepter et rejoindre ».

**Les petits carrés s'affichent enfin.** Dans `arrangeStage()`, la place libre n'était dessinée que s'il y
avait déjà au moins un invité (`roster.length > 1`), et il n'y en avait qu'une. Maintenant : autant de carrés
vides qu'il faut pour atteindre le nombre de places choisi (8 par défaut, réglable 4/6/8/12/20 dans la feuille
« Affichage »), visibles dès que la caméra de l'hôte est allumée, pour l'hôte comme pour les spectateurs.
Une personne qui entre occupe un carré avec sa photo et son nom, même avant que sa caméra ne démarre.

**Nouveaux affichages** : `solo` (l'initiateur seul en plein écran), `stack` (haut et bas), `strip`
(vedette + bande de carrés). Ajoutés à `Live::LAYOUTS` et au CSS.

**Matchs à 2 et à 4.** Nouvelle table `live_battle_sides` (migration additive) : un camp par participant.
`POST /live/{live}/battle` accepte `opponent_ids` (1 à 3 adversaires) ; `opponent_id` reste accepté.
Les cadeaux vont au camp choisi (`to_side`), la barre du bandeau a un segment par camp, le gagnant est le
camp qui a le plus gros total (égalité en tête = personne). Les colonnes `host_score`/`opponent_score`
restent tenues à jour pour les duels à deux déjà enregistrés.

**Cadeaux** : bande de progression sous le bouton Combo (temps restant de la rafale + total offert).

**Annonces** : la publication épinglée est tout en haut du fil (avant la recherche) ; le bandeau reste
affiché et porte maintenant lui aussi la photo (vignette réduite sur le fil quand la même annonce est juste
en dessous). Le bandeau charge `feedPost.media`, clé de cache `announcements.active.v2` (à vider dans
`AnnouncementController::oublier()`). L'administration résume ce qui est visible, permet de « Réafficher »
une annonce masquée et prévient par une alerte si un fichier n'a pas pu être enregistré.

**Match à l'écran** : pendant un match, seuls les participants sont montrés (côte à côte à 2, en carré à
3 ou 4), sous la barre des scores, sans places libres. Si le temps réel manque le message d'acceptation, le
rafraîchissement de secours (10 s) fait quand même monter la personne (`joinStage()`).

**Notifications en double corrigées** : `$store.notifications.init()` était exécuté deux fois (Alpine appelle
déjà `init()`), d'où deux écoutes, deux toasts et un compteur doublé. Gardé par `_pret`.

**Bogue anglais corrigé** : `create-post-modal.blade.php` injectait « What's on your mind… » dans une
expression Alpine entre apostrophes → `SyntaxError` et composer cassé pour toute l'interface en anglais.
Corrigé avec `@js()`. À retenir : **jamais `'{{ __('…') }}'` dans un attribut Alpine, toujours `@js(__('…'))`**.

Vérifié au navigateur (Playwright, 3 comptes) : hôte seul → 8 carrés dont 7 places libres ; demande acceptée
→ la personne obtient un jeton `guest` sans second clic ; match à 3 camps avec barre segmentée ; cadeau
envoyé au 2e camp → score 100 côté serveur, bande de rafale à 83 % et total ×1 ; annonce avec photo →
photo dans le bandeau et dans la publication épinglée en tête du fil. Avec Reverb en local : demande acceptée
et invitation acceptée en un appui sans rechargement ; match à 2 et à 3 à l'écran.

**Pour vérifier le temps réel en local** : lancer `php artisan reverb:start --port=8081` et servir avec
`BROADCAST_CONNECTION=reverb` (avec `log`, aucun événement n'arrive au navigateur).

**Reste à faire (hors de cette session)** : `.dmg` macOS absent de la version v1.0.0 ; les 4 secrets GitHub de
signature Android ne peuvent être saisis que par le propriétaire.

### 2027-02-05 (3) — Annonces : la publication épinglée tout en haut + diagnostic en administration

Edmond ne voyait toujours rien en ligne. Deux changements :

- **La publication épinglée est désormais tout en haut du fil** (`feed/index.blade.php`), avant la
  recherche, les lives et les stories : c'est la première chose qu'on voit en arrivant. Elle était
  auparavant placée après le composeur, donc loin sous le pli sur un téléphone.
- **Administration → Annonces dit ce qui se passe** : un encadré résume « X annonces visibles en ce
  moment … dont Y épinglées », et compte celles qui sont programmées pour plus tard, terminées ou
  désactivées. Chaque annonce porte son état, et, si des membres l'ont masquée avec la croix, un bouton
  **Réafficher (n masquée)** supprime ces masquages (route `admin.announcements.unhide`). C'est la
  cause la plus probable d'une annonce « disparue » : une fois la croix cliquée, le bandeau ne revenait
  jamais pour cette personne.
- Textes d'aide corrigés : bandeau **et** publication épinglée coexistent, l'un n'exclut pas l'autre.

Rappel pour la suite : la production n'est pas joignable depuis le bac à sable (le domaine sslip est
refusé par le proxy) et Coolify n'expose pas d'exécution de commande ; d'où le choix de mettre le
diagnostic dans l'écran d'administration plutôt que de deviner.

### 2027-02-05 (suite) — Annonces : le bandeau revient, la publication épinglée se répare toute seule

Retour d'Edmond après la mise en ligne : « l'annonce qui était là n'est plus disponible » et
« quand j'ai publié, ça ne s'affiche pas sur la file d'actualité ». Trois corrections :

1. **Le bandeau reste** : `partials/announcements.blade.php` ne filtrait plus que les annonces non
   épinglées, donc une annonce épinglée disparaissait du haut de l'écran. Toutes les annonces en cours
   reviennent dans le bandeau, épinglées ou non ; l'épinglage **ajoute** la publication du fil, il ne
   remplace rien.
2. **La publication épinglée se crée toute seule si elle manque** : `AnnouncementFeedService::pinned()`
   cherche la publication ; s'il n'y en a pas alors qu'une annonce épinglée est en cours (annonce
   d'avant la fonctionnalité, téléversement interrompu, publication supprimée à la main), elle est créée
   à la volée. Le cache ne retient plus une absence (sinon une annonce toute neuve restait invisible une
   minute) ; `published_at` vaut toujours `now()` (la période est déjà gérée par `scopeActive`).
3. **Diagnostic visible en administration** : chaque annonce affiche son état réel — « Visible en ce
   moment », « Programmée pour le … », « Terminée le … », « Désactivée » — et, si elle est épinglée, le
   lien vers sa publication. Une annonce invisible s'explique donc d'un coup d'œil (le plus souvent une
   date de début au futur ou une date de fin passée).

Aussi : les photos et vidéos de téléphone sont acceptées largement (tout `image/*`, `video/*` plus
HEIC/HEIF/3GP par extension) au lieu d'une liste stricte qui refusait une photo d'iPhone ; un envoi
trop lourd pour PHP (`post_max_size`) renvoie « Fichiers trop lourds pour le serveur » au lieu d'un
« titre obligatoire » incompréhensible ; un fichier illisible est journalisé sans faire perdre l'annonce.
Test étendu : `ModerationTest::test_une_annonce_avec_photo_devient_la_premiere_publication_du_fil`
(publication supprimée → recréée à l'ouverture du fil).

### 2027-02-05 — Annonces de la plateforme avec photos/vidéos, épinglées en première publication du fil

Les annonces système ne savaient afficher que du texte, en bandeau en haut de l'écran. Il fallait
pouvoir **féliciter publiquement un membre** (meilleur membre du mois, bon contenu) avec sa photo ou
sa vidéo, et que ce message soit **la première publication du fil** pendant toute la période programmée.

**Comment c'est fait**

- Migration additive `2027_02_05_090000_annonces_epinglees_dans_le_fil` : colonne `system_announcements.pin_in_feed`
  (booléen, défaut `false`, garde `Schema::hasColumn`, `down()` vide).
- `app/Services/AnnouncementFeedService.php` : `sync()` crée (ou met à jour) une **vraie publication**
  (auteur = l'administrateur qui diffuse, `attachable` = l'annonce, confidentialité publique) et y attache les
  fichiers via `MediaService::attachToPost` ; le type de la publication suit les médias (vidéo > photo > audio > texte).
  `pinned()` renvoie la publication épinglée à montrer (cache 60 s, clé `announcements.pinned_post_id`, respecte
  `hidden_posts`). `retract()` ne s'exécute qu'à la **suppression** de l'annonce : désactiver une annonce ne détruit
  jamais les réactions et les commentaires.
- Administration (`Admin/AnnouncementController`) : champ `media[]` (images + vidéos, limites de `MediaService::limits()`)
  et case « Épingler en première publication du fil ». Une annonce avec un média est épinglée d'office, sauf décision
  contraire. Le formulaire Alpine envoie désormais un `FormData` (plus du JSON). La liste montre les vignettes, l'état
  (« Première publication du fil » / « Bandeau en haut de l'écran ») et un bouton pour basculer.
- Fil : `FeedService::candidates()` et `VisiteurController::posts()` **excluent** les publications d'annonce, pour
  qu'elles n'apparaissent jamais deux fois ni plus bas ; `FeedController::index` et `VisiteurController::home` passent
  `$epingle`, affiché en tête de `feed/index.blade.php` et de `visiteur/home.blade.php`. Les visiteurs sans compte la
  voient aussi.
- `components/post-card.blade.php` : mention **« Épinglé par Attasa »** dans l'en-tête, à côté de « Sponsorisé ».
- `partials/announcements.blade.php` : le bandeau ne montre plus que les annonces **non épinglées** (informations de
  service), donc aucun doublon.
- 12 clés anglaises ajoutées ; 1 test ajouté dans `tests/Feature/ModerationTest.php`
  (`test_une_annonce_avec_photo_devient_la_premiere_publication_du_fil`).

**Vérifié dans un vrai navigateur** : l'administrateur diffuse « Meilleur membre du mois » avec une photo → la case
« épingler » se coche seule, la liste admin affiche la vignette et « Première publication du fil » ; le fil d'un membre
montre la carte en premier, une seule fois, avec la photo, la mention « Épinglé par Attasa » et les boutons habituels
(J'aime, Commenter, Partager).

**À savoir** : la période terminée (ou l'annonce désactivée), la publication quitte la tête du fil mais reste
accessible par son lien ; elle n'est supprimée que si l'annonce est supprimée.

**Flèche de retour sur toutes les pages** (même session) : `resources/views/partials/retour.blade.php`, inclus par
`layouts/app.blade.php` juste avant le contenu. Bouton rond, opaque, avec l'icône `arrow-left` (ajoutée à
`resources/icons.php`) et le mot « Retour » (masqué sous 420 px). Il n'apparaît pas sur les 5 onglets principaux
(fil, reels, lives, marketplace, amis) ni sur les écrans immersifs qui ont déjà leur propre retour
(`watch/fil`, `watch/show`, `reels/index`, `reels/create`, `lives/*`, `stories/create`, `messages/show`) :
ces vues déclarent `@section('no_back', true)`. Avec JavaScript (`resources/js/app.js`, délégation sur `[data-back]`),
le clic revient à l'écran précédent comme le bouton du téléphone ; sans JavaScript, le lien mène à la page d'origine
(en-tête `Referer`, **jamais** `url()->previous()` que les appels d'arrière-plan `/calls/pending` et
`/notifications/count` faussent) ou, à défaut, au niveau au-dessus dans l'adresse. Styles : `.page-retour` et
`.btn-retour` dans `resources/css/app.css`. Test : `InterfaceSoigneeTest::test_une_fleche_de_retour_sur_les_pages_interieures`.

### 2027-02-04 — Durée de visionnage mesurée + rémunération par abonné (réglable en administration)

Les statistiques comptaient les **vues** mais aucune **durée**. Il manquait la base d'une monétisation
« à l'audience réelle ». Les deux sont en place.

**Mesure.** Nouveau module `resources/js/watch-time.js` : il suit tout lecteur portant
`data-watch-post="<id>"` (carte de publication, lecteur audio, environnement vidéo `/videos/{post}`,
page Watch) et n'additionne que le temps **réellement joué** — pas en pause, pas onglet caché, pas le
simple défilement. Envoi par paquets toutes les 20 s et au départ de la page (`sendBeacon`).
`POST /temps-de-lecture` (visiteurs compris) → `App\Services\WatchTimeService` agrège dans la nouvelle
table `media_watch_stats` (une ligne par publication et par jour : `seconds`, `member_seconds`, `plays`,
`kind` video/audio). Garde-fous : le temps de l'auteur sur son propre contenu n'est **jamais** compté,
au plus 2 h par personne/publication/jour, et le temps des visiteurs sans compte est enregistré mais
**exclu** de la rémunération.

**Affichage.** Modale de statistiques d'une publication : bloc « Durée de visionnage » (temps total,
minutes, moyenne par lecture, lectures, minutes des membres). Espace créateur `/creator` : minutes de
vidéos, minutes d'audios, vidéos publiées. Profil : ligne « X minutes de visionnage » visible du
**titulaire du compte seulement**, qui renvoie vers l'espace créateur.

**Rémunération par abonné.** `CreatorEarningsService::accrueFollowers` verse `rate_per_follower` XOF par
abonné **nouveau** (`creator_programs.followers_paid` ne recule jamais : un abonné qui revient n'est pas
payé deux fois), et seulement quand **les deux seuils** sont atteints : abonnés ≥ `follower_min` ET
minutes des membres ≥ `follower_min_minutes`. Versement sur le portefeuille (source `followers`),
inscrit en charge plateforme `gains_createurs` comme les gains de vues. Tourne avec `creator:accrue`
(scheduler, 03 h 30).

**Réglages (Administration → Finances → « Taux », appliqués sans redéploiement)** : gain pour 1000 vues,
**gain par abonné** (1 XOF), **abonnés minimum** (1 000), **minutes de visionnage minimum** (1 000).
Stockés dans `finance.rates` via `FinanceRates`, donc modifiables à tout moment.

Tests : 2 ajoutés dans des fichiers existants (`StatistiquesPublicationTest`, `PubliciteEtGainsTest`).

Au passage : `MessagerieGroupesTest::test_les_amis_sont_proposes_sans_les_bloques_ni_les_suspendus` tombait
de temps en temps en CI (une fois sur PostgreSQL le 2026-12-25). Cause : la recherche porte aussi sur le nom
et l'identifiant, et Faker pouvait tirer un nom contenant « Zoe ». Les noms du test sont maintenant fixés.

### 2027-02-03 (suite 4) — Les statuts sont publics par défaut et vus de tous

Un statut partait en « Mes amis » (valeur par défaut de `StoryController@store` et du formulaire), et le
bandeau d'accueil ne montrait que les statuts de ses amis : sur un réseau jeune, personne ne voyait rien.

- Valeur par défaut à la publication et dans le formulaire : **public** (« Public (tout le monde) » en tête
  de la liste). Les choix « Mes amis » et « Moi uniquement » restent disponibles.
- `FeedService::computeStories` montre maintenant : les siens, ceux des amis **et des abonnements**
  (public/amis), et **tous les statuts publics de la plateforme**. Hors blocages et comptes en sourdine,
  bornés aux `feed.stories_max` (150) plus récents. L'ordre reste lisible : moi, mes proches, puis les
  autres ; les non vus devant.
- Le bandeau se rafraîchit au plus tard 45 s après la publication (cache par membre, déjà en place).

Non traité, à décider : les visiteurs **sans compte** ne voient toujours pas de bandeau de statuts
(les routes `/stories/*` sont derrière l'authentification).

### 2027-02-03 (suite 3) — Lecture automatique rétablie, et l'installation proposée aux seuls non-équipés

**Les vidéos ne démarraient plus du tout.** Cause : tous les comptes créés avant aujourd'hui ont
`data_saver = true` (c'était la valeur posée à l'inscription), et `resources/js/video-feed.js` coupait
toute lecture automatique en mode économie. Le mode économie n'agit plus sur la lecture automatique :
il garde `preload="none"`, les images allégées et le fil plus court. Vérifié au navigateur avec un
compte `data_saver = true` : la vidéo démarre seule, s'arrête et se tait quand on la dépasse, repart à
la seconde près quand on revient. Les vidéos de moins d'une minute tournent désormais en boucle.

**Invitation à installer** : plus jamais affichée à qui a déjà l'application.
- Le manifeste déclare `related_applications` : dans un navigateur, `getInstalledRelatedApps()` signale
  l'application installée et le bandeau ne s'affiche pas.
- L'application Android ouvre le site avec `?appv=<versionCode>` (adresse de lancement, `AndroidManifest.xml`).
  Le site compare ce numéro à `config('installers.android.version_code')` : égal ou supérieur, rien ne
  s'affiche ; inférieur ou absent (ancienne version), un bandeau « Mise à jour disponible » propose l'APK,
  repoussable trois jours.
- `public/apps/Attasa.apk` est donc reconstruit en **versionCode 28** (126 ko, mêmes clé et paquet).

**À chaque nouvel APK** : construire avec un `VERSION_CODE` plus grand, remplacer `public/apps/Attasa.apk`,
et porter le même numéro dans `config/installers.php` (`android.version_code`), sinon la mise à jour
n'est jamais proposée.

### 2027-02-03 (suite 2) — APK Android construit, signé et servi par le site

- Clé de signature créée (RSA 4096, alias `attasa`) et remise au propriétaire ; **elle n'est pas dans le dépôt**.
  Empreinte SHA-256 : `9D:E8:AA:…:48:1B`, valeur par défaut de `ANDROID_SHA256_FINGERPRINTS` dans
  `config/installers.php` (information publique, publiée dans `/.well-known/assetlinks.json`).
- APK construit ici (SDK Android 35 installé dans le conteneur, `gradle assembleRelease bundleRelease`) :
  **126 ko**, `com.attasabook.app`, versionCode 27, versionName 1.0.0, signatures v1+v2 vérifiées.
- Il n'a pas pu être attaché à la release GitHub (le mandataire de la session refuse l'envoi de fichiers binaires
  et l'écriture des secrets Actions). Il est donc **posé dans le dépôt** : `public/apps/Attasa.apk`, servi par
  le site (`location /apps/` dans `docker/nginx.conf`, type `application/vnd.android.package-archive`).
  `config/installers.php` prend le fichier local avant la release GitHub ; la page `/installer` affiche son poids
  et prévient qu'une installation par-dessus l'ancienne version est une mise à jour.
- Rien n'est désactivé : l'installation depuis le navigateur (PWA) reste proposée à côté de l'APK.

**Pour publier une nouvelle version de l'APK** : reconstruire avec un `versionCode` plus grand, remplacer
`public/apps/Attasa.apk`, commiter, déployer. Ou, une fois les 4 secrets Android enregistrés sur GitHub,
laisser le workflow « Applications » le faire.

### 2027-02-03 (suite) — Les vidéos du fil jouent toutes seules, avec le son, et reprennent où elles s'étaient arrêtées

Demande du propriétaire après la baisse de consommation : la lecture automatique façon TikTok doit rester
la règle. Dans `resources/js/video-feed.js` :
- le son est **actif par défaut** (le haut-parleur ne sert plus qu'à le couper, et ce choix est retenu) ;
  comme les navigateurs refusent le son avant tout contact, la vidéo démarre muette puis retrouve le son
  au premier toucher, clic ou touche ;
- la vidéo qu'on dépasse s'arrête et se tait, celle qui arrive démarre : une seule à la fois ;
- la position de chaque vidéo est retenue par adresse (`positions`), car avec `preload="none"` le navigateur
  remet `currentTime` à zéro : une vidéo revue repart là où elle s'était arrêtée, jamais du début ;
- la lecture automatique n'est coupée que si la personne l'a demandé (mode économie du compte ou
  économiseur de données du téléphone) ; une connexion simplement lente ne la coupe plus ;
- un nouveau compte ne démarre plus en mode économie (`AuthController`) : il verrait sinon un fil muet et figé.
  Le bandeau qui propose le mode reste en place pour qui veut économiser.

Vérifié au navigateur (fil et reels) : vidéo A joue avec le son → on descend, A s'arrête, B joue avec le son →
on remonte, A reprend à 3,3 s au lieu de 0. Suite complète : 1101 tests verts.

### 2027-02-03 — Consommation de données divisée par six (retour des utilisateurs : « les MO coûtent trop cher »)

**Fait et déployé** (commit `8d40bf9`) — mesures faites au navigateur, écran mobile, membre connecté :

| Page | Avant | Après |
|---|---|---|
| Fil (1re ouverture) | 6 545 ko / 40 requêtes | 1 078 ko / 19 requêtes |
| Fil, HTML seul (compressé) | 146 ko | ~70 ko |
| Reels | 5 280 ko | 1 200 ko |
| Marketplace, Messagerie, Portefeuille | ~825 ko | ~781 ko |

Ce qui a changé :
- **Icônes** : les 611 `<svg>` recopiés dans la page sont remplacés par une planche unique
  (`resources/views/partials/icon-sprite.blade.php`, 105 symboles) + `<use href="#i-…">`, et les attributs
  de dessin sont passés dans la classe CSS `.ico`. HTML du fil : 854 ko → 727 ko bruts, 146 → 80,6 ko compressés.
- **Images allégées à la taille affichée** : `media_apercu()` (`app/Support/helpers.php`) + route publique
  `GET /apercu/{taille}/{chemin}` (`MediaApercuController`) fabriquent une fois une version WebP
  (avatar 256 px, vignette 480 px, moyen 1080 px, qualité 72) puis redirigent vers le fichier du disque média.
  Exemple réel : un avatar de 48 ko tombe à 2,9 ko. L'existence du dérivé est mise en cache 6 h.
  Les modèles (User, Page, Group, Event, Conversation, StoryHighlight, PostMedia, MarketplaceImage) renvoient
  ces adresses ; `avatar_complet_url` garde l'original.
- **Vidéos du fil** : `preload="none"` quand il y a une vignette, pas de lecture automatique si le navigateur
  signale « économiseur de données » ou une connexion 2G/3G, et le préchargement hors ligne est réservé au Wi-Fi.
- **Fil** : 8 publications par page au lieu de 15 (5 en mode économie).
- **Mode économie par défaut** pour tout nouveau compte, et bandeau unique (`partials/economie-prompt.blade.php`)
  qui le propose aux comptes déjà créés (« Plus tard » = sept jours).
- **Sondages espacés** en mode économie (`window.attasaEconomie()`) : cloche 90 s → 300 s, appels entrants 15 s → 60 s,
  membres connectés d'un groupe 60 s → 180 s. L'invite d'installation ne charge plus l'icône de 42 ko sur chaque page.
- **nginx** : `/storage/` en cache 1 an immuable, gzip niveau 6 dès 256 octets, manifeste et wasm compressés.
- **Applications** : le job « Publication » du workflow Applications publie désormais ce qui a été construit même
  si une plateforme échoue (le runner macOS a été annulé sur l'exécution 51631916969, ce qui bloquait tout).

**Reste à faire** : relancer `apps.yml` sur l'étiquette v1.0.0 pour attacher les fichiers à la release
(macOS à surveiller), et fournir les 4 secrets de signature Android (`ANDROID_KEYSTORE_BASE64`,
`ANDROID_KEYSTORE_PASSWORD`, `ANDROID_KEY_ALIAS`, `ANDROID_KEY_PASSWORD`) pour l'APK/AAB signés.

**Par où commencer** : `docs/PASSATION.md`, puis vérifier le poids des pages avec un navigateur sur le fil.

### 2027-02-02 — Traduction anglaise complète de l'interface

**Fait et poussé** (commit à la fin de l'entrée) :

- **Interface traduite en anglais, de bout en bout.** `lang/en.json` contient ~2 520 traductions. Tous les textes des
  vues Blade (165 fichiers) passent par `__()` : textes affichés, `placeholder`, `title`, `alt`, `aria-label`,
  libellés des tableaux PHP (`@php $tabs = [...]`), attributs des composants (`<x-empty :text="__('…')">`,
  en `:attr` pour éviter le double échappement) et morceaux de phrases autour des montants et des compteurs.
- **Textes du navigateur (Alpine + JavaScript)** : `window.trad()` est défini dans les trois gabarits
  (`layouts/app|guest|public`) et le dictionnaire est servi par la route publique `GET /i18n/{locale}.js`
  (cache 24 h, chargé seulement quand la langue n'est pas le français). 255 libellés et messages de
  `resources/js/*.js` et des attributs Alpine passent par `trad('…')`.
- **Catégories et listes de référence** traduites à l'affichage : centres d'intérêt (`config/targeting.php`),
  catégories et états du Marketplace, types et statuts des offres d'emploi, humeurs du composeur.
- **Paramètres → Langue** propose désormais « Français » et « English » (la mention « traduction partielle »
  est retirée) ; le choix se fait par compte, et un visiteur reçoit sa langue de navigateur (`SetLocale`).
- **Tests** : `tests/TestCase.php` envoie `Accept-Language: fr-FR` (le client de test annonçait « en-us », ce qui
  faisait rendre l'interface en anglais) ; 6 assertions passent à l'apostrophe échappée (`&#039;`) puisque les textes
  traduits sortent de `{{ }}` ; `RoutesProtegeesTest` connaît la nouvelle route publique `i18n/{locale}.js`.
  Suite complète : 1100 tests verts.

**Vérifié** : suite PHPUnit complète, `npm run build`, et contrôle au navigateur avec un compte en anglais
(fil, Marketplace, Paramètres, Reels, portefeuille) : plus aucun texte d'interface en français.
Ce qui reste en français est du contenu de la base (noms, anciens libellés de transactions).

**Installateurs v1.0.0** : le workflow « Applications » a été lancé à la main
(`gh workflow run apps.yml --ref master`, exécution 51619695948) ; les trois installateurs de bureau sont
construits et téléchargeables depuis la page de l'exécution (Windows 116 Mo, macOS 214 Mo, Linux 219 Mo,
version 1.0.0 déjà inscrite dans `installers/desktop/package.json`). Pas d'artefact Android : sans les secrets
de signature, le travail ne produit qu'une compilation de débogage.

**Reste** : la release GitHub **v1.0.0** n'est toujours pas créée — la session ne peut pas pousser de tag
(`git push origin refs/tags/v1.0.0` → HTTP 403) ni créer la référence par l'API. L'AppImage et le .deb Linux se
construisent bien (`cd installers/desktop && npm run dist:linux`). Pour l'APK/AAB signé, il manque les 4 secrets
de signature Android (`installers/android/make-keystore.sh`, puis GitHub → Settings → Secrets → Actions).

### 2027-02-01 — Boost des annonces, galerie directe, recherche du contenu adulte, bilan

**Fait** (à déployer avec le commit de cette entrée) :

- **Booster une annonce Marketplace** : le bouton est maintenant sur chaque annonce en ligne dans
  « Mes annonces » (`/marketplace/selling`) et plus seulement au fond de la page de l'annonce ; pendant la
  diffusion il devient « Recharger le boost » et le bandeau du formulaire indique ce qui reste
  (nouvelle route `GET /marketplace/{listing}/boost/en-cours`, `AdController::boostListingEnCours`).
  Vérifié au navigateur : 300 XOF puis 500 XOF → un seul boost, 800 XOF, 2 880 min, `topups_count` 1.
- **Galerie ouverte directement** : toucher Photo ou Vidéo (raccourcis du fil, onglets du composeur,
  boutons de `/stories/create`) ouvre la galerie de l'appareil sans étape intermédiaire
  (`composer.choisirOnglet()` dans `resources/js/app.js`, `storyCreate()` dans la vue des stories).
  **Sélection multiple** partout : plusieurs photos, plusieurs vidéos, et pour les stories une story
  par fichier (envoyées l'une après l'autre, la légende sur la première). L'audio garde le
  gestionnaire de fichiers, comme demandé.
- **Contenu réservé aux adultes et recherche** : la règle ne change pas (jamais public, jamais pour un
  visiteur), mais un mot-clé explicite affiche désormais une carte « Des contenus réservés aux adultes
  correspondent à cette recherche » avec l'activation 18+ en un clic ; une fois activé, ces contenus
  sortent dans les résultats et une ligne le rappelle (`SearchController`, `search/index.blade.php`).
- **Partager une publication dans ma story** (nouveau, façon Facebook) : `stories.shared_post_id`
  (migration additive), carte cliquable dans le lecteur de stories, refus si le contenu est réservé
  aux adultes.
- **Corrections trouvées en parcourant toutes les pages** (121 pages ouvertes une à une) :
  retour de paiement sans référence → le portefeuille avec un message, au lieu d'une page 404 ;
  `/jobs/create` sans page d'entreprise → conduit vers la création de page, au lieu d'un 403 ;
  langue : l'arabe était proposé sans aucun fichier de traduction, il est retiré, et l'anglais est
  annoncé comme partiel.

**Ce qui reste (bilan complet dans la réponse du 2027-02-01)** :

- Traduction : l'interface est écrite en français ; `lang/en` ne couvre que connexion, erreurs et fil.
  Traduire réellement l'application est un chantier à part (≈ 90 vues).
- Mode économie de données : coupe la lecture automatique et le préchargement, mais ne sert pas encore
  d'images allégées (il faut des variantes d'images à la volée).
- Release GitHub `v1.0.0` des applications Android et bureau : à créer par le propriétaire.
- Sous-titres automatiques et traduction d'une publication : non implémentés (service externe payant).

### 2027-01-31 — Boost cumulatif, formulaire de boost complet, sujets, vocaux, économie de données

**Fait et déployé** (commit `3d66ae3`, CI verte, 4 applications `running:healthy`) :

- **Boost cumulatif** : rebooster une publication déjà boostée n'est plus refusé. L'argent est prélevé, la
  durée s'ajoute au temps restant et le budget au budget en cours (48 h lancées, 24 h restantes, + 48 h
  → 72 h). C'est le même boost qui continue (`post_boosts.topups_count`), la recette enregistrée suit le
  total encaissé. Vaut aussi pour le boost d'une annonce Marketplace : pas de seconde carte dans le fil.
- **Formulaire de boost en cinq étapes** (`resources/js/boost-modal.js`, qui remplace l'ancien `openBoost`
  de `app.js`) : objectif (`AdService::OBJECTIFS`), public (pays, régions, ville, catégories de personnes,
  centres d'intérêt, sexe, âge) avec estimation vivante, nombre de personnes à toucher qui calcule le budget,
  budget et durée, récapitulatif. Si un boost tourne, un bandeau l'annonce (`/posts/{id}/boost/en-cours`) et
  le bouton devient « Recharger ce boost ». `config/targeting.php` : 38 régions dans 16 pays.
- **Sujet de publication** (`posts.category`) : choisi en écrivant, affiché sur la carte, filtre le fil
  (`/?sujet=football`). Marketplace gagne Sport et fitness, Agriculture et élevage, Alimentation, Beauté et santé.
- **Revue des fonctionnalités** — ce qui manquait, maintenant livré :
  - **Messages vocaux** dans la messagerie (un appui enregistre, un second envoie, durée affichée). Le
    conteneur `webm` d'un vocal est reconnu comme du son et non comme une vidéo (`MessageController::detectType`).
  - **Mode économie de données** (`users.data_saver`) : aucune vidéo ne démarre seule, rien n'est préchargé,
    `preload="none"` dans le fil. Réglage dans Paramètres → Mode hors ligne et bascule depuis la pastille réseau.
  - **Publications programmées** : le socle existait (`posts.published_at`, notification retardée), l'écran
    manquait. Date et heure au moment d'écrire ; avant l'heure, seul l'auteur voit sa publication.
  - **Recherche** : onglets Vidéos, Événements et Emplois ajoutés.
- Migrations additives : `2027_01_30_090000_boost_cumulatif_et_objectif`, `2027_01_31_090000_mode_economie_donnees`.
- Vérifié : suite complète **1097 tests / 7635 assertions**, et au navigateur (mobile 420×880) le formulaire
  de boost, le rechargement (un seul boost, 1 300 XOF, 4 jours), le sujet Sport, le badge « Paraîtra le… »,
  le vocal reçu avec sa durée, l'économie de données (1 vidéo qui joue → 0) et les quatre onglets de recherche.

**Ce qui reste**

- Release GitHub `v1.0.0` (applications Android et bureau) : à créer par le propriétaire, ce bac à sable ne
  peut pas pousser de tag ni écrire sur l'API des releases.
- Le mode économie de données ne réduit pas encore la taille des images servies (il évite le préchargement
  et la lecture automatique) : une version allégée des photos serait le prochain gain.

**Où reprendre** : poursuivre la revue par module (lives, Attasa Pay, groupes) avec le même tri « fait /
partiel / manquant », en complétant d'abord ce qui est partiel.

### 2027-01-30 — Marketplace sans saisie, contenu réservé aux adultes, vidéos qui se tiennent

**Fait et déployé** (commit `166a8cb`) :

1. **Marketplace — on ne tape plus rien pour écrire au vendeur.** Sur la fiche d'une annonce, « Écrire au vendeur »
   déplie une liste de questions toutes prêtes (`MarketplaceListing::questionsRapides()`) : disponibilité, état,
   dernier prix (la question change selon `price_negotiable`), lieu (le nom de la ville est repris), livraison…
   Toucher une question l'envoie telle quelle et ouvre la conversation ; « Écrire mon propre message » ouvre la
   conversation vide (`ouvrir_seulement`). Les mêmes pastilles défilent au-dessus du clavier dans la conversation,
   côté acheteur seulement. Style `.quick-ask` dans `resources/css/app.css`.

2. **Contenu réservé aux adultes** (`app/Services/ContenuAdulte.php`, migration `2027_01_29_090000`) : n'importe qui
   publie, mais dès que le texte est repéré comme intime/sexuel (liste de mots, détection au mot entier), ou que
   l'auteur coche la case, ou qu'un modérateur choisit « Réserver aux adultes », la publication passe
   `posts.is_sensitive`. Conséquences, toutes centralisées dans `ScopesPostVisibility` :
   jamais dans `publicToAll()` (donc invisible aux visiteurs sans compte, jamais indexée), jamais dans le fil,
   les hashtags, la recherche, les profils, les pages, les groupes ni les reels de quelqu'un qui n'a pas activé
   ce centre d'intérêt (Paramètres → Confidentialité, `users.adult_opt_in` + `adult_confirmed_at`) ; l'auteur la voit
   toujours ; par lien direct, un avertissement (`feed/contenu-adulte.blade.php`, `noindex`) précède l'affichage.
   Aucune notification « X a publié », aucun boost possible (422), voile sur le média dans la carte.
   **Ce que cela ne remplace pas** : une vraie vérification d'âge, et une modération humaine pour tout ce qui
   impliquerait un mineur ou une personne non consentante. À surveiller aussi : les règles de Google Play (TWA)
   et celles des passerelles de paiement.

3. **Vidéos** (`resources/js/video-feed.js`, nouveau) : une seule vidéo joue à la fois, celle qui est à l'écran ;
   elle s'arrête dès qu'on la dépasse et reprend **où on l'avait laissée** quand on revient dessus ; un bouton
   haut-parleur coupe/rend le son et ce choix est retenu d'une vidéo à l'autre et d'une page à l'autre
   (`localStorage attasaVideoSon`) ; rien ne joue quand l'onglet est caché. Une pause demandée à la main est
   respectée (la vidéo ne repart pas toute seule).
   **Environnement vidéo** : toucher une vidéo ouvre `/videos/fil/{post}` (`watch.fil`, `WatchController@fil`) —
   plein écran, une vidéo par écran, défilement calé, rien que des vidéos, en commençant par celle qu'on a touchée ;
   toucher met en pause, retoucher relance ; bouton son et bouton de retour. Le contenu réservé aux adultes
   n'y entre pas.

**Vérifié** : PHPUnit complet au vert ; `npm run build` ; au navigateur (mobile 420×820) — les 8 questions adaptées
puis l'envoi en un toucher et la conversation ouverte ; le voile adulte et l'avertissement ; une seule vidéo qui joue,
l'arrêt au défilement, la reprise au retour, le son qui suit d'une page à l'autre, l'ouverture de l'environnement
vidéo au toucher et le défilement vidéo par vidéo.

**Reste** : la release GitHub `v1.0.0` (applications Android et bureau) ne peut être créée que par le propriétaire
du dépôt ; une modération humaine du contenu adulte (file dédiée) reste à organiser.

### 2027-01-29 — Boost : le paiement EST la recette, en entier et tout de suite

**Décision du propriétaire** : « à partir du moment où il paye, le paiement déclenche la publication de la
campagne directement, et donc ce qui est prélevé chez lui devient en même temps une recette ». Le boost est
automatique : personne ne valide les boosts un par un.

**Démarrage automatique : déjà en place, vérifié.** `AdService::createBoost` appelle `passesAutomaticChecks`
puis `approveBoost(auto: true)` dans la foulée du débit. Le réglage `ADS_BOOST_AUTO` vaut `true` par défaut et
la case « démarrage automatique » est cochable dans Administration → Finances. Vérifié au navigateur :
le paiement répond `201` et le boost est `active` immédiatement, sans aucune intervention.

**Règle comptable changée** dans `AdService::inscrireRecette` : la recette d'un boost ou d'une campagne est
désormais le **budget entier dès le paiement**. Si le boost est arrêté avant d'avoir tout diffusé, la part
rendue à l'annonceur (références `ADREFUND-`) vient **en déduction** de cette recette. Avant, seule la part
diffusée comptait et le reste figurait comme « détenu ».

**Conséquence sur la séparation** : les budgets de boost ne figurent plus dans « Total dû aux membres » —
les y laisser aurait compté la même somme deux fois, en recette et en dette. Le montant non encore diffusé
reste affiché juste en dessous, pour information, car il serait rendu en cas d'arrêt anticipé.

**Migration `2027_01_28_100000_recette_boost_integrale.php`** : remet les écritures déjà inscrites à cette
règle (budget entier en recette, moins le remboursement effectué). Elle ne crée ni ne supprime aucune ligne.

**Vérifié au navigateur** : un boost de 800 XOF payé apparaît aussitôt au journal — « payé 800, reversé 0,
gardé 800 » — et la catégorie Boosts est passée de 340 à 2 025 XOF de recettes après recalcul des anciens.
Suite PHPUnit complète, `npm run build`, CI GitHub, 4 applications Coolify en `running:healthy`.

**Commit** : `7974335`.

### 2027-01-28 — Recensement de toutes les entrées d'argent et séparation recettes / argent des membres

**Demandé** : recenser toutes les sources d'entrée d'argent, de reversement et de commission, vérifier que tout
est en place selon la logique « l'argent des membres n'est pas une recette », corriger ce qui manque.

**Recensement des flux** (tout passe par `wallets` et `wallet_transactions`) :

| Flux | Mécanisme | Au registre |
|---|---|---|
| Recharge par passerelle | `TopupService` → crédit du portefeuille | Non, et c'est juste : c'est l'argent du membre |
| Cadeaux de live, pourboires, étoiles, abonnements de pages | `Wallet::transfer` | Oui |
| Transfert entre membres | `Wallet::transfer`, commission nulle | Oui |
| Boost, campagne publicitaire | débit puis `inscrireRecette` | Oui, dès le lancement |
| Vente Marketplace | séquestre puis libération | Oui (corrigé) |
| Billet d'événement | débit puis règlement | Oui (corrigé) |
| Frais de retrait | `WithdrawalService` | Oui |
| Crédit offert par l'administration | `FinanceController@grantCredit` | Oui, en charge |
| Gains créateurs (vues) | `CreatorEarningsService` | **Non → corrigé** |

**Quatre défauts trouvés et corrigés**
1. **Les gains versés aux créateurs n'étaient nulle part.** La plateforme crédite les créateurs à la vue, de sa
   poche, sans aucune écriture : sa plus grosse dépense récurrente était invisible et le résultat surévalué.
   Nouvelle catégorie de charge `gains_createurs`, inscrite à chaque versement.
2. **Une vente Marketplace sans commission ne laissait aucune trace** (`if ($o->commission > 0)`), de même pour
   un billet d'événement. Écriture désormais systématique.
3. **Un achat ou un billet remboursé ne laissait aucune trace non plus** : l'écriture dit maintenant que le
   membre a payé puis tout récupéré (payé = reversé, gardé = 0).
4. **Bogue dans la page Comptabilité livrée la veille** : les charges sont enregistrées en négatif, et le
   résultat faisait `recettes − charges`, donc les ADDITIONNAIT. 1 000 de recettes et 500 de charges donnaient
   1 500 au lieu de 500. Corrigé, avec un test qui vérifie le signe.

**Séparation demandée, en haut de la page Comptabilité** — « Ce qui appartient à Attasa, et ce qui ne lui
appartient pas » : la caisse réelle (encaissé par les passerelles moins les retraits payés), ce qui est dû aux
membres (portefeuilles, séquestre, budgets de boost non consommés, retraits en attente) et la différence,
« Disponible pour la plateforme ». Un avertissement s'affiche si cette différence devient négative, avec ses
trois causes possibles. Les gains comptables cumulés sont rappelés à côté, car ce n'est pas la même chose.

**Point de méthode, à garder en tête** : le budget d'un boost est encaissé dès le lancement mais n'est une
recette qu'à mesure de sa diffusion, parce que la part non consommée est **remboursée** à l'annonceur
(références `ADREFUND-`). La colonne « payé par les membres » montre le budget retenu, « gardé par Attasa » la
part réellement acquise.

**Vérifié** : suite PHPUnit complète, `npm run build`, CI GitHub, déploiement Coolify des 4 applications en
`running:healthy`. Au navigateur : les trois cases de la séparation, l'avertissement, la catégorie « Gains
versés aux créateurs » et le résultat au bon signe.

**Commit** : `df595a4`.

### 2027-01-27 — Frais de retrait réglables : le formulaire des taux était bloqué par le navigateur

**Demandé** : pouvoir fixer soi-même le pourcentage des frais de retrait dans l'administration.

**Constat** : le champ « Frais de retrait (%) » existait déjà (Administration → Finances → « Taux de commission
et retraits »), mais **le formulaire ne pouvait pas être enregistré du tout**. Plusieurs champs portaient un
« pas » rond (`step="5"`, `"50"`, `"100"`, `"1000"`, `"12"`) alors que la valeur en vigueur ne tombait pas sur
cette grille : `ads_cpc` valait 60 avec un pas de 5 à partir de 1, donc les seules valeurs acceptées par le
navigateur étaient 1, 6, 11… 56, 61. Chrome refusait silencieusement l'envoi du formulaire entier — clic sans
effet, aucun message. **Aucun taux n'était modifiable depuis la mise en ligne de ces champs.**

**Corrigé** : `step="any"` sur les champs décimaux (pourcentages, CPM, CPC) et `step="1"` sur les champs entiers.
Les bornes `min`/`max` restent, et le serveur valide de toute façon chaque valeur (`FinanceRates::validationRules`).

**Garde-fou permanent** : `AdminFinancesRevueTest::test_le_formulaire_des_taux_reste_enregistrable_dans_un_navigateur`
lit le HTML rendu et échoue si un champ porte un pas qui rendrait sa propre valeur invalide. Vérifié : en
remettant `step="5"` sur `ads_cpc`, le test échoue bien avec « ads_cpc (valeur 60, pas 5) ».

**Vérifié au navigateur, bout en bout** : l'administrateur règle les frais à 2,5 % → « Taux enregistrés » et la
valeur est relue après rechargement ; un membre demande 10 000 XOF → frais 250, net 9 750 ; l'administrateur
marque le retrait payé → la Comptabilité affiche « Frais de retrait | 1 opération | payé 10 000 | reversé 9 750 |
gardé 250 » et la référence `WDR…` apparaît au journal.

**À savoir** : les frais restent à **0 %** en production tant que le propriétaire n'a pas saisi son pourcentage
(maximum autorisé : 20 %). Le montant est arrondi au multiple de 5 XOF le plus proche.

**Commit** : `8504a26`.

### 2027-01-26 — Comptabilité : toute dépense d'un membre est encaissée et visible (S3 + S4)

**Signalé** : la mention « Sponsorisé » doit être dans l'en-tête de la publication, comme sur Facebook ;
et l'administration ne montrait pas l'encaissement des frais de boostage — « toutes les dépenses des
utilisateurs doivent être encaissées par la plateforme […] sous une section recette. Mets en place une comptabilité. »

**Mention « Sponsorisé » (S3)**
- Déplacée du bandeau au-dessus de l'en-tête vers la ligne sous le nom de l'auteur, avant la date,
  exactement comme Facebook (`components/post-card.blade.php`). Style `.ad-label` en casse normale.

**Audit des mouvements d'argent**
Trois trous trouvés, chacun comblé :
1. `Wallet::transfer` n'écrivait au registre **que si la commission était supérieure à zéro** : un paiement
   intégralement reversé au créateur n'apparaissait nulle part. L'écriture est désormais systématique.
2. Les **frais de retrait** (`withdrawal.fee_percent`) étaient gardés par la plateforme sans aucune écriture.
   Nouvelle source `frais_retrait`, inscrite quand le retrait est **réellement payé** (jamais à la demande,
   qu'un refus rembourse intégralement) — dans `markPaid()` et dans `settleFromGateway()`.
3. Les **boosts et campagnes** n'étaient comptabilisés qu'à la consommation : le budget débité du portefeuille
   au lancement n'était visible nulle part. L'écriture est maintenant créée **au lancement**.

**Registre comptable**
- `PlatformRevenue::inscrire()` : une seule écriture par référence, complétée au fil du temps plutôt que dupliquée.
  Pour un boost : `gross` = budget retenu, `commission` = consommé, `payee_amount` = reliquat rendu.
- `AdService::inscrireRecette()` réécrit l'écriture seulement si un montant a changé : `ads:settle` peut passer
  toutes les cinq minutes sans créer de lignes.
- Migration `2027_01_25_120000_comptabilite_boosts_existants.php` : crée l'écriture manquante de chaque boost et
  campagne antérieurs (budget retenu, consommé, remboursé), sans doublon ; `down()` ne supprime rien — un registre
  ne se réécrit pas.

**Administration → Comptabilité** (`/admin/comptabilite`, `ComptabiliteController`)
- Périodes : aujourd'hui, 7 jours, ce mois, 90 jours, depuis le début.
- Résultat : payé par les membres, reversé aux membres, recettes, charges, résultat.
- Recettes par catégorie : opérations, payé, reversé, gardé par Attasa (les crédits offerts sont marqués « charge »).
- Trésorerie : recharges encaissées par passerelle, retraits payés, frais gardés, solde des mouvements.
- Argent détenu pour les membres : soldes des portefeuilles, séquestre Marketplace, budgets de boost non consommés,
  retraits en attente — avec le total dû.
- Contrôle des écritures : signale toute écriture qui reverse ou garde PLUS que ce qui a été payé (un bogue), et
  rappelle la somme encore détenue, ni reversée ni consommée.
- Journal paginé et export CSV (point-virgule, BOM UTF-8) de la période.
- Liens depuis le tableau de bord d'administration et la page Finances.

**Vérifié** : suite PHPUnit complète, `npm run build`, CI GitHub, déploiement Coolify des 4 applications en
`running:healthy`, migration passée en production. Vérification au navigateur : en-tête
« Hôte Test · Sponsorisé · il y a 3 heures », page Comptabilité avec ses quatre blocs et « Aucun écart ».

**Commit** : `c5dd097`.

**Reste** : la publication de la version `v1.0.0` (applications Android et bureau) attend toujours le propriétaire
du dépôt. Les frais de retrait sont réglés à 0 % par défaut (`WITHDRAWAL_FEE_PERCENT`) : tant qu'ils y restent,
la catégorie « Frais de retrait » reste vide, ce qui est normal.

### 2027-01-25 — Vues des visiteurs comptées, boosts marqués « Sponsorisé » et frais traçables (S1 + S2)

**Signalé** : « 13 personnes ont vu la vidéo, mais les statistiques affichent 0 » ; un boost payé n'apparaissait
nulle part — ni mention « Sponsorisé » sur la publication, ni trace du paiement en administration.

**Vues fiables (S1)**
- `post_impressions` accepte désormais les visiteurs sans compte : colonne `visitor` (empreinte d'appareil),
  `user_id` devient facultatif, index unique `(post_id, visitor, day)`
  (`2027_01_25_100000_impressions_visiteurs.php`, `match` sur le pilote pour rester compatible MariaDB).
- L'empreinte est un HMAC de (IP + navigateur + jour) avec `app.key`, tronqué à 40 caractères : non réversible,
  change chaque jour, aucune adresse conservée (`PostStatsController::empreinte()`).
- `POST /posts/impressions` sort du groupe `auth` (ajouté à `PUBLIQUES` dans `RoutesProtegeesTest`) et le
  navigateur envoie les impressions même sans compte (garde `!window.isGuest` retirée dans `resources/js/app.js`).
- Le panneau de statistiques distingue « Membres connectés » et « Sans compte », et les « Vues » affichent le total
  (membres + visiteurs), ce que montrait déjà l'œil sous la publication. Seules les vues des membres comptent dans
  les gains de créateur : `video_views_members` / `video_views_guests` le disent explicitement.

**Boosts et publicités comptabilisés (S2)**
- `posts.is_sponsored` (et l'annonce Marketplace liée) est mis à vrai au démarrage et à la reprise d'un boost,
  à faux à la pause, à l'arrêt et à la fin : la mention « Sponsorisé » de `post-card` s'affiche enfin.
  La migration `2027_01_25_110000_recettes_boosts.php` remet aussi à l'heure les boosts déjà en cours.
- Nouvelles sources de recettes : `boost_publication` et `publicite` dans `PlatformRevenue::SOURCES`.
- `AdService::inscrireRecette()` inscrit en recette la part réellement consommée (colonne `revenue_booked` sur
  `post_boosts` et `ad_campaigns` pour ne jamais compter deux fois), gross = commission, part bénéficiaire = 0,
  références `BOOST-B{id}` / `ADS-C{id}`. Appelée à la clôture et par `ads:settle` (toutes les 5 min, seuil 1 XOF
  pour ne pas créer une ligne par passage). Le passage périodique ne filtre pas sur l'état : les boosts déjà
  terminés avant la mise en service du registre sont rattrapés au premier passage, sans doublon possible.
- Administration → Finances : bloc « Boosts et publicités » (encaissé aujourd'hui / ce mois / depuis le début,
  consommé pas encore inscrit, retenu sur les boosts en cours, remboursé ce mois) avec l'explication des références.
- Administration → Pubs et boosts : par boost, retenu au départ, recette inscrite, montant à rendre ou rendu,
  et les références `ADHOLD-B{id}` / `ADREFUND-B{id}` à rechercher dans les transactions.

**Vérifié** : suite PHPUnit complète, `npm run build`, CI GitHub (4 travaux), déploiement Coolify des 4 applications
en `running:healthy`, migrations passées dans les journaux de production.

**Commits** : `b4a287d` (fonctionnalités), `1ba5aa5` (cohérence du compteur de boosts en administration)
et `f5ffa23` (rattrapage des boosts déjà terminés).

**Reste** : la publication de la version `v1.0.0` (applications Android et bureau) attend toujours le propriétaire
du dépôt — cette session ne peut ni pousser de tag, ni écrire sur l'API GitHub des releases.

### 2027-01-24 — Les abonnés : mécanisme unique, l'amitié devient un abonnement réciproque (A1)

**Fait et déployé** (commit `063b488`)

Demande du propriétaire : « chaque utilisateur, toute personne qui s'abonne à lui, on doit pouvoir compter ça,
comme sur TikTok […] la demande d'amitié doit fonctionner comme s'abonner à ; quand l'autre suit en retour,
ça compte aussi pour lui ». Choix retenu, pour qu'il n'y ait **aucune confusion** : **un seul bouton**.

1. **Un seul mécanisme : l'abonnement.** Il n'y a plus de demande d'ami à envoyer, accepter ou refuser.
   On clique « S'abonner », c'est immédiat, et le compteur de l'autre monte tout de suite.
2. **L'amitié est dérivée** : quand deux personnes sont abonnées l'une à l'autre, elles sont amies.
   La ligne dans `friendships` est créée toute seule, donc **tout ce qui dépend des amis continue
   de marcher sans changement** : confidentialité « Amis », listes d'amis, messagerie, anniversaires,
   mentions `@amis`, suggestions. Se désabonner rompt l'amitié et laisse l'autre libre de rester abonné.
3. **Le bouton, partout le même**, avec quatre états lisibles (`resources/views/components/follow-button.blade.php`
   + composant Alpine `followButton`) : **S'abonner** → **Abonné(e)** → **Suivre en retour** (quand la personne
   vous suit déjà) → **Amis** (quand c'est réciproque). Il est sur le profil, la recherche, les suggestions,
   la page Abonnés et amis, et les listes d'abonnés.
4. **Compteurs** : colonnes `users.followers_count` et `users.following_count`, tenues à jour dans la
   transaction de chaque abonnement, et recalculées quand un compte est supprimé. Affichés sur le profil
   (**abonnés · abonnements · amis**, les trois cliquables), sur la carte de visite vue **sans compte**,
   et dans les listes.
5. **Nouvelles pages** `/{membre}/abonnes` et `/{membre}/abonnements` (`profile.followers`, `profile.following`).
6. **Page « Abonnés et amis »** (`/friends`) : les onglets « Demandes » et « Envoyées » laissent la place à
   **À suivre en retour** (les abonnés que vous ne suivez pas : les suivre fait de vous des amis),
   **Mes abonnés** et **Mes abonnements**.
7. **Reprise de l'existant, sans rien perdre** (migration `2027_01_24_100000_abonnes_compteurs`) : chaque amitié
   acceptée devient un abonnement dans les deux sens ; chaque demande en attente devient un abonnement simple
   de celui qui l'avait envoyée ; les demandes en attente et refusées disparaissent ; les compteurs sont calculés.
8. **Réglage « Qui peut m'ajouter » conservé** : il ne bloque plus l'abonnement (public, comme TikTok), il décide
   désormais qui peut devenir **ami**. Le blocage coupe toujours tout dans les deux sens.
9. Notification remaniée : « X s'est abonné(e) à vous », et « … en retour : vous êtes maintenant amis » quand
   l'abonnement devient réciproque.

**Vérifié** : PHPUnit complet (**1074 tests OK**), `npm run build`, et en navigateur réel sur deux comptes :
21 abonnés → clic → **22 affichés sans recharger** et bouton « Abonné(e) » ; l'autre voit « Suivre en retour »,
clique, les deux affichent « Amis » et la ligne d'amitié existe ; page `/host1/abonnes` correcte ; un visiteur
sans compte voit « 22 abonnés » et « S'abonner ».

**Reste / prochaine étape**
- Tâche #35 (release GitHub `v1.0.0` signée Android + bureau) toujours bloquée : seule la propriétaire ou le
  propriétaire du dépôt peut créer la release.

### 2027-01-23 — Hors ligne actif (file d'attente), médias hors ligne, « Lire plus », statuts 30–90 s, boutique en direct (H3)

**Fait et déployé** (commit `376381d`)

1. **Hors ligne actif** — `resources/js/outbox.js` (nouveau) : file d'attente IndexedDB des actions faites sans réseau.
   - j'aime / réaction (une seule par publication, la dernière remplace la précédente), commentaire, **publication complète avec photos, vidéo ou audio** (les fichiers sont gardés dans IndexedDB) ;
   - envoi automatique au retour du réseau, au retour sur l'application, et toutes les 2 min ; jeton CSRF rafraîchi avant chaque envoi via `GET /session/jeton` (une page ouverte hors ligne a un jeton périmé) ;
   - une action refusée pour de bon (4xx) est retirée avec un message ; les erreurs réseau sont réessayées (5 essais max) ;
   - `offline.js` ne bloque plus ces actions : seules celles qui ne passent pas par la file affichent « cette action nécessite une connexion » (un formulaire géré par la file porte `data-offline-ok`) ;
   - l'écran montre tout de suite le résultat (réaction, commentaire marqué « en attente d'envoi ») et le retrouve au rechargement hors ligne.
2. **Pastille « En ligne / Hors ligne »** en haut à droite (`resources/views/partials/net-status.blade.php`) : état du réseau, nombre d'actions en attente, liste de ces actions, « Envoyer maintenant », volume gardé hors ligne.
3. **Médias hors ligne** (`public/sw.js`, version `attasa-v7`) :
   - une vidéo ou un audio **réellement lancé** est téléchargé en entier et reste jouable 7 jours ;
   - les **audios** sont désormais gardés comme les images et vidéos (`<audio>` repéré dans la page et dans le HTML préchargé) ;
   - une **nouvelle vidéo du fil jamais lancée** est gardée avec une requête de plage : 72 % des octets, ce qui donne **au moins 60 % de la vidéo réellement lisible** hors ligne (vérifié : 2,30 s lus sur 3,70 s). Si l'hébergeur refuse les plages, on retombe sur le téléchargement complet (aucune régression).
4. **Textes longs** : repli à 4 lignes avec **« Lire plus » / « Lire moins »** qui déploie sur place (`.post-clamp`), partout où la carte de publication est utilisée ; l'ancien lien « Voir plus » qui quittait la page est remplacé.
5. **Statuts (stories) 30 à 90 s** : photo et texte 30 s (au lieu de 5 s) ; vidéo = sa vraie durée ramenée entre 30 et 90 s, avec `loop` pour les vidéos plus courtes que 30 s.
6. **Boutique en direct (live)** — le seul vrai manque face à TikTok Live : l'hôte épingle un de ses articles du Marketplace pendant son live (menu « Plus » → « Vendre un article pendant le live »), la carte apparaît chez tous les spectateurs **et chez les visiteurs sans compte**, avec le prix et un bouton « Acheter ». Migration additive `lives.pinned_listing_id`, routes `GET /live/{live}/articles` et `POST /live/{live}/article`, signal temps réel `LiveSignal type=product`.
7. **Correction d'un bug trouvé au passage** : `createPost.reset()` écrasait l'objet `rec` et laissait `rec.zoom` indéfini — le curseur de zoom de la caméra du composeur plantait à la réouverture. Corrigé avec `Object.assign`.

**Audit du live face à TikTok** : cadeaux animés + niveaux de fan, cœurs en rafale, classement des donateurs **pendant** le live, invités multiples (20 caméras, carrés, places réservées), duels, modération (épingle, mode lent, muet, exclusion, modérateurs, coupure micro/caméra verrouillée), objectif, rediffusion, live suivant par glissement, live programmé, partage, aperçu visiteur. Tout y est ; la boutique en direct met Attasa **devant** TikTok Live sur le commerce, puisque le Marketplace est intégré.

**Vérifié** : PHPUnit complet, `npm run build`, et en navigateur réel (Playwright) : file d'attente (réaction + commentaire + publication hors ligne → tout arrive en base au retour du réseau), vidéo gardée à 60 % puis en entier, « Lire plus » (4 lignes repliées → déployé), statut à 30 s, boutique en direct vue par l'hôte et par un spectateur.

**Reste / prochaine étape**
- **Chantier « Abonnés » demandé par le propriétaire** : compter les abonnés par utilisateur façon TikTok, et faire fonctionner la demande d'amitié comme un abonnement (voir le plan en fin de session). La table `follows` et les routes `POST /users/{user}/follow|unfollow` existent déjà ; il manque les compteurs (`followers_count`, `following_count`), l'affichage sur le profil, les listes Abonnés / Abonnements, le lien amitié ⇄ abonnement réciproque et la reprise des amitiés existantes.
- Tâche #35 (publication de la release GitHub `v1.0.0` signée) toujours bloquée : seule la propriétaire ou le propriétaire du dépôt peut créer la release.

### 2027-01-22 — Profil : onglets Vidéos / Photos / Audios + live testé à 10 (H2)
- **Profil** : nouvelle barre d'onglets partagée `resources/views/profile/_tabs.blade.php` (Publications · **Vidéos** · **Photos** · **Audios** · À propos · Amis), utilisée par `profile/show` et, via l'en-tête réduit `_mini.blade.php`, par TOUTES les sous-pages (avant, Photos/Amis/À propos n'avaient aucun onglet pour revenir). Routes `profile.videos` (`/{identifier}/videos`) et `profile.audios` (`/{identifier}/audios`) dans le groupe authentifié, avant `profile.show`.
- **Vidéos** = publications du membre (`ProfileService::getPostsWithMedia`) de type `reel` ou contenant un média vidéo (vidéo directe, reel, duo, collage) + section « Lives enregistrés » (`getReplays`, rediffusions prêtes filtrées par `Live::replayVisibleTo`, page 1 seulement). **Audios** = publications contenant un audio (grille de pochettes). **Photos** : les stories en sont maintenant exclues. Confidentialité identique au reste du profil (`Post::visibleTo`, blocages → 404).
- Test : `ReelsWatchTest::test_onglets_du_profil_...` (+ 2 lignes dans `SmokeTest`). Vérifié au navigateur mobile.
- **Test de charge live à 10** (navigateur, 10 participants qui publient, LiveKit local) : tous connectés en ~30 s, 10 vidéos reçues, 8 carrés + « Voir plus (2) », « Couper les micros » → 0 micro actif, le départ d'un invité libère sa place. Pas de test sur de vrais téléphones / réseaux africains lents.
- **Reste** : l'ordre des onglets (Vidéos juste après Publications) est facile à changer dans `_tabs.blade.php` ; visiteurs sans compte : pas d'onglets de profil (inchangé).

### 2027-01-21 — Hors ligne longue durée + places réservées et affichages du live (H1)
- **Hors ligne** (`public/sw.js` v6, `resources/js/offline.js`) : ce que la personne a VRAIMENT vu (page ouverte, image affichée, vidéo lancée — écouteur `play` en capture) est gardé **7 jours** (`TTL_SEEN`), renouvelés à chaque vue ; le simplement préchargé (sections du menu, vignettes de stories) reste 1 h (`TTL`). Index média : `{ts,size,kind,seen}` ; pages : en-tête `x-attasa-seen`. Budget média 600 Mo (on évince d'abord le préchargé, puis le plus ancien déjà vu), vidéo max 150 Mo. Marche aussi pour les visiteurs : les pages `posts.show`, `marketplace.show`, `events.*`, `jobs.*`, `groups.*` ouvertes sans compte reçoivent `X-Attasa-Guest` (`MarkAuthenticatedResponses::PAGES_VISITEUR`). Le tout est toujours « réseau d'abord » : une nouvelle publication n'est visible qu'en ligne. Vidé à la déconnexion comme avant. Textes mis à jour (réglages, /installer, /offline, bandeau). Vérifié en navigateur : vidéo lancée → `seen`, coupure réseau → page et vidéo relues.
- **Lives — places** : colonne `lives.layout_slots` (JSON, migration additive `2027_01_21_100000`), `LiveStateService::stage()` (hôte puis invités invited/joined, ordre choisi, la 1re place = vedette) dans le `snapshot` et le signal `settings` ; `PUT /live/{live}/slots` (hôte seul, `LiveModerationController::slots`). Côté client `arrangeStage()` (`resources/js/live.js`) : une place RÉSERVÉE (photo + nom + « Invité(e)… ») pour chaque invité pas encore connecté — vue par l'hôte, les invités ET les visiteurs —, et pour l'hôte une place libre « + » qui ouvre l'invitation. Les clients rafraîchissent le snapshot à chaque événement `guest_*`.
- **Lives — affichage** : bouton « Affichage » (icône `i-layout`) dans la colonne de droite de l'hôte → feuille `data-layouts-sheet` : 6 affichages (Auto, Grille, Vedette, Sur le côté, Côte à côte, Incrustation) + aperçu des places (`.lv-mini`) : on touche une place puis une autre pour les échanger, « Mettre en vedette ». Un modérateur se place comme un invité (l'inviter puis l'échanger).
- **Lives — écran dégagé** : en live à plusieurs, la colonne de droite de l'hôte ne garde que micro, caméra, affichage, inviter + « Outils » (les autres boutons — retourner, miroir, zoom, filtres, cadeau, options — sont repliés), boutons plus petits sans libellé ; chips micro/caméra de l'invité réduites à des icônes.
- Tests : `LiveDemandesDispositionsTest::test_places_reservees_et_ordre_choisi_par_l_hote`, `InstallationApplicationTest` (TTL 7 j, `play`).
- **Lives — petits CARRÉS (suite H1)** : `arrangeStage()` (`resources/js/live.js`) range tout le monde en carrés (`aspect-ratio:1/1`, CSS `.lv-video[data-sq]` en fin de `live.css`) : **8 personnes visibles** (`SQUARES_VISIBLE`), le reste est replié (`.lk-extra`) sous **« Voir plus (N) »** (`data-more-btn`, `toggleAll()`) → tout défile ; pour l'hôte et les modérateurs la liste des **spectateurs connectés** apparaît sous la scène (route `lives.audience`, désormais ouverte aux modérateurs). La place libre « + » n'est jamais comptée comme une personne. Colonnes : 2 (≤4), 3 (≤6), 4 ; `spotlight`/`side`/`split` = grands carrés + petits ; `float` = vedette plein écran + 3 fenêtres, « Voir plus » montre alors tout en carrés. Même rendu côté visiteur (`liveGuest`).
- **Lives — modération** : bouton « ⋯ » visible sur chaque carré (hôte + modérateurs, jamais sur l'hôte ni sur soi) → menu (couper/autoriser micro, caméra, retirer, vedette, nommer modérateur) ; boutons micro/caméra par ligne dans « Monter sur scène » ; « Couper les micros / les caméras / Autoriser… » pour tous les invités (`POST /live/{live}/guests/mute-all`, sauf hôte et modérateurs). **Coupure verrouillée côté serveur** : colonnes `live_guests.mic_locked/cam_locked` (migration additive `2027_01_21_110000`), `LiveKitService::setPublishSources()` (UpdateParticipant) + jeton `canPublishSources` restreint à la reconnexion ; l'invité ne peut pas rallumer (vérifié : « insufficient permissions » même en contournant l'interface) jusqu'à « Autoriser ». Seul l'hôte agit sur un modérateur ; nouvelle invitation = verrous remis à zéro.
- Tests : `LiveDemandesDispositionsTest::test_couper_micro_et_camera_est_verrouille_...` (droits, 404, 422, jeton, tout couper, audience modérateur). Vérifié au navigateur (11 places, 3 vrais participants + 8 invités absents + 3 spectateurs, visiteur, 5 affichages) ; signaux temps réel (Reverb) non rejoués en local : un rafraîchissement du snapshot sert de secours.
- **Reste** : l'ancien `layout_focus` reste (compatibilité) mais est maintenant dérivé de la place 1 ; non testé sur un vrai téléphone ; la vidéo d'un invité replié sous « Voir plus » reste reçue (son continu) mais masquée.

### 2027-01-20 — Stories qui ne se publiaient pas + liens partagés ouverts sans compte (V3)
- **Bug story** : `stories/create.blade.php` avait deux `<textarea name="text_content">` (texte + légende) ; le `FormData` envoyait la légende vide en dernier, qui écrasait le texte → `required_if:type,text` échouait et `lang/fr/validation.php` n'avait pas `required_if` (message brut « validation… »). Correctifs : champs `disabled` selon le type (texte / légende / fichier) et ~40 messages FR ajoutés (+ noms d'attributs `text_content`, `media`, `type`). Test dans `StoriesTest`.
- **Visiteurs** : les GET `posts/{post}`, `reels`, `reels/{reel}`, `watch`, `marketplace`, `marketplace/{listing}`, `events`, `events/{event}`, `jobs`, `jobs/{job}`, `groups`, `groups/{group}` sont maintenant hors du groupe `auth` (`routes/web.php`, juste après `pages.show`). Chaque contrôleur renvoie, si `! Auth::check()`, vers `VisiteurController` (`post`, `reel`, `listing`, `events`, `event`, `jobs`, `job`, `groups`, `group`) ; les membres gardent leurs pages. Vues : `visiteur/post`, `visiteur/fiche`, `visiteur/liste`. `/reels` et `/watch` → `/videos`, `/marketplace` → `/annonces` pour un visiteur. Seul le public est montré (publication « tout le monde », annonce active hors groupe, événement/groupe publics, offre ouverte d'une page publiée) ; le reste → 404. Les boutons d'action ouvrent la fenêtre « Se connecter / Créer un compte » (`$store.login.ask`) et on revient sur la page après connexion.
- Les pages d'aperçu `/s/publication/…` et `/s/annonce/…` redirigent les personnes (JS) vers la vraie page, les robots gardent l'aperçu OG. `RoutesProtegeesTest::PUBLIQUES` mis à jour ; test ajouté dans `VisiteursTest`.
- Contrat de l'app installée inchangé (manifeste, `/sw.js`, start_url `/`). Finances non touchées.

### 2027-01-19 — Lives à 20 caméras : dispositions, modération par appui long, invitations persistantes (L10)

- **Dispositions** (`Live::LAYOUTS` = auto, grid, split, spotlight, side, float) : jusqu'à 20 cadres, 5 par ligne dès 16
  (`gridCols` dans `live.js`), vedette choisie par l'hôte (appui long → « Mettre en grand format » ou panneau Invités),
  bouton Replier/Déplier côté spectateur. Le CSS (`live.css`, fin de fichier) réserve haut/bas/droite quand il y a du monde
  (`.lv-multi`) pour que barre, chat et boutons ne cachent pas les visages. `applyLayout` pose `--oc`/`--orows`.
- **Modération** : appui long (ou clic droit) sur un cadre → `data-tile-menu` : vedette, couper micro, couper caméra
  (`POST /live/{live}/guests/{user}/mute` → LiveKit `GetParticipant` + `MutePublishedTrack`, authoritatif), nommer/retirer
  modérateur (hôte seul), retirer de la scène (hôte ET modérateurs). Signal `guest_muted` prévient l'intéressé. Les boutons
  micro/caméra suivent l'état réel de la piste (événement `local` de `lkOpen`), plus de désynchronisation.
- **Invitations persistantes** : `GET /live/invitations` + bandeau `partials/live-invitations` (layout `app`, toutes les pages
  sauf le live) avec Accepter/Refuser ; bandeau « En direct » en tête du fil (`FeedController::liveStrip`, amis d'abord).
- **Fluidité** : plus de limiteur d'images dans `FilteredCamera` (une image dessinée par image caméra, `captureStream()` sans
  cadence), 30 i/s, 720p si l'appareil est puissant (sinon 540p), débit 2,3 Mb/s ; réception : `adaptiveStream.pixelDensity
  'screen'` et `setPlayoutDelay(0)` sur chaque piste. Une latence « 0 ms » n'existe pas en WebRTC (≈150–400 ms selon le réseau).
- Tests : ajoutés dans `LiveDemandesDispositionsTest` (aucun nouveau fichier).

### 2027-01-18 — Recharge FedaPay : diagnostic du refus de clé
- Symptôme : « Le service de paiement est momentanément indisponible » à chaque recharge. Cause lue dans les journaux de prod (API Coolify `/applications/{uuid}/logs`) : **FedaPay répond HTTP 401 « Erreur d'authentification »** à `POST /transactions` → la clé saisie est refusée (mauvais type de clé ou mode live/sandbox qui ne correspond pas), pas un bug de code.
- `FedaPayGateway::authHint()` compare le TYPE de la clé (sk_live_, sk_sandbox_, pk_…, jamais sa valeur) au mode choisi et explique la raison ; elle est écrite dans `last_test_message` du prestataire dès qu'une recharge est refusée en 401/403 (visible dans Administration → Passerelles de paiement) et utilisée aussi par « Tester la connexion ». Le membre voit toujours le message générique (502).
- Test fusionné dans `PasserellesPaiementTest::test_test_de_connexion_fedapay`.
- FedaPay demande une **liste d'adresses IP autorisées pour les retraits (payouts)** : l'IP publique du serveur de prod est `169.58.169.169` (celle de `coolify.artbenshow.com` et du domaine sslip). La page Passerelles de paiement affiche désormais l'IP de sortie réelle du serveur (`PaymentProviderController::outboundIp`, cache 6 h, via ipify). Les recharges n'ont pas besoin de ce filtre.

### 2027-01-17 — Lives avec invités façon TikTok, musique de fond, pages et groupes façon Facebook
- **Lives (L9)** : `lkOpen({ frames: true })` (app.js) crée le **cadre de chaque personne sur scène dès qu'elle arrive** (photo tirée de `participant.metadata.avatar` + nom), même sans caméra ; la vidéo s'y affiche quand elle s'allume (`.lk-novideo` / `.lk-micoff`, micro barré). Seules les personnes avec `permissions.canPublish` ont un cadre (les spectateurs, eux, n'en ont pas). `startPublishing` active **micro et caméra séparément** (`enableMic`/`enableCam`) : un refus de l'un n'empêche plus l'autre ni le cadre, et les boutons Micro/Caméra de l'invité réessaient. Les connexions LiveKit sont **mises en file** (`_queue`) : avant, accepter une invitation pendant la connexion initiale l'annulait (« room connection has been cancelled ») et l'invité restait sans cadre. `disconnect()` éteint la caméra (plus de voyant allumé après avoir quitté la scène). Grille extensible (`data-cols`) : plus de limite d'invités (`MAX_GUESTS` supprimé).
- **Invitation** : `POST /live/{live}/invite` accepte `user_ids[]` (cases cochées, 500 max par envoi, les bloqués/retirés sont écartés sans bloquer les autres) ; plus de restriction « amis ou spectateurs » : tout membre non bloqué. `GET /live/{live}/invitables` : demandes, **amis d'abord**, puis les autres (spectateurs, abonnés, recherche libre via `User::searchableBy`). Feuille « Monter sur scène » refaite (cases, « Tout cocher », bouton « Inviter N personnes »). Spectateur : pastille « Demander à rejoindre le live » (`data-join-pill`).
- **Musique de fond (C7)** : bouton « Ajouter » dans le studio de reels (mode normal) → sélecteur (`data-music-picker`, onglets Tendances/Bibliothèque/Mes sons/Favoris/Récents, recherche, écoute) alimenté par `GET /sounds/pick` (JSON, même requête que la page des sons via `SoundController::listing`). Choisir un son passe le studio en mode `sound` côté client (`baseMode` mémorisé, « Retirer » revient à normal) : le son joue pendant le tournage, curseurs « Ma voix »/« La musique » (0–200 %) et « Début de la musique ». Le serveur savait déjà faire (`sound_id` en mode normal ⇒ remix `sound`).
- **Pages et groupes (PG1)** : éditeur d'image commun (`imageEditor` + `partials/image-editor`) pour photo de profil/couverture (recadrage, zoom, déplacement, suppression) ; routes `pages.avatar.remove`, `pages.cover.remove`, `groups.avatar|cover(.remove)` ; page : checklist « Terminez la configuration » et horaires d'ouverture ; groupe : réglages complets (confidentialité, adhésion auto/manuelle, catégorie, lieu, règles, jusqu'à 3 questions d'adhésion, réponses visibles dans les demandes ; passage en public refusé au-delà de 5 000 membres). Piège : la barre de navigation mobile a `z-index:90` → toute fenêtre doit avoir `z-index >= 120`.
- Environnement de test local : le LiveKit local ne résout pas les candidats mDNS de Chromium sans autorisation caméra → lancer Chromium avec `--disable-features=WebRtcHideLocalIpsWithMdns` pour tester un invité sans permission. Pas de Reverb en local : forcer `refresh()` côté hôte/invité pour simuler les événements temps réel.
- Tests : pas de nouveau fichier (`LiveKitTest`, `LiveDemandesDispositionsTest`, `ReelsDuoCollageSonTest`, `PagesTest`, `GroupesEtVerificationTest` mis à jour).

### 2027-01-16 — Studio enrichi (caméra, filtres, mouvements, voix, transitions)
- **Caméra** (studio de reels `reelStudio` ET fenêtre de publication `createPost`) : grille de cadrage, **lampe torche** et **zoom matériel** (via `getCapabilities()` : boutons masqués si l'appareil ne les propose pas, surtout caméras arrière Android), **minuteur** aucun/3/5/10 s (retenu en `localStorage`), **pause / reprise** (`MediaRecorder.pause/resume`, une seule vidéo à la fin, état `paused`/`countdown`).
- **Montage serveur** (`ReelComposer`, ffmpeg 6.1 de la prod : filtres vérifiés présents) : 9 nouveaux filtres (`glitch, chroma, negatif, contour, dore, nuit, rose, pastel, contraste`), **mouvements** d'image `MOTIONS` (zoom avant/arrière, pulsation, tremblement, balancier ; remplace la case « zoom doux », `kenburns` reste accepté), **effets de voix** `VOICES` (aigu, grave, écho, stade, radio, robot, voix nette), **transitions du collage** `TRANSITIONS` (xfade + acrossfade, 0,6 s de chevauchement ; si l'extrait ou la vidéo < 1,2 s : simple enchaînement). Champs validés dans `ReelController::store` (`motion`, `voice`, `transition`) et stockés dans `ReelDraft.params`.
- **Interface** : listes de filtres/mouvements/voix/transitions dans « Effets et son », bouton « Voix » dans la barre d'outils du studio, aperçu animé des mouvements (CSS `scale/translate/rotate`, compatible miroir). Attention : `:style` avec une chaîne remplace tout l'attribut `style` en Alpine → mettre le style statique dans la même chaîne.
- Tests : regroupés dans `ReelsDuoCollageSonTest` (2 tests ffmpeg réels + assertions d'interface dans le test du studio), pas de nouveau fichier.

### 2027-01-15 — Portrait ou paysage, studio visible, vidéos créées en petits carrés
- **Format de l'enregistrement au choix (portrait 9:16 / paysage 16:9)** : studio de reels (`reelStudio` : `orient`, `setOrient`, `capStyle`, contraintes caméra `width/height/aspectRatio`) et fenêtre de publication (`createPost` : `rec.orient`, `setRecOrient`, `recFrameStyle`). L'aperçu suit **ce que la caméra filme vraiment** (`cam.aspect` / `rec.aspect`, mis à jour au `resize`), donc ce qu'on voit est ce qui est enregistré ; si le téléphone filme dans l'autre sens, un message dit de le tourner. Choix retenu dans `localStorage` (`reelOrient`, `postRecOrient` ; défaut portrait sur tactile, paysage sur ordinateur pour la publication).
- **Montage serveur** : option `orientation` (`portrait|landscape`, validée, stockée dans `ReelDraft.params`). `ReelComposer` : toile de duo/collage en 16:9 (1280×720 HD, 1920×1080 Full HD) ou 9:16 ; en paysage, duo « côte à côte » plein cadre et fenêtre « réaction » en 16:9. Un reel ordinaire (ni duo ni collage) **garde les proportions de la vidéo**.
- **Fil** : `post-card` utilise `width/height` du média pour afficher une vidéo portrait en fenêtre portrait (plus de mince bande dans un cadre 16:9).
- **Page « vidéos créées »** : la vidéo principale (lecteur) d'abord, puis les créations en **petits carrés** (4–5 par ligne).
- **Icône « swoosh »** (`resources/icons.php` → `swoosh`) pour créer à partir d'une vidéo (fil et reels), bouton rond.
- **Studio plus visible** : barre d'outils (Volume, Filtres, Vitesse, Texte, Qualité) sous l'aperçu ; la fenêtre de publication propose « Studio de montage » (`data-open-studio`). Le montage complet (volume, filtres, texte…) n'existe que dans le studio de reels ; une publication directe ne fait que couper (début/fin).

### 2027-01-14 (correctif 2) — Auteur toujours autorisé, barre compacte, liens de téléchargement sûrs
- **Retour du propriétaire** : sur son téléphone, « Duo » a ouvert une **page 404 de GitHub** (pas d'Attasa) → c'était un lien de téléchargement de l'application vers une release GitHub **qui n'existe pas encore**. Désormais `InstallerController::available()` vérifie (HEAD, cache 5 min) que le fichier GitHub existe avant d'afficher le lien ; sinon le bouton n'apparaît pas et `/installer/telecharger/*` renvoie vers `/installer` avec un message. Le bandeau d'installation ne s'affiche plus que sur l'accueil/connexion/découverte (jamais par-dessus le fil, un menu ou un studio).
- **Règle** : l'auteur d'une vidéo peut **toujours** faire un duo, un collage, utiliser son son ou la remixer, même si le téléchargement est fermé pour les autres (`Reel::allowsFor($membre, $mode)`, utilisé par `create`, `store` et les vues).
- **Interface** : sous une vidéo du fil, la longue phrase est remplacée par une ligne compacte : petit rond de l'auteur de la vidéo d'origine + nombre de vidéos créées, lien vers la liste, et un bouton rond « ⟲ » (Duo / Collage / Utiliser ce son).

### 2027-01-14 (correctif) — Duo / collage / son : plus jamais de page 404
- Le propriétaire a reçu une page 404 en cliquant sur Duo, Collage, « Créer à partir de cette vidéo » et « Utiliser ce son » dans l'application installée. **Non reproduit** en local malgré : reels publiés par le studio, vidéos publiées par `PostService`, membre ordinaire / modérateur / admin / super-admin, auteur et autre membre, Watch / fil / page de la publication / liste des reels, navigateur mobile, `php artisan optimize` (comme en production). Cause probable côté données de production, non observable depuis le bac à sable.
- **Correctif de fond** : `ReelController::create` ne fait plus jamais de 404 pour ces cas ; chaque refus renvoie à la page précédente avec un **message précis** (vidéo indisponible, auteur qui n'autorise pas duo/collage/son, vidéo sans son, son privé ou en préparation, téléchargement fermé…) et écrit dans les journaux du serveur une ligne `[studio] refus : <raison> — {membre, adresse, …}` (lisible dans Coolify → attasa-web → Logs, ou via l'API `/applications/{uuid}/logs`). **Si le message apparaît encore, lire cette ligne en premier.**
- Règle unique pour les vidéos de publications ordinaires : le bouton « Créer avec cette vidéo » n'apparaît que si le téléchargement est autorisé (y compris pour l'auteur) ; le message l'explique.

### 2027-01-14 (fin) — Applications déjà installées : contrat de compatibilité
Le propriétaire utilise déjà l'application installée ; **aucune mise à jour ne doit la faire cesser de fonctionner**. Règles à respecter (le test `test_identite_des_applications_installees_est_figee` verrouille les premières) :
- **Ne jamais changer** : `id` (`/`), `scope` (`/`) et `start_url` (`/?source=pwa`) du manifeste ; le chemin `/sw.js` ; le paquet Android `com.attasabook.app` et la clé de signature ; les noms de fichiers des installateurs.
- **Domaine** : la production est `https://attasa.169.58.169.169.sslip.io` (l'adresse `attasa.artbenshow.com` n'est que dans l'environnement de préproduction de Coolify). Une application installée est liée à son domaine : **ne jamais rediriger** l'ancien domaine vers un nouveau ; en ajouter un second dans Coolify sans retirer le premier.
- L'application Android/ordinateur ne contient que l'adresse du site : une mise à jour du site la met à jour sans réinstallation. Le workflow « Applications » vise maintenant l'adresse de production par défaut (variable GitHub `APP_URL` pour la remplacer) ; avant, il visait `attasabook.com`, qui n'existe pas.
- Service worker : le cache hors ligne des pages survit aux versions ; `/build/*` est haché ; une application restée ouverte pendant un déploiement se recharge seule une fois si un morceau de code a disparu (`vite:preloadError`).
- Base de données : migrations additives seulement (pas de suppression/renommage de colonne utilisée par l'ancien code pendant un déploiement).

### 2027-01-14 (suite) — Installation : bandeau sur le web
- **Bandeau d'installation** (`partials/pwa.blade.php`, `resources/js/pwa.js`) : en plus de l'invite native (Chrome/Edge/Android) et du mode d'emploi iPhone, un **bouton « Télécharger »** propose le fichier de l'application correspondant à l'appareil (Android, Windows, Mac, Linux) quand il est publié, et les navigateurs sans invite (Firefox, Safari bureau, Samsung…) reçoivent le bandeau après 5 s avec « Toutes les options » (`/installer`). Masquable 14 jours.
- **Publier les applications** : aucune release n'existe encore. Les sessions de l'assistant ne peuvent pas pousser de tag (refusé par le dépôt) : le propriétaire crée la release `v1.0.0` depuis GitHub (Releases → Draft a new release → tag `v1.0.0` → Publish), ce qui lance le workflow « Applications ». Coolify a déjà `INSTALLERS_GITHUB_REPO`, `ANDROID_PACKAGE`, `ANDROID_SHA256_FINGERPRINTS`. L'APK n'est produit que si les secrets GitHub `ANDROID_KEYSTORE_BASE64`, `ANDROID_KEYSTORE_PASSWORD`, `ANDROID_KEY_ALIAS`, `ANDROID_KEY_PASSWORD` existent (non vérifiables depuis une session).

### 2027-01-14 — Duo / collage / son sur toute vidéo publiée + liste des vidéos créées (session Sonnet)
- **Toute vidéo, pas seulement les reels** : sous chaque publication contenant une vidéo (fil, page de la publication, Watch, profil, groupes…), la barre **« Créer avec cette vidéo »** propose Duo, Collage, Utiliser ce son (`/reels/create?mode=duet|stitch|sound&post=ID`). Au premier usage, la vidéo reçoit une fiche `reels` (`from_post = vrai`, migration `2027_01_14_100000`) créée par `ReelService::adopt()` qui sert d'original ; le son est extrait tout de suite (`ExtractReelSoundJob` en synchrone). Ces fiches n'apparaissent pas dans le fil des reels (`Reel::scopeInFeed`) et `/reels/{id}` renvoie vers la publication. Règle : le bouton n'existe que si l'auteur autorise le téléchargement (ou si c'est l'auteur) ; le réglage est relu à chaque demande.
- **Son** : « Utiliser ce son » et « Remixer » ouvrent le studio en mode son : le son d'origine **démarre dès qu'on appuie sur enregistrer** (déjà le cas pour le mode son et le duo) et il est **mixé dans la vidéo publiée** (`ReelComposer::mixSound`). « Remixer » un reel qui a un son redirige maintenant vers ce mode. Vidéo muette → message clair, pas de 404.
- **Vidéos créées à partir d'une vidéo** : lien **« N vidéos créées à partir de celle-ci »** sous la vidéo (reels via `reels/_meta`, autres vidéos via `post-card`, compté en lot dans `FeedService::decorateCollection`), cliquable par tout membre → page `GET /reels/{reel}/creations` (onglets Toutes / Duos / Collages / Avec le son / Réponses, vignettes avec type et vues, pagination) ; l'auteur de la vidéo y voit toutes les créations visibles ; confidentialité et blocages respectés. Les compteurs duos/collages/réponses des reels sont aussi des liens filtrés.
- **Tests** : `VideosCreationsPartoutTest` (8) + 2 tests anciens adaptés au nouveau libellé ; suite complète verte ; vérifié au navigateur (barre, menu, studio duo et studio son avec l'audio extrait).
- **Limites** : l'auteur qui a fermé le téléchargement ne peut pas non plus faire de duo avec sa propre vidéo (un seul réglage) ; la première demande sur une grosse vidéo peut prendre quelques secondes (extraction du son).

### 2027-01-13 (suite) — Lives : demander à rejoindre, inviter les spectateurs, dispositions façon TikTok (session Sonnet)
- **Constat** : l'hôte ne pouvait inviter que des amis (liste déroulante cachée dans « Options »), l'invité ne voyait l'invitation qu'après rechargement (aucun événement temps réel) et les spectateurs n'avaient aucun bouton pour demander à monter.
- **Demande de rejoindre** : bouton **Rejoindre** dans la colonne d'actions du spectateur → `POST /live/{id}/guest/request` (statut `requested`, `live_guests.status` devient un texte libre : migration `2027_01_13_100000`) ; « Demande envoyée » (annulable). L'hôte et les **modérateurs** voient un badge sur le bouton **Inviter**/**Invités**, la demande dans la fenêtre « Monter sur scène » et acceptent/refusent (`POST /live/{id}/guests/{user}/answer`). Accepter = invitation (notification `LiveInvited` + événement temps réel) ; 3 invités au maximum. L'hôte peut couper les demandes (`lives.allow_join_requests`).
- **Inviter** : bouton **Inviter** visible en permanence chez l'hôte ; liste `GET /live/{id}/invitables?q=` = demandes, puis spectateurs présents, puis amis de l'hôte (recherche par nom). On peut inviter un spectateur présent même s'il n'est pas ami (blocages et expulsions respectés).
- **Temps réel** : nouveaux changements `guest_requested`, `guest_invited`, `guest_request_declined` sur `LiveStateChanged` ; l'invité voit la bannière « vous invite sur scène » sans recharger. Secours si Reverb manque un message : l'instantané (`snapshot`, relu toutes les 10 s) contient `me_guest` et, pour hôte/modérateurs, `guests`.
- **Dispositions** (hôte, fenêtre « Monter sur scène ») : Auto, Côte à côte, Vedette (un grand + petits en bas), Incrustation (hôte plein écran, invités en petites fenêtres à gauche) + bouton **Vedette** pour choisir qui est mis en avant (`lives.layout`, `lives.layout_focus`, diffusés par `LiveSignal settings` et présents dans l'instantané pour les nouveaux arrivants). Si la vedette quitte la scène, retour à l'hôte. Pendant un duel de cadeaux l'écran reprend sa mise en page de duel.
- **Tests** : `LiveDemandesDispositionsTest` (10) ; suite complète 1044 verte ; vérifié au navigateur avec LiveKit local : hôte + 2 invités, demande → acceptation → caméra de l'invité, invitation d'un spectateur depuis la liste, les 4 dispositions (positions des tuiles mesurées).
- **Limites** : l'aperçu temps réel dépend de Reverb en production (le secours par instantané met jusqu'à 10 s) ; pas de choix de la vedette par un simple toucher sur la tuile.

### 2027-01-13 — Reels : qualité HD/Full HD, polices et animations de texte, effets modernes (session Sonnet)
- **Qualité** : le studio de reels propose **HD 720p / Full HD 1080p** (choix mémorisé dans le navigateur ; Full HD par défaut). La caméra demande 1920×1080 (ou 1280×720) à 30 images/s et enregistre à 8 Mb/s (4 Mb/s en HD), son 128 kb/s. Côté serveur : `ReelComposer::QUALITIES`, la toile des duos/collages suit la qualité (404×720 en HD, 606×1080 en Full HD), la hauteur du montage aussi. Un fichier plus grand que le choix HD passe par le montage pour être ramené à 720 (`ReelController::exceedsQuality`). Un reel simple en Full HD est publié tel quel.
- **Plafond des vidéos** : nouveau `media.video.feed_max_height` (env `VIDEO_FEED_MAX_HEIGHT`, défaut **1080**) utilisé par `ProcessPostVideoJob` (publications et reels). `VIDEO_MAX_HEIGHT` (720) reste pour stories, messages et publicités. Rien n'est forcé dans Coolify (vérifié).
- **Polices** (auto-hébergées via `@fontsource/*`, jeu latin seulement, importées dans `resources/css/app.css`) : Standard, Moderne (Poppins), Affiche (Bebas Neue), Titre (Oswald), Élégant (Playfair), Script (Pacifico), Rétro (Lobster), Marqueur, Machine. Le dessin du texte attend `document.fonts.load()`.
- **Animations de texte et d'autocollants** : entrée (fondu, monte, descend, vient de droite/gauche, rebond, zoom, écriture), mouvement continu (flotte, pulse, saute, tremble, balance), sortie (fondu). Le navigateur envoie des PNG **rognés à leur contenu** + centre `ov_cx/ov_cy` + `ov_in/ov_out/ov_loop` ; `ReelComposer::animatedOverlay()` pose l'image par son centre avec des expressions ffmpeg (`overlay … eval=frame`, `scale … eval=frame`, `rotate`, `fade alpha`, `geq` pour l'écriture). Les anciens PNG pleine image restent supportés. Aperçu CSS dans le studio (`.ra-*` dans app.css), rendu final par ffmpeg.
- **Effets modernes** : filtres Cinéma, Vintage, VHS, Éclat doux, Intense, Néon, Peau douce, Vignette ; options « Fondu au début et à la fin » et « Zoom doux » (`ReelComposer::finish`, reels simples/sons/réponses).
- **Découvrabilité** : carte « Nouveau dans les reels » sur `/reels` (masquable) qui indique où sont Duo/Collage, Sons, Répondre par vidéo.
- **Tests** : 9 nouveaux dans `ReelsDuoCollageSonTest` (position par le centre, 8 animations, fondu, Full HD/HD, toile de duo, tous les filtres, validation, studio, carte d'aide) ; suite complète 1033 verte ; vérifié au navigateur (caméra 1920×1080, texte Bebas Neue animé dans la vidéo publiée).
- **Limites** : l'aperçu des animations dans le studio est approximatif (la vraie animation est rendue par le serveur) ; Full HD = montage un peu plus long sur le serveur (file `media`) ; pas encore de GIF/autocollants animés ni de signalement des sons.

### 2027-01-11 — Mes sons (import/enregistrement), réponse vidéo généralisée, correction du partage (session Sonnet)
- **Mes sons (C4)** : sur `/sounds?tab=mine` (lien aussi dans le studio de reels) le membre ajoute un son à partir de **n'importe quel fichier audio OU vidéo** (mp3, wav, m4a, aac, ogg, opus, flac, wma, amr, aiff, mka… et mp4, mov, mkv, webm, avi, 3gp, flv… : la piste son est extraite) ou en **s'enregistrant** (MediaRecorder, 5 min). C'est le contenu qui décide (ffprobe), pas l'extension. `SoundImporter` (convertit en AAC .m4a, 10 min gardées, début réglable) + `ImportSoundJob` (queue `media`, statut `processing|ready|failed` suivi par la page). Sécurité : `-protocol_whitelist file`, formats-listes (HLS, concat, SDP…) et textes refusés, fichier brut supprimé après conversion, max 300 Mo, 200 sons/membre, 5 traitements simultanés.
  Visibilité : privé par défaut (seul le membre le voit et l'utilise) ou public (case « j'ai le droit de le partager » obligatoire). Renommer, partager/rendre privé, supprimer (les reels déjà publiés ne changent pas). Catégories (Musique, Humour, Danse, Voix off, Ambiance, Sport, Éducation, Autre) + filtres ; onglet **Bibliothèque** (sons libres de droits ajoutés par l'admin dans `/admin/sound-library`, avec source/licence, journalisé) ; **Tendance** pondérée (usage 7 j ×5, favoris récents ×3, favoris, usage total). Tables : colonnes ajoutées à `sounds` (migration `2027_01_11_100000`). Un reel qui utilise un son privé ne montre pas de lien vers sa fiche aux autres.
- **Réponse par vidéo, limites levées** (migration `2027_01_12_100000`) : (1) possible sur les commentaires de **toute publication** (plus seulement les reels) ; (2) la **photo de profil** du commentateur est dessinée dans la bulle (servie par `/comments/{id}/reply-avatar`, même domaine ; initiale si pas de photo) ; (3) réglage **« Autoriser les réponses par vidéo à mes commentaires »** (Paramètres → Confidentialité, `users.reel_allow_video_reply`) ; (4) la citation est **conservée** (`reels.reply_quote_*`) même si le commentaire est supprimé.
- **Partage corrigé (F3)** : le bouton WhatsApp d'une publication n'envoyait que le titre (sans lien) et le partage natif aussi ; désormais accroche + lien partout (`SocialShare::targets`, `share-menu`, JS `shareLinks` met le lien dans le texte car plusieurs apps ignorent le champ `url`). Le champ « Écrire une réponse… » des commentaires avait un attribut `@blur` coupé (depuis l'ajout des mentions) qui cassait Alpine sur la carte : corrigé, ce qui rend aussi le menu de partage fiable.
- **Tests** : `MesSonsTest` (30, dont 18 formats réels), réponses vidéo étendues, partage ; suite complète 1023 tests verts ; vérifié au navigateur (import fichier vidéo, enregistrement micro, utiliser le son, bulle avec photo gravée dans la vidéo, menu de partage).
- **Limites / idées** : pas de modération automatique des sons publics (signalement des sons non branché : à faire) ; pas de détection de droits d'auteur ; polices et animations de texte, GIF/autocollants image, éditeur de forme d'onde pour choisir l'extrait.

### 2027-01-10 — Reels : réponse à un commentaire par une vidéo (session Sonnet)
- **Fait** : menu ⋯ de chaque commentaire d'un reel → « Répondre par une vidéo » (aussi sur les réponses de second niveau) → studio `/reels/create?mode=reply&comment=ID` : la bulle du commentaire
  (« Réponse à X » + texte) est posée sur la vidéo comme un autocollant (déplaçable, réductible, retirable, durée réglable) ; le reste du studio est inchangé (caméra, import, découpe, effets, texte).
  Le reel publié garde `reels.reply_comment_id` (+ `remix_type = 'reply'`, `original_reel_id` = reel commenté) ; sous le commentaire apparaît « Réponse vidéo » (ou « Réponses vidéo (N) ») ; sur le reel : « Réponse à X : « … » » et « N réponses vidéo » sur l'original.
  Notifications : l'auteur du commentaire (« a répondu à votre commentaire par une vidéo ») puis l'auteur du reel s'il est différent. Pas besoin que l'auteur autorise les remix (la vidéo d'origine n'est pas reprise).
  Contrôles : reel visible, commentaires ouverts, commentaire visible (blocages, comptes masqués) et non supprimé ; si le commentaire est supprimé plus tard, la réponse reste publiée sans citation.
- **Bug corrigé au passage (déjà en production avant)** : le champ « Écrire une réponse… » des commentaires était mal fermé (`@blur="setTimeout(() =>` coupé) : le navigateur avalait le menu de mentions et Alpine plantait. Corrigé dans `post-card.blade.php`.
- **Tests** : 6 nouveaux dans `ReelsDuoCollageSonTest` (liaison + notifications, montage avec bulle, contrôles d'accès, commentaire supprimé, pas de menu hors reels, invités) + navigateur réel. Suite complète : 991 tests verts.
- **Limites** : réponse vidéo réservée aux commentaires de **reels** ; la bulle est une image (pas de photo de profil, pour éviter les restrictions du navigateur sur les images externes).

### 2027-01-09 — Reels : « Découvrir les sons » (session Sonnet)
- **Fait** : page `/sounds` (bouton « Sons » en haut de Reels, lien sur l'écran de création) : onglets **Tendance** (utilisations des 7 derniers jours, puis totales), **Nouveautés**, **Favoris** ;
  recherche par titre ou artiste ; écoute directe (un seul son à la fois), bouton « Utiliser » ; étoile pour mettre un son en favori (table `sound_favorites`, aussi sur la page du son : `POST /sounds/{id}/favorite`).
  Ne sont proposés que les sons utilisables par le membre (`Sound::usableBy` : reel d'origine visible, remix et son autorisés, ou reel d'origine supprimé) ; un son devenu interdit disparaît aussi des favoris.
- **Tests** : 3 nouveaux dans `ReelsDuoCollageSonTest` (classement, recherche, droits, favoris, invités) + navigateur réel (écoute, favori, onglet, recherche vide). Suite complète : 991 tests verts.
- **Pièges** : Alpine n'accepte pas `try {…}` ni `await` dans `@click` (méthode du composant + `.then`) ; `actingAs()` reste actif tout le test (tester les invités dans un test séparé).
- **Limites** : pas de catégories ni de musiques sous licence (uniquement les sons des reels Attasa) ; classement « tendance » simple (utilisations récentes).
- **Suite possible** : polices et animations de texte, autocollants image/GIF, réponse à un commentaire par une vidéo, catégories de sons.

### 2027-01-08 — Reels : texte et autocollants posés sur la vidéo (session Sonnet)
- **Fait** : dans le studio de reels (étape de montage, tous les modes : simple, duo, collage, son), boutons **Texte** et **Autocollants** :
  - Texte : 3 styles (Contour, Simple, Fond), 9 couleurs, taille, rotation, saut de ligne ; autocollants : 68 emojis (visages, gestes, drapeaux d'Afrique de l'Ouest et du Centre…).
  - On déplace avec un doigt (ou la souris), on agrandit et on tourne à deux doigts ; sélecteurs « Apparaît à / Disparaît à » (plage d'affichage). 10 éléments au maximum.
  - **Principe** : le navigateur dessine chaque élément en PNG transparent (canvas, aux proportions de la vidéo finale — toile 404×720 pour duo/collage, sinon celles de la vidéo) ; le serveur
    (`ReelComposer::overlay`, après le montage) les pose avec `overlay=…:enable='between(t,a,b)'`. Aucune police ni emoji n'est nécessaire sur le serveur. Les plages sont des **pourcentages de la partie du membre**
    (donc elles suivent découpe et vitesse) ; en collage elles sont décalées de la durée de l'extrait de l'original (le texte n'apparaît que sur la partie du membre).
  - Dès qu'un texte est présent, le reel passe par un montage (brouillon `reel_drafts`, `params.overlays` = chemins des PNG sur le disque média ; effacés à la fin du montage ou par la tâche horaire d'entretien).
  - Validation côté serveur : `ov_img[]` (PNG réels, 4 Mo, 10 max), `ov_start[]`/`ov_end[]` entre 0 et 100.
- **Tests** : 5 nouveaux dans `ReelsDuoCollageSonTest` (apparition seulement dans la plage, collage, duo, validations, présence des boutons) + vérification navigateur réelle (texte déplacé, fond jaune, autocollant, duo avec plage, collage) : images extraites de la vidéo publiée conformes à l'éditeur. Suite complète : 991 tests verts.
- **Pièges** : un élément `position:absolute` avec `left:50%` se réduit à la moitié restante → `width:max-content` ; `<template x-if>` autour du panneau d'édition (sinon `cur.size` plante quand rien n'est sélectionné) ; un deuxième encodage (x264, même CRF) est fait quand il y a des textes ; l'aperçu navigateur approche le rendu (polices système de l'appareil).
- **Limites** : pas d'animations ni de polices au choix ; autocollants = emojis uniquement (pas de bibliothèque d'images) ; les textes ne sont pas modifiables après publication.
- **Suite possible** : polices et animations de texte, autocollants image/GIF, page « Découvrir les sons », réponse à un commentaire par une vidéo.

### 2027-01-07 — Reels : Duo, Collage (stitch), « Utiliser ce son » et studio de montage, façon TikTok (session Sonnet)
- **Demande du propriétaire** : imiter TikTok (menu sur chaque reel, disque rond à la photo de profil → son, duo, collage, utiliser ce son) avec les outils de
  montage (rognage, effets), sans toucher au système financier (aucune ligne de gains, de portefeuille ou de pub n'a été modifiée).
- **Fait** : 
  - *Menu* « Créer avec ce reel » sous chaque reel (Duo / Collage / Utiliser ce son / Remixer) ; *disque* tournant (photo de profil de l'auteur + titre du son) → page du son
    `/sounds/{id}` (écoute, nombre de vidéos, toutes les vidéos, bouton « Utiliser ce son »).
  - *Studio* `/reels/create?mode=duet|stitch|sound&of=ID|sound=ID` (composant Alpine `reelStudio`, `resources/js/app.js`) : filmer (caméra, décompte 3-2-1, retourner, voix oui/non, durée max)
    ou importer ; duo = vidéo d'origine jouée pendant l'enregistrement, 3 dispositions (côte à côte, haut/bas, réaction) ; collage = 1 à 5 s de l'original choisies sur la barre de découpe, puis sa vidéo ;
    son = piste jouée pendant le tournage (début réglable). Montage : barre de découpe, 6 filtres, vitesse 0,5×–2×, miroir, volumes (voix / original), légende, visibilité, droits.
  - *Serveur* : `ReelComposer` (ffmpeg, toile 404×720 = plafond 720 p, donc pas de ré-encodage ensuite) ; `ComposeReelJob` (file `media`) fabrique le reel puis le publie via `ReelService` ;
    tant que le montage n'est pas fini rien n'est visible (table `reel_drafts`, page `/reels/drafts/{id}` qui interroge `/status`, bandeau dans « Mes reels », notification « prêt/échec »).
    `ExtractReelSoundJob` extrait le son original de chaque reel (lancé à la fin de `ProcessPostVideoJob`) → table `sounds`. Un reel simple sans effet reste publié immédiatement (ancien chemin).
  - *Droits* : réglage général « remix » + duo / collage / son séparés, par reel (cases sous le reel) et par défaut dans Paramètres → Confidentialité (`users.reel_allow_*`) ; visibilité, blocages respectés
    (pas de duo sur un reel qu'on ne peut pas voir). *Compteurs* : « N duos · N collages · N vidéos avec ce son » ; l'auteur d'origine est prévenu.
  - *Entretien* : tâche horaire `montages-reels-entretien` (montage bloqué > 2 h → échec ; brouillons > 7 jours oubliés). Suppression d'un reel : son son original disparaît s'il n'est plus utilisé.
  - Tests : `ReelsDuoCollageSonTest` (17, vrai ffmpeg) + navigateur réel (Playwright, caméra factice) : duo, collage, son vérifiés de bout en bout. Suite complète : 991 tests verts.
- **Pièges** : `@if` collé à un mot (`son@if`) n'est pas compilé par Blade ; clés de tableau PHP flottantes (0,5 → 0) ; `pct` existe déjà dans le mixin de découpe (utiliser `sendPct`) ; l'original d'un duo suit la découpe et la vitesse du membre
  (sinon désynchronisation) ; `ReelComposer::W/H` = 404×720.
- **Limites honnêtes** : l'aperçu du montage dans le navigateur approche le rendu (filtres CSS ≈ filtres ffmpeg) ; le montage dépend de ffmpeg dans l'image (présent) et du worker `media` ; pas de bibliothèque de musiques sous licence
  (seuls les sons des reels Attasa) ; pas de texte/autocollants sur la vidéo ; durée max 3 min ; la caméra du navigateur dépend de l'autorisation du membre (testé en caméra factice Chromium, pas sur téléphone réel).
- **Suite possible** : texte et autocollants, effets image (flou, vert), sons tendance (page « Découvrir les sons »), duo avec une vidéo non-reel (Watch), réponse à un commentaire par une vidéo.

### 2027-01-06 — Passerelles de paiement multiples gérées dans l'administration (session Sonnet)
- **Demande du propriétaire** : brancher FedaPay (compte entreprise actif) et prévoir CinetPay, KKiaPay, PayDunya et tout agrégateur, avec les clés saisies
  dans l'administration ; si un agrégateur ne couvre pas une zone, un autre la couvre. Guide complet : `docs/PASSERELLES.md`.
- **Fait** : table `payment_providers` (clés chiffrées, mode essais/production, pays, priorité, test de connexion) ; interfaces `TopupGateway` / `PayoutGateway` ;
  `PaymentRouter` (choix par pays du téléphone, priorité, repli sur le suivant en cas de refus définitif, jamais de double envoi) ; **FedaPay** (recharge,
  retrait `/payouts` + `/payouts/start`, webhook signé `X-FEDAPAY-SIGNATURE`, test = lecture du solde), **PayDunya** (recharge avec redirection, déboursement
  v2, IPN contrôlé par SHA-512 de la clé principale), **KKiaPay** (widget + vérification serveur liée à notre référence ; recharges seulement),
  **CinetPay** rebranché sur le même cadre (variables `CINETPAY_*` toujours acceptées tant qu'aucune ligne en base). Page **Administration → Passerelles de paiement**
  (`/admin/payment-providers` : clés masquées, activer/désactiver, mode, pays, priorité, adresses de webhook à copier, « Tester la connexion », pas à pas par prestataire,
  journal d'audit sans valeur des clés). Webhooks génériques `/webhooks/{fedapay|kkiapay|paydunya}` (401 si signature fausse, 500 pour faire renvoyer).
  Portefeuille : choix du moyen de recharge si plusieurs. Nouveaux opérateurs Mobile Money : Celtiis Cash, Mixx by Yas. Colonnes `payment_transactions.provider_ref`, `withdrawal_requests.payout_provider`.
  Tests : `PasserellesPaiementTest` (29) ; suite complète 960 tests verts.
- **Piège** : `PaymentProvider::row()` garde la lecture 5 s en mémoire (les travailleurs de file longue durée voient un changement admin en quelques secondes) ;
  dans les tests, `Http::fake` s'empile (le premier gagne) → utiliser `$this->fake()` de `PasserellesPaiementTest` pour remplacer les réponses.
- **Reste (propriétaire)** : saisir la clé FedaPay + secret du webhook dans l'administration (pas dans le chat), déclarer le webhook, approvisionner le solde FedaPay,
  faire une recharge de 100 XOF et un premier retrait de test ; idem pour les autres prestataires qu'il ouvre. Appels réels non testables depuis le bac à sable.
- **Suite possible** : Flutterwave / pawaPay (une classe chacune, voir `docs/PASSERELLES.md`) ; KYC avant gros retrait ; conseil juridique monnaie électronique (UEMOA).

### 2027-01-05 (suite) — Nom public « Attasa » (session Sonnet)
- Demande du propriétaire : le public ne voit plus « Attasa Book » (pour qu'on ne dise pas que le nom copie Facebook) ; le dépôt, le code,
  les commentaires et la documentation gardent « Attasa Book » (racine). Remplacé partout où c'est visible : pages et erreurs, pied de page,
  cookies, titres, manifeste PWA, e-mails (expéditeur `MAIL_FROM_NAME` = « Attasa » sur Coolify), notifications push, calendrier .ics,
  application de bureau/Android (nom affiché), fichiers téléchargeables `Attasa.apk`, `Attasa-Setup.exe`, `Attasa.dmg`… (config/installers.php + workflow), logo texte « attasa ».
- **Piège évité** : la variable `APP_NAME` n'a PAS été changée en production (elle nomme le cookie de session et les préfixes Redis : la changer
  déconnecterait tout le monde et perdrait les tâches en attente). Le nom affiché vient du réglage admin « Nom du site » (`site_name`), mis à
  « Attasa » par la migration `2027_01_05_100000_nom_public_attasa` (un nom personnalisé n'est jamais écrasé). Tests : `NomPublicAttasaTest`.
- Adresses e-mail `support@/noreply@attasabook.com` inchangées (domaine à décider par le propriétaire).

### 2027-01-05 — Garde-fous de retrait + guide CinetPay (session Sonnet)
- **Analyse des flux d'argent** faite avec le propriétaire (modèle voulu = portefeuille Attasa Pay rechargé par Mobile Money/carte via CinetPay,
  retrait vers Mobile Money ; c'est déjà ce que fait le code). **Constat : aucune clé CinetPay n'est saisie en production** (vérifié sur Coolify) →
  recharge indisponible, retraits manuels, tant que le propriétaire n'a pas suivi `docs/CINETPAY.md`.
- **Garde-fous de retrait** (`WithdrawalService::assertAllowed`, réglables dans Admin → Finances → Taux, `FinanceRates::WITHDRAWAL_LIMITS`) :
  plafond par demande (200 000), plafond sur 24 h glissantes (300 000), 3 demandes/24 h, ancienneté du compte (48 h), recharges des 24 dernières
  heures non retirables (`heldBalance`/`withdrawable`), compte suspendu refusé, envoi automatique seulement jusqu'à 100 000 XOF (au-delà : la
  demande reste `pending` jusqu'au bouton admin « Contrôlé : envoyer maintenant »). Écran Attasa Pay : plafonds, déjà demandé sur 24 h, montant retirable.
  Tests : `PlafondsRetraitTest` (7) ; `phpunit.xml` met ancienneté et blocage de recharge à 0 pour les autres tests.
- **Guide** `docs/CINETPAY.md` : compte marchand, clés (`CINETPAY_API_KEY`, `_SITE_ID`, `_SECRET_KEY`, `_TRANSFER_PASSWORD`), service Transfert approvisionné,
  saisie sur Coolify dans web + queue + scheduler, test avec petits montants. Bénin (229) et Togo (228) sont dans les indicatifs de transfert du code ;
  disponibilité réelle des opérateurs (MTN/Moov BJ, T-Money/Flooz TG) à confirmer dans le back-office (docs CinetPay injoignables depuis le bac à sable).
- **Reste (propriétaire)** : ouvrir le compte CinetPay, saisir les 4 variables, approvisionner le Transfert, tester 100 XOF ; puis surveiller les logs du premier retrait réel.
  Pistes : vérification d'identité réelle (KYC) au-delà d'un seuil cumulé (le badge « vérifié » actuel est pour les personnalités, pas un KYC), alerte admin sur retraits anormaux.

### 2027-01-04 — Duels dans la rediffusion ; compteur de vues (œil) sur toutes les publications (session Sonnet)

- **Duels enregistrés** : `LiveCompositor::drawBattle` reproduit l'écran des spectateurs pendant un duel (deux caméras côte à côte, noms, chrono, barre de score, scores, vainqueur). Vérifié avec un vrai LiveKit local : hôte + invité + spectateur offrant des cadeaux → rediffusion de 39 s avec chrono qui décompte et scores 150 / 200.
- **Vues** : avant, seules les lectures de vidéos/audios par des membres étaient comptées et rien n'était affiché sur les cartes. Maintenant : **œil + nombre sur chaque publication** (`data-views` dans `post-card`), et une publication est comptée quand la moitié reste à l'écran 1 s (IntersectionObserver dans `app.js`, envoi groupé toutes les 3 s vers `POST /posts/views`, une vue par personne et par jour, jamais celle de l'auteur, uniquement les publications visibles par la personne). Les **visiteurs sans compte** sont comptés aussi (une vue par IP + navigateur et par jour, cache) dans `posts.guest_views_count` (migration `2027_01_04_100000`) : ils ne rentrent JAMAIS dans `views_count`, donc ni dans les gains des créateurs. Affichage = `Post::total_views` (membres + visiteurs). `window.compactNumber` est défini AVANT `Alpine.start()` (sinon erreur dans les modèles).
- Les reels restent comptés sur leur propre compteur (`reels.views_count`) en plus de la publication.
- Tests : `VuesPublicationsTest` (5). Routes publiques ajoutées à `RoutesProtegeesTest` : `POST posts/views`, `POST posts/{post}/view`.


### 2027-01-03 — Rediffusion des lives (enregistrement, lecture, téléchargement décidé par l'hôte) (session Sonnet)

- **Principe** : le navigateur de l'hôte enregistre ce qu'il diffuse (`live-recorder.js`, MediaRecorder sur la piste du canvas caméra + micro) et envoie un morceau toutes les ~5 s (`POST /live/{id}/enregistrement`, stocké sous `live-rec/<clé aléatoire>/<segment>-<n>.part` sur le disque média). Aucune infrastructure LiveKit supplémentaire (pas d'Egress). À la fin du live, `AssembleLiveReplayJob` (file `media`) recolle les morceaux, convertit en MP4 H.264/AAC, crée l'aperçu, notifie l'hôte (`LiveReplayReady`) et supprime les morceaux. Plusieurs segments (hôte reconnecté) sont mis bout à bout par `VideoProcessor::concat`.
- **Colonnes `lives`** (migration `2027_01_03_100000`) : `record`, `allow_download`, `rec_key`, `rec_mime`, `rec_last_at`, `replay_status` (recording|processing|ready|failed|expired|deleted), `replay_duration`, `replay_size`, `replay_views`, `replay_thumbnail` ; le fichier final est dans `recording_path`.
- **Choix de l'hôte** : à la création du live, « Enregistrer pour la rediffusion » et « Autoriser le téléchargement de la rediffusion » (cochés par défaut) ; ensuite, sur la page de rediffusion, il peut changer l'autorisation ou supprimer la rediffusion (la modération aussi peut supprimer).
- **Lecture** : `/live/{id}/rediffusion` (visiteurs inclus pour les lives publics ; confidentialité et blocages du live respectés) ; `/live/{id}` d'un live terminé y redirige (sauf pour l'hôte, qui garde son bilan). Onglet « Rediffusions » sur `/live` (membres) et section sur la page visiteurs ; colonne « Rediffusion » dans « Mes statistiques ».
- **Téléchargement** : `GET /live/{id}/rediffusion/telecharger` → 403 si l'hôte l'interdit (hôte et modération gardent l'accès) ; sans bouton natif ni clic droit sur le lecteur. Même limite que pour les publications : l'URL du fichier reste publique sur le stockage (meilleur effort).
- **Entretien** : `lives:replays-entretien` (toutes les 5 min) clôt un live enregistré dont l'hôte a disparu (plus de morceau depuis 10 min), relance un assemblage oublié, passe en « échec » un assemblage bloqué > 1 h, supprime les rediffusions de plus de `LIVE_REPLAY_DAYS` (30 par défaut, 0 = jamais).
- **Invités sur scène** (ajout du même jour) : dès qu'un invité a sa vidéo à l'écran, l'hôte passe dans un nouveau segment « composé » (`live-compositor.js` : grille comme celle des spectateurs — 1 plein écran, 2 haut/bas, 3-4 en 2×2 — dessinée sur un canvas 540×960 ; `LiveMixer` : micro de l'hôte + voix des invités dans une seule piste). Retour au mode seul 15 s après le départ du dernier invité. Les segments sont recollés par `VideoProcessor::concat` (jusqu'à 100 segments). Si le navigateur suspend le contexte audio, un message demande de toucher l'écran (le mélange reprend alors dans un nouveau segment) ; en attendant, seule la voix de l'hôte est enregistrée.
- **Limites connues** : si l'hôte ferme l'onglet ou met l'app en arrière-plan sur mobile, la composition (dessinée par minuterie) peut ralentir ou s'arrêter ; seuls les morceaux déjà envoyés sont conservés. Non testé sur de vrais téléphones (Safari iOS enregistre en MP4 fragmenté : géré par l'assemblage, mais non vérifié). Vérifié avec un vrai LiveKit local : hôte seul 12 s, invité 14 s, départ de l'invité, fin → MP4 de 38 s, image à deux cases et son mélangé.
- Tests : `LiveRediffusionTest` (15, avec ffmpeg réel). Vérifié dans le navigateur avec un vrai serveur LiveKit local : live de ~23 s enregistré → 6 morceaux envoyés → MP4 prêt → lecture, interdiction du téléchargement (403 pour un autre membre, 200 pour l'hôte).


### 2027-01-02 — Téléchargement décidé par l'auteur ; barre de découpe aussi sur « Créer un reel » (session Sonnet)

- **`posts.allow_download`** (booléen, défaut vrai ; migration `2027_01_02_100000`). Case « Autoriser le téléchargement » dans le compositeur (photo, vidéo, audio, vidéo enregistrée), dans « Créer un reel » et dans la modification d'une publication / les infos d'un reel (l'auteur peut changer d'avis).
- **Route `posts.download`** (`GET /posts/{post}/download/{media?}`, connecté, throttle 60/min) : 403 pour les autres si l'auteur a interdit ; l'auteur et l'équipe de modération gardent l'accès. Les cartes affichent « Télécharger la vidéo/l'image/l'audio » seulement si autorisé.
- **Si interdit** : pas de bouton natif (`controlsList=nodownload`), clic droit bloqué, image sans ouverture du fichier brut, lecteur audio sans téléchargement. **C'est du « meilleur effort »** : l'URL du média reste publique sur le stockage ; un blocage strict demanderait des URLs signées/privées.
- **Lives** : aucun enregistrement/rediffusion n'existe (`recording_path` inutilisé) → rien à télécharger, donc pas de réglage. À ajouter le jour où les rediffusions existeront.
- **Reels** : `reelCreate` (Alpine) + `partials/trim-bar` partagé avec le compositeur (`trimMixin`/`withTrim` dans app.js) ; `ReelController::store` accepte `allow_download`, `trim_start`, `trim_end`.
- Tests : `TelechargementAutoriseTest` (7). Vérifié dans le navigateur (reel publié avec case décochée → 403 pour un autre membre, 200 pour une publication autorisée).


### 2027-01-01 — Marketplace hors du fil, boost d'annonce, recherche, une discussion par annonce ; découpe des vidéos et sélection multiple (session Sonnet)

- **Annonce Marketplace ≠ carte du fil** : `MarketplaceController::store` ne publie plus rien dans le fil. `FeedAnnouncementService::spec()` ne renvoie une carte
  pour une annonce que si elle est `active|reserved` ET boostée (`MarketplaceListing::hasLiveBoost()`), ou si on lui passe `boosting: true` (création du boost).
  `feed:annonces-rattrapage` ne reprend plus les annonces. Migration `2027_01_01_100000` : `post_boosts.listing_id`, `conversations.listing_id`, et retrait
  (soft delete) des anciennes cartes d'annonces sans boost en cours.
- **Boost d'annonce** : `POST /marketplace/{listing}/boost` (`AdController::boostListing`, mêmes règles que `boostPost` via `boostRules()`), bouton « Booster cette annonce »
  sur la page de l'annonce (propriétaire, annonce en ligne) qui réutilise `openBoost(id, url)` de `resources/js/app.js`. Le boost crée la carte du fil, lie
  `post_boosts.listing_id`, et `PostBoost::booted()` retire la carte dès que le boost n'est plus `LIVE` (terminé, annulé, refusé). Annonce vendue/archivée/supprimée
  → `MarketplaceListing::closeLiveBoosts()` (remboursement du reliquat). La carte du fil d'une annonce ne se booste pas comme une publication (422).
  Marketplace : annonces boostées en tête du tri « Pour vous » (`boostedSql()`), badge « Sponsorisé ». Mes boosts renvoie vers l'annonce. `PostBoost::post()` est `withTrashed`
  (l'historique reste lisible) ; `pickForFeed` ignore les cartes supprimées.
- **Recherche** (`SearchController`) : rubrique « Produits sur Marketplace » en PREMIER (tous les mots doivent figurer dans titre/description/catégorie, boostées d'abord),
  onglet « Produits », suggestions de la barre du haut (`listings`). Le formulaire de recherche du fil envoie déjà vers `/search`.
- **Une discussion par annonce** : `Conversation::forListing($listing, $buyer)` (une par annonce + acheteur) ; `privateBetween()` et `createPrivate` ignorent les
  discussions d'annonce (`whereNull('listing_id')`). `MarketplaceOfferService::say()` accepte l'annonce : contact, offres, réponses, paiement sécurisé et remise y vont.
  Liste des messages : titre du produit + vignette ; page de discussion : bandeau du produit (photo, prix, statut, lien).
- **Publication vidéo** : barre de découpe façon TikTok dans le composeur (`create-post-modal.blade.php`, méthodes `trim*` du composant `createPost` dans `app.js`) :
  bande de 10 images, poignées début/fin, progression de lecture, lecture limitée à la partie gardée. Le choix part en `trim_start`/`trim_end` ; migration
  `2027_01_01_110000` (`post_media.trim_*`) ; `ProcessPostVideoJob` coupe avec `VideoProcessor::cut()` (réencodage exact) puis remet les colonnes à null.
  Sans ffmpeg la vidéo reste entière (comme tout le traitement vidéo). Pas encore branché sur « Créer un reel » (`reels/create.blade.php`, formulaire distinct).
- **Annonce : sélection multiple** : composant Alpine `listingMedia` (`app.js`) + `marketplace/form.blade.php` : chaque choix s'AJOUTE (champ de choix sans nom +
  champ `images[]` rempli via `DataTransfer`), grand aperçu, bande de vignettes numérotées avec ✕, « Mettre en couverture », ◀ ▶, bouton « Ajouter ».
- Tests : `FilAnnoncesTest` (réécrit : hors fil, boost, fin de boost, remboursement), `MarketplaceDiscussionsRechercheTest`, `TraitementVideosTest` (découpe réelle).
  Vérifié dans un vrai navigateur (Playwright) : 4 vignettes cumulées puis publication ; vidéo 20 s coupée de 0:05 à 0:15 → 10 s enregistrées.
- **Reste / idées** : découpe aussi sur « Créer un reel » ; essayer sur de vrais téléphones (glisser les poignées au doigt) ; pages d'admin « Commandes marketplace » et « Annonces et recours ».

### 2026-12-30 — Paramètres admin refaits, caméra arrière en live, statistiques abonnés/non-abonnés (session Sonnet)

- **Administration → Paramètres** (`/admin/settings`) : page refaite, chaque réglage est réellement lu par le code. Nouveau `App\Services\SiteConfig`
  (catalogue de réglages d'exploitation : recharge/envoi min-max, retraits auto, prix de l'étoile, abonnement de page, billets, marketplace, programme
  créateur, pubs dans les vidéos, durée du boost) stocké dans UNE ligne `settings` (`site.config`, JSON) et appliqué à `config()` au démarrage et avant
  chaque job (comme `FinanceRates`) ; seules les valeurs différentes du défaut sont stockées, « Remettre les valeurs par défaut » par section.
  Commissions/tarifs pub restent dans Finances. Réglages simples câblés : nom du site (`config('app.name')`), message de maintenance (seedé),
  modules dont **Jeux** (`games_enabled`, préfixe `games.`), limites médias (`MediaService::limits()` : image 1–50 Mo, vidéo/audio/PDF 5–300 Mo,
  1–20 fichiers ; côté serveur dans `CreatePostRequest` ET côté composeur via `window.__mediaLimits`). Réglages décoratifs supprimés (migration + seeder).
  Validation par champ (422 + aucun enregistrement partiel), journal d'audit avec avant/après, historique des dernières modifications sur la page.
- **Lives, caméra arrière** : le bouton « Retourner » retombait silencieusement sur la caméra avant (repli `getUserMedia({video:true})`) et ouvrait
  la 2ᵉ caméra avant de libérer la 1ʳᵉ (refusé sur la plupart des téléphones). `FilteredCamera.flip()` libère d'abord l'ancienne, exige la caméra
  demandée (`facingMode exact` → `deviceId` d'après le libellé → `ideal`), et rouvre l'ancienne en cas d'échec. Nouveau mode **2 caméras**
  (bouton « 2 caméras », incrustation à gauche, « Échanger ») dans le studio et pendant le live ; si l'appareil n'autorise qu'une caméra à la fois,
  un message l'explique. Vérifié dans Chromium avec 2 caméras factices ; PAS testé sur de vrais iPhone/Android.
- **Statistiques de publication** (`PostStatsController`) : répartition abonnés / non-abonnés (abonnés + amis d'un profil, abonnés d'une page, membres
  d'un groupe) pour la portée, les impressions, les réactions/commentaires/partages/favoris ; % de la base touchée ; courbes (SVG, sans dépendance)
  par jour (7/14/30 j, portée/impressions/interactions) et **heure par heure sur 48 h** (nouvelle colonne `post_impressions.first_seen_at`, migration
  `2026_12_29_110000`) avec vue cumulée. Les heures n'existent que pour les impressions enregistrées après ce déploiement. Corrigé : les barres
  `:style` string effaçaient leur couleur (passage à la syntaxe objet).
- **Admin → Utilisateurs : rôles** : menu « Rôle » (Membre / Modérateur / Administrateur) par ligne + filtre par rôle (`UserManagerController::role`,
  route `admin.users.role`, journal `admin_role_change` avec avant/après). Garde-fous : jamais soi-même ni un super-administrateur ; seul un
  super-administrateur nomme ou rétrograde un administrateur ; un administrateur gère membres et modérateurs ; « super-admin » n'est pas attribuable
  ici (commande artisan seulement). `AdminRolesTest`.
- **Journal d'audit lisible** : `App\Support\AuditLabels` (action en français, détails « avant → après » avec libellés des réglages, jamais de secret),
  recherche par acteur (nom, e-mail) ou IP, cible cliquable, **export CSV** (5 000 lignes max, protégé contre l'injection de formule, l'export est lui-même
  journalisé `admin_audit_export`). **Modération** : lien « Voir le contenu dans le site » (`ModerationService::urlOf`).
- **Admin → Finances** revue : les anciens chiffres « XOF aujourd'hui / ce mois / total » étaient des crédits de portefeuille (pas des revenus) et
  `whereMonth` ignorait l'année ; remplacés par recharges confirmées, commissions, dus aux membres, retraits à envoyer/versés (mois en cours réel).
  **Contrôle de cohérence** : somme des soldes = crédits − débits (sinon écart + portefeuilles fautifs). Transactions : filtres (membre, texte/référence,
  type, dates), libellés français, **export CSV** (`admin.finance.transactions`, journalisé `admin_finance_export`) ; tableau « Retraits traités
  récemment » (n'était pas affiché) ; confirmations avant Payé / Refuser / Offrir ; changements de taux lisibles dans le journal d'audit.
- **Admin → Publicités et boosts** refaite : l'équipe voit enfin CE QU'ELLE APPROUVE (visuel image/vidéo, titre, texte, bouton, adresse de destination
  avec alerte « non sécurisé » en http, public ciblé, emplacements, période, budget) ; les demandes en attente passent en premier ; compteurs (à traiter,
  actifs, dépensé, avance retenue), filtres par statut, pagination séparée campagnes/boosts, extrait de la publication boostée, résultats (dépensé, portée,
  affichages, clics, CTR). Approuver un boost à la main prévient maintenant l'annonceur (`BoostStatus: started`, comme l'approbation automatique).
  Rappel : toujours lancer `npm run build` avant de pousser (la CI `assets` échoue sinon).
- **Admin → Pages et groupes** : onglets d'état avec compteurs (pages : en ligne/vérifiées/non vérifiées/suspendues/hors ligne/signalées ; groupes : actifs/suspendus/signalés), recherche par nom **ou par propriétaire** (nom, e-mail, téléphone), tri (récents/abonnés ou membres/plus signalés), colonnes publications + dernière publication + signalements en attente (lien vers Modération) + abonnés payants. **Suspension : motif obligatoire** (colonnes `suspension_reason`/`suspended_at`, migration `2026_12_31_140000`), propriétaire notifié (`SpaceModerated` : suspendu, rétabli, badge accordé/retiré), double suspension refusée (409), motif « après signalement » enregistré par la modération. Badge vérifié (accorder/**retirer**) réservé aux administrateurs. Suppression d'une page par l'admin : résilie les abonnements payants comme côté propriétaire ; confirmation en tapant SUPPRIMER. **Bugs corrigés côté membre** : la page « Paramètres du groupe » n'avait aucune route (ajout `GET /groups/{group}/settings` + onglet « Paramètres » pour les administrateurs du groupe) ; son bouton « Supprimer » appelait la route admin avec l'identifiant (403/404) → nouvelle `DELETE /groups/{group}` pour le créateur ; le champ « Règles » n'était pas enregistré. Tests : `AdminPagesGroupesRevueTest`.
- **Ciblage du boost façon Facebook** (demande du propriétaire) : formulaire de boost → « Choisir le public » : pays (indicatif du téléphone), région du Bénin (ville du profil), ville, **catégorie de personnes** (étudiants, en activité, entrepreneurs/commerçants, créateurs, célibataires, couples, chercheurs d'emploi, nouveaux), **centres d'intérêt** (20, `config/targeting.php`), genre, âge, avec **audience estimée en direct** (`POST /ads/audience-estimate`, jamais de chiffre exact sous 20). Règle : OU dans une rubrique, ET entre rubriques ; tout ciblage n'atteint que les membres qui ont accepté la publicité personnalisée. Moteur : `App\Services\Ads\AudienceTargeting` (nettoyage, profils groupés, correspondance, estimation) + `InterestClassifier` (mots-clés). Intérêts : choisis à l'inscription (facultatif) et dans Profil → À propos (`PUT /profile/interests`, `users.interests`) **et** déduits de ce que le membre regarde (`php artisan interests:refresh`, chaque nuit 03:30, table `user_interests`, seulement avec consentement ; vue = 1, réaction/commentaire/favori = 3, seuil 6 sur 30 j). Migration `2026_12_31_130000`. Tests : `BoostCiblageTest`. À savoir : les membres existants n'ont pas d'intérêts choisis tant qu'ils ne les renseignent pas ; ceux qui ont accepté la pub personnalisée en reçoivent de déduits dès la première nuit.
- **Boost flexible** (demande du propriétaire : accessible aux petits budgets) : budget minimum **25 XOF** (`ADS_BOOST_MIN`, réglable dans Finances → Taux, plancher admin 10) et durée **dès 30 minutes** (choix : 30 min, 1 h, 3 h, 12 h, 1 j, 3 j, 7 j, 14 j, 30 j ; API `duration_minutes`, `duration_days` toujours accepté). Colonne `post_boosts.duration_minutes` (migration `2026_12_31_110000`, remplie pour les anciens boosts ; ramène à 25 un ancien minimum de 200 enregistré par l'admin). `PostBoost::durationMinutes()/durationLabel()`. Plafond journalier = budget ÷ max(durée en jours, 1) × 1,5. `ads:settle` passe d'horaire à **toutes les 5 minutes** pour que les boosts courts soient clôturés et remboursés vite. Cadeaux live : déjà dès 10 XOF (10/25/50/100…). Tests : `BoostLibreServiceTest`.
- **Boost : bouton visible + WhatsApp** : bouton « Booster » sous chaque publication publique de son auteur (barre d'actions, à côté de « Statistiques » ; sur téléphone, première ligne pleine largeur), en plus du menu ⋯. Le formulaire de boost propose « Recevoir des messages sur WhatsApp » (numéro prérempli avec celui du compte, message d'accueil facultatif ; normalisé par `App\Support\Phone`, refus 422 si invalide, rien n'est débité). Colonnes `post_boosts.whatsapp_number/whatsapp_message/whatsapp_clicks` (migration `2026_12_31_100000`). Bouton vert « Écrire sur WhatsApp » sous la publication sponsorisée (fil/reels) et sur la page de la publication, via la route publique `boosts.whatsapp` (compte les clics puis redirige vers `wa.me`). « Mes boosts » : numéro, clics WhatsApp, ajout/modification/retrait même en cours de diffusion (`ads.boosts.whatsapp`). Tests dans `BoostLibreServiceTest`.
- **Admin → Vérifications** : fiche d'aide à la décision (lien vers le profil, ancienneté, abonnés, publications, e-mail confirmé, avertissements,
  refus précédents, compte suspendu), compteurs par statut, recherche, motifs de refus rapides (datalist), confirmations, note interne à l'acceptation.
  Chaque consultation d'une pièce d'identité est inscrite au journal d'audit (`admin_verification_document_view`) ; décision atomique (transaction +
  verrou) pour que deux administrateurs ne tranchent pas la même demande.
- Tests : `AdminParametresTest` (nouveau), `StatistiquesPublicationTest`, `LiveFavorisTest` étendus.

### 2026-12-29 — Icônes SVG, vidéo enregistrée à la caméra, publications audio (session Sonnet)
- **Icônes** : composant `<x-icon name="…" />` (`resources/views/components/icon.blade.php`, jeu de tracés dans `resources/icons.php`, style Lucide/ISC). Remplace les emojis du
  composeur, du menu latéral, du menu mobile, du menu du compte, des boutons d'appel (messagerie), de la salle d'appel et du bouton Statistiques. Ajouter une icône = une ligne dans `icons.php`.
  Les émojis restent là où ils sont du contenu (humeurs, réactions) et dans les pages légales.
- **Vidéo enregistrée** (composeur → Vidéo → « Enregistrer ») : `getUserMedia` + `MediaRecorder`, durée max 30 s / 1 / 3 / 5 / 10 min, compte à rebours, arrêt automatique, aperçu,
  « Recommencer », bascule caméra avant/arrière, erreurs en français (refus, pas de caméra, caméra occupée). 1,2 Mbit/s vidéo + 64 kbit/s audio (10 min ≈ 90 Mo). WebM (Chrome/Firefox) ou MP4 (Safari),
  republié comme vidéo normale puis converti par `ProcessPostVideoJob`. Ce n'est PAS un live. La caméra/le micro sont coupés dès qu'on quitte l'onglet ou ferme le composeur.
- **Audio** (composeur → Audio) : tous formats (mp3, wav, m4a, aac, ogg/oga/opus, flac, weba, wma, amr, aiff, midi…) — reconnaissance par type MIME **ou extension** (`MediaService::isAudio`,
  car m4a/wma sont souvent détectés « video/* »). Enregistrement de la voix au micro possible. **Pochette** facultative (`audio_cover`, image redimensionnée, stockée comme `thumbnail`).
  Lecteur `<x-audio-player>` + Alpine `audioPlayer` (play/pause, progression, durée, un seul son à la fois, vue comptée à la première lecture). `posts.type` = `audio`.
- Validation `CreatePostRequest` : limite portée de 100 à 300 Mo, liste de types remplacée par une règle `MediaService::isAccepted` (photo, vidéo, audio, PDF). nginx/PHP acceptent déjà 512 Mo.
- Tests : `PublicationAudioVideoTest` (16). Suite complète : 830 OK. Vérifié dans Chromium (caméra simulée) : enregistrement → publication, audio + pochette → lecteur → lecture.
- **Icônes, 2ᵉ passage** : cartes de publication (menu ⋮, confidentialité, favori, épingle, commentaires), et 180 emojis « icône » remplacés automatiquement dans 69 vues (profil, événements, pages, groupes, marketplace, messagerie…)
  par `<x-icon>` (règle : emoji placé juste après un `>` ; pas dans les `<option>`, ni les chaînes JS/`x-text`, ni les pages légales). Il reste des emojis dans les chaînes Alpine/JS (`x-text`) et les grands pictogrammes de pages vides : à convertir au fil de l'eau.
- **Icônes, 3ᵉ passage** : `App\Support\IconMap` (emoji → icône) ; `<x-icon>` et `<x-empty>` acceptent un nom d'icône OU un emoji, ce qui couvre les tableaux de données PHP (notifications, tableau de bord admin, journal d'activité, annonces du fil).
  Emojis volontairement conservés : réactions/humeurs, textes de notifications enregistrés en base, écrans de résultat des jeux.
- **Audio grand format** : `<x-audio-player>` = pochette pleine largeur (16:9, comme une publication ordinaire), grande icône lecture au centre (toucher = lecture/pause), barre de progression + durée visibles seulement après le premier lancement.
  Vidéos : grande icône lecture au centre de la miniature, disparaît au démarrage.
- **Statistiques** : bouton « Statistiques » en PREMIER (à gauche) de la barre du bas de chaque publication pour l'auteur / l'équipe de la page / les admins (le détail reste privé : les autres membres ne le voient pas). Barre compacte sous 480 px.
- Non vérifié : enregistrement sur un vrai téléphone (iOS Safari/Android Chrome) ; il demande HTTPS (déjà le cas en production).

### 2026-12-28 — Revue de l'administration : tableau de bord statistique (session Sonnet)
- Les 14 écrans admin s'ouvrent sans erreur (users, modération, finances, pubs, pages, groupes, ventes sécurisées, vérifications, recours, annonces, audit, paramètres).
- `/admin` refait (`App\Services\AdminStats`, `Admin\DashboardController`) : période 7/30/90 j, file « à traiter » (signalements, recours, boosts, vérifications,
  retraits, litiges), membres (en ligne, actifs 24 h / 7 j / 30 j), courbes (inscriptions, publications, interactions, commissions), activité par module,
  argent (commissions réelles `platform_revenues`, volume, portefeuilles, séquestre, retraits à payer — réservé super-admin/admin), publications les plus vues.
  L'ancien « Revenus » additionnait tous les crédits de portefeuille (recharges comprises) : trompeur, remplacé par les commissions.
- **Mot de passe admin perdu** : `php artisan admin:reset-password` (remet le compte `admin@attasabook.com` à la valeur de `ADMIN_PASSWORD`). Sans accès shell :
  mettre la nouvelle valeur dans `ADMIN_PASSWORD` sur Coolify, ajouter `ADMIN_PASSWORD_RESET=true`, redéployer web, puis **supprimer `ADMIN_PASSWORD_RESET`**
  (sinon chaque démarrage écrase le mot de passe). Fait le 2026-12-28 (commit 65130e7).
- Restent à améliorer (non fait) : page Paramètres quasi vide (un seul réglage), liste des utilisateurs sans pagination visible ni attribution de rôles.

### 2026-12-27 — Jeux (course + football), annonces/emplois/avis/événements dans le fil, statistiques de publication, membres en ligne des groupes (session Sonnet)
- **Compteur de notifications (K2)** : le chiffre disparaît à l'ouverture de la cloche, de la page notifications et d'une conversation (commit e642d56, déployé).
- **Jeux (commit 7d39f74)** : `/games` = Course, Football, Échecs. Moteurs canvas dans `resources/js/games/` (`gamekit`, `race`, `football`, `arcade`),
  chargés à la demande (`window.loadArcade`). Solo contre l'IA (facilité, tours/minutes) ou **invitation d'un ami** : table `game_rooms`
  (`GameRoom`, `ArcadeController`, notif `GameRoomInvited`, catégorie `games`), canal privé `game.{id}` (routes/channels.php), synchro par *whispers* Echo
  (course : positions ; football : l'hôte simule et envoie des instantanés ~15 Hz, l'invité envoie ses touches). Résultat officiel calculé côté serveur
  (course : meilleur temps ; football : score de l'hôte ; abandon = victoire de l'autre). Commandes clavier + tactile (boutons, joystick flottant).
  **Limites** : jeux 2D arcade, pas de qualité PS5 ; résultats rapportés par les clients (pas d'enjeu d'argent à ce stade) ; le multijoueur exige que
  Reverb soit joignable en wss ; non testé à deux navigateurs réels (pas de Reverb local) — à essayer avec 2 téléphones.
- **Fil d'actualité (F2)** : annonce Marketplace, offre d'emploi, avis de page, événement public/amis → une vraie publication (`posts.type` =
  listing|job|review|event + `attachable_type/id`) créée par `FeedAnnouncementService` (appelé par les contrôleurs de création ; `AppServiceProvider` met à jour
  / retire la carte quand l'objet est modifié, supprimé, archivé, fermé, annulé…). La carte (`components/post-attachment`) renvoie vers la page d'origine.
  Visibilité = règles habituelles des publications (blocages, groupes, pages). Événement privé = jamais dans le fil. Rattrapage des 30 derniers jours
  à la migration (`php artisan feed:annonces-rattrapage`). Migration : `posts.type` n'est plus un enum (varchar 20).
- **Statistiques (S2)** : bouton 📊 « Statistiques » sous chaque publication (auteur, équipe « insights » de la page, admins) → panneau : portée
  organique / boostée, impressions, réseau vs hors réseau, boost (clics, CTR, dépensé, coût pour 1 000), réactions par type, commentaires, partages,
  favoris, taux d'engagement, courbe 7/14/30 jours. Le fil envoie les impressions (`POST /posts/impressions`, publication ≥ 50 % visible 1 s,
  table `post_impressions`, un membre = une portée par jour). **Les chiffres d'impressions démarrent au déploiement** (pas d'historique).
- **Groupes (G2)** : « N en ligne » dans l'en-tête du groupe (actualisé chaque minute, 6 visages) et page Membres (pastille verte). « En ligne » =
  actif < 5 min et statut non masqué. `GET /groups/{g}/online`.
- **Tests** : 809 OK. **À faire / idées** : essayer les jeux à deux ; compte super-admin = `admin@attasabook.com`, mot de passe = variable Coolify `ADMIN_PASSWORD`
  (à changer après la première connexion).

### 2026-12-26 — Notifications : cause racine corrigée (file d'attente), messages, publications, hashtags suivis, invitation push (session Sonnet)
- **Cause racine** : en production `REDIS_QUEUE=attasa_queue`, mais le worker n'écoutait que `default,media` → AUCUNE tâche mise en file
  (notifications, e-mails, push, diffusion temps réel, envois de retrait) n'était traitée. `docker/entrypoint.sh` écoute désormais
  `REDIS_QUEUE,default,media` (déployé, le worker a vidé l'arriéré : voir ses logs). **Piège** : toute nouvelle file nommée doit figurer dans `QUEUE_NAMES`.
- **Messages** : tout nouveau `Message` (observer `Message::booted`, donc aussi Marketplace/vœux/réponses de story) → alerte temps réel sur
  le canal privé `user.{id}` (`NewMessageAlert`) : pastille sur l'icône messages (`/messages/unread-count`), toast, notification système si
  l'onglet est caché ; push si le membre est inactif depuis 15 s (`PUSH_ONLINE_WINDOW`) et abonné. Sourdine/« messages » coupé respectés.
- **Invitation push** : bandeau « Ne ratez plus rien » (`partials/push-prompt`, store Alpine `push`) 6 s après l'arrivée, « Plus tard » = 7 jours ;
  un appareil déjà autorisé est réabonné silencieusement à chaque visite. Avant, il fallait aller dans Paramètres → Notifications (personne ne le faisait).
- **Nouvelles publications** : `NotifyNewPostAudience` (amis + abonnés pour une publication publique, amis seulement si « amis » ; jamais privé/page/groupe)
  → `NewPostPublished` (catégorie `new_posts`). Anti-spam dans `config/feed.php` `post_notifications` : 1 alerte par auteur et par personne / 3 h,
  12 / jour, ignore bloqués et déjà mentionnés. Publication programmée : tâche différée à l'heure de parution (mentions comprises).
- **Hashtags** : bouton « Suivre ce hashtag » (page `/hashtag/{nom}`, table `hashtag_follows`) → `HashtagPostPublished` (catégorie `followed_hashtags`).
- **Mentions** : @pseudo dans publications ET commentaires/réponses (déjà notifiées) + autocomplétion @ dans les commentaires (nouveau).
  Toast : texte brut (plus d'injection HTML via un nom). Réglages notifications : 2 nouvelles catégories.
- Tests : `NotificationsPublicationsTest` (16). Reste : surveiller les logs du worker ; Reverb doit être joignable (wss) pour le temps réel.

### 2026-12-25 — Retraits Mobile Money automatiques, icône Amis, cartes de stories (session Sonnet)
- **Retraits** : un retrait « Mobile Money » (numéro BJ/CI/SN/ML/BF/NE/TG/GN/CM/GA/CG/CD) est envoyé automatiquement via
  CinetPay Transfert (`CinetPayTransferGateway`, job `SendWithdrawalPayout`, 4 essais). Statuts : `pending` → `processing`
  (envoi accepté) → `paid` (VAL) ou `rejected` + remboursement du portefeuille (REJ/échec). Le statut est **toujours relu chez
  CinetPay** (webhook `/webhooks/cinetpay-transfer` + commande `withdrawals:sync` toutes les 10 min) : une notification
  seule ne solde rien. Si l'envoi échoue (solde de transfert insuffisant, etc.) le retrait reste `pending` avec `payout_error`
  visible dans Finance admin, bouton « Réessayer », et paiement/refus manuels toujours possibles. Montant multiple de 5 exigé.
  Config : `CINETPAY_TRANSFER_PASSWORD`, `CINETPAY_TRANSFER_BASE_URL` (défaut `https://client.cinetpay.com/v1`), `WITHDRAWAL_AUTO`.
  **Non vérifié contre l'API réelle** (hôte injoignable depuis le bac à sable ; formats écrits d'après la doc et testés avec
  des réponses simulées) : au premier vrai retrait, surveiller les logs et `payout_error`. L'IP du serveur devra peut-être
  être autorisée dans le back-office CinetPay.
- **Menus** : « Amis » (avec pastille des demandes reçues) juste après Marketplace, en haut (ordinateur) et en bas (mobile).
- **Stories** : bande de cartes photo/vidéo avec pastille ronde de l'auteur, carte « Créer une story » ; suggestions « Personnes à connaître » refaites.
- Tests : 766 OK (`RetraitsAutomatiquesTest`, `MenusAmisEtStoriesTest`). Reste : voir « À faire par le propriétaire ».

### 2026-12-24 — Mentions de groupe, visiteurs sur lives/hashtags/pages, vérification de la rémunération live (session Sonnet)
- **Rémunération des créateurs (cadeaux live) : fonctionnelle de bout en bout, vérifiée par test** (`RemunerationLiveBoutEnBoutTest`) :
  le fan envoie des cadeaux (`POST /live/{id}/badges`) → portefeuille du créateur crédité de 80 % (`monetization.badge_creator_share`),
  20 % au registre `PlatformRevenue` → résumé de fin de live (`summary.earned`, `commission`) → retrait (`POST /wallet/withdraw`, PIN
  + moyen de paiement) → l'admin le marque payé ou le refuse (créateur remboursé). Solde insuffisant = refus (400), rien d'enregistré.
  **Dépend encore du propriétaire** : clés CinetPay pour que les fans rechargent seuls (sinon crédit manuel par un admin) ; les
  paiements de retrait sont **manuels** (l'admin envoie l'argent puis clique « payé » dans `/admin/finance`).
- **Mentions de groupe** (`App\Support\MentionGroups`, `MentionService::notifyGroups`, job `NotifyGroupMention`) : `@amis` (amis
  acceptés), `@abonnes`/`@followers`, `@public`/`@tous`/`@everyone`/`@alaune` (« à la une » : amis + abonnés prévenus **et**
  publication mise en avant `posts.featured_until` pendant 24 h : ×5 au classement + éligible à la découverte). Garde-fous :
  `@public`/`@abonnes` seulement si la publication est publique, `@amis` aussi pour « amis » ; bloqués exclus ; une alerte par
  publication et audience ; quota 5 publications/jour/auteur ; 2000 destinataires max (`config/feed.php` → `group_mentions`).
  Seulement dans les **publications** (pas les commentaires, où le mot s'affiche en pastille sans prévenir personne). Mots réservés :
  impossibles comme pseudo (profil + génération d'inscription) ; la migration renomme les éventuels pseudos existants.
  Autocomplétion `@` dans le composer (amis / abonnés / tout le monde + membres via `/search/suggest`).
- **Visiteurs sans compte** : `/live` (grille des lives publics), `/live/{id}` (regarde et écoute via jeton LiveKit « spectateur seul »
  `POST /live/{id}/visiteur`, compteurs + 25 derniers messages par `GET /live/{id}/apercu` toutes les 10 s, chat/cœur/cadeau →
  invitation à se connecter), `/hashtag/{nom}`, `/pages` (liste + recherche), `/pages/{slug}` (publications publiques, avis, « suivre »
  → connexion). Contenu privé/non publié/banni = 404. Sitemap et robots complétés. `RoutesProtegeesTest::PUBLIQUES` mis à jour.
  Le hashtag d'un membre utilise désormais la vraie visibilité (blocages) au lieu de `privacy = public` brut.
- **Bug trouvé et corrigé** : le lecteur de stories interceptait la touche **espace sur toute la page** (même fermé) → impossible de
  taper des espaces dans une publication ou un commentaire. Maintenant seulement quand le lecteur est ouvert et hors champ de saisie.
- Vérifié : 753 tests OK ; navigateur (Playwright) : autocomplétion, pages visiteur, modale de connexion depuis le live.
  **Non vérifiable ici** : lecture vidéo côté visiteur — dans ce bac à sable le WebRTC échoue aussi pour un membre ; le jeton est
  testé (lecture seule, identité `g…`).
- **Reste / par où commencer** : détail d'annonce `/marketplace/{id}` pour visiteurs ; mentions de groupe dans les commentaires (si
  voulu) ; compteur de visiteurs anonymes dans l'audience d'un live ; retrait automatique via transfert CinetPay (aujourd'hui manuel).

### 2026-12-21 — Son des stories + hors ligne renforcé (session Sonnet)
- Bug corrigé : le lecteur de stories (`components/stories-viewer.blade.php`) créait la `<video autoplay>` dès le chargement du
  fil (lecteur masqué mais `story` non nul) → son au démarrage. Maintenant `x-if="isOpen && …"` : aucune vidéo avant le clic ;
  fermeture = vidéo détruite ; durée de la barre de progression = durée réelle de la vidéo.
- Hors ligne (TTL 1 h conservé, `public/sw.js` v5, `resources/js/offline.js`) : (1) les médias des stories sont gardés dès
  l'affichage du fil (événement `offline-precache` émis par `storyViewer.init`) ; (2) préchargement des sections
  (membre : `/ /reels /watch /marketplace /stories /lives /notifications` ; visiteur : `/ /videos /annonces`), toutes les
  20 min, pages + images/vidéos repérées dans leur HTML (`prefetch` côté SW) ; (3) vidéos conservées aussi sur données mobiles
  par défaut (`videos: 'always'`, réglable) sauf mode économie de données ; (4) les visiteurs ont le hors ligne sur leurs
  pages publiques (en-tête `X-Attasa-Guest`, meta `attasa-guest`) ; (5) plus de POST « story vue » hors ligne.
- Vérifié en navigateur (Playwright, `setOffline`) : aucune vidéo de story au chargement ; story lue après clic ; fil, story
  et pages visiteur ouverts hors ligne. 723 tests OK.
- **Reste** : voir l'entrée suivante ; sinon lives/hashtags/pages pour visiteurs. Limite connue : les vidéos > 80 Mo ne sont
  pas gardées hors ligne ; budget médias 300 Mo (`MEDIA_BUDGET`).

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
