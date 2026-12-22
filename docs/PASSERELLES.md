# Passerelles de paiement (FedaPay, CinetPay, PayDunya, KKiaPay) — administration et extension

Les clés des prestataires se saisissent **dans l'administration** (Administration → **Passerelles de paiement**, adresse `/admin/payment-providers`),
jamais dans le dépôt ni dans le chat. Elles sont chiffrées en base (clé `APP_KEY`), masquées à l'écran, absentes du journal d'audit.

## Ce que fait chaque prestataire

| Prestataire | Recharges (Mobile Money, carte) | Retraits automatiques | Pays par défaut |
|---|---|---|---|
| **FedaPay** | oui (page de paiement FedaPay) | oui : Bénin (MTN, Moov, Celtiis), Togo (Mixx, Moov), Côte d'Ivoire (MTN) | BJ TG CI NE SN |
| **CinetPay** | oui | oui (service « Transfert ») : tout opérateur des pays listés | CI SN ML BF NE TG BJ GN CM CD GA CG |
| **PayDunya** | oui | oui (déboursement, mode production seulement) : Orange, MTN, Moov, Wave, Free, T-Money, Celtiis | SN CI BJ TG ML BF CM |
| **KKiaPay** | oui (widget) | **non** (pas d'API d'envoi d'argent aux membres) | BJ CI TG SN NE |

## Comment le prestataire est choisi

1. Seuls les prestataires **activés** et dont **toutes les clés obligatoires** sont saisies sont utilisés (CinetPay reste utilisable via les variables
   `CINETPAY_*` tant qu'aucune ligne n'existe en base ; dès qu'on l'enregistre dans l'administration, la base l'emporte).
2. **Recharge** : on propose d'abord ceux qui couvrent le pays du membre (indicatif de son téléphone), puis les autres (les cartes marchent partout) ;
   à égalité, **priorité** la plus basse d'abord. Le membre choisit si plusieurs sont proposés.
3. **Retrait** : on ne retient que les prestataires qui couvrent le pays **et l'opérateur** du numéro Mobile Money. Le premier de la liste reçoit l'ordre ;
   s'il **refuse définitivement** (solde insuffisant, opérateur non pris en charge…), le suivant est essayé ; en cas de **panne passagère** on réessaie chez
   **le même** prestataire (on ne sait pas si l'ordre est parti : jamais deux envois). Si tous refusent, le retrait reste « à traiter » avec la raison,
   et un administrateur peut cliquer « Réessayer » ou payer à la main (Finances).

## Sécurité (à ne pas affaiblir)

- Le **statut d'un paiement ou d'un envoi vient toujours d'un appel serveur à serveur** au prestataire. Le retour du navigateur et les notifications
  servent seulement à savoir **quoi** vérifier.
- Le montant confirmé doit égaler le montant demandé ; la transaction lue doit porter **notre référence** (FedaPay `merchant_reference`, PayDunya
  `custom_data.reference`, KKiaPay `partnerId`) ; une transaction KKiaPay ne sert qu'une fois.
- Notifications : FedaPay `X-FEDAPAY-SIGNATURE` (`t=…,s=HMAC-SHA256("t.corps", secret du webhook)`, tolérance 10 min), KKiaPay `x-kkiapay-secret`,
  PayDunya `hash = SHA-512(clé principale)`. Signature fausse → HTTP 401, rien n'est traité. Prestataire en panne → HTTP 500 pour qu'il renvoie.
- Crédit idempotent (verrou + `credited_at`) : une notification reçue dix fois ne crédite qu'une fois.

## Pas à pas FedaPay (le premier à brancher)

1. <https://app.fedapay.com> → compte entreprise actif → **Paramètres → Clés API** : copier la **clé secrète** (`sk_live_…` en production).
2. Administration Attasa → Passerelles de paiement → carte **FedaPay** : coller la clé, mode **Production**.
3. FedaPay → **Webhooks → Créer un webhook** : URL = l'adresse « Webhook » copiée depuis la carte FedaPay (`…/webhooks/fedapay`), tous les événements.
   Ouvrir le webhook, copier sa **clé secrète** (`wh_…`), la coller dans « Secret du webhook » côté Attasa.
4. Cocher **Activer**, **Enregistrer**, puis **Tester la connexion** : le solde FedaPay s'affiche.
5. Faire une **première recharge de 100 XOF** avec un vrai numéro, vérifier qu'elle est créditée (Finances → Paiements), puis un **premier retrait** de
   quelques centaines de XOF vers son propre numéro.
6. Pour les retraits : le **solde FedaPay doit être approvisionné** (les retraits sortent de ce solde). Les fonds encaissés par carte/Mobile Money
   deviennent disponibles après un délai FedaPay (à confirmer avec leur support).

## Ajouter un autre prestataire (Flutterwave, pawaPay, Moneroo…) — une classe

1. `app/Services/Payments/XxxGateway.php` implémentant `Contracts\TopupGateway` : `key()`, `configured()`, `initialize()` (crée le paiement, renvoie l'URL),
   `verify()` (relit le statut chez le prestataire), `testConnection()`, `handleWebhook()` (vérifie la signature, renvoie le paiement/retrait à re-vérifier).
2. Si le prestataire sait envoyer de l'argent : `XxxPayoutGateway` implémentant `Contracts\PayoutGateway` (`supports`, `send`, `check`) ; garder l'identifiant
   du prestataire dans `payout_reference` pour qu'un nouvel essai ne crée pas un second envoi.
3. Une entrée dans `ProviderCatalog::ALL` (libellé, champs de clés, pays par défaut, pas à pas) : la carte d'administration apparaît toute seule.
4. Ajouter son nom à `whereIn('provider', [...])` de la route `webhooks.provider` dans `routes/web.php`.
5. Tests avec `Http::fake` (voir `tests/Feature/PasserellesPaiementTest.php`).

## Limites connues (honnêtes)

- Les appels réels aux prestataires **n'ont pas pu être exécutés depuis le serveur de développement** (pas de clés, réseau restreint) : le code suit leur
  documentation officielle (FedaPay : lue en entier ; PayDunya : lue ; KKiaPay : widget + API de vérification d'après la documentation du SDK,
  point d'accès `…/api/v1/transactions/status` à valider en bac à sable). **Surveiller la première recharge et le premier retrait de chaque prestataire.**
- KKiaPay : pas d'envoi d'argent ; PayDunya : le déboursement n'existe qu'en production ; FedaPay : Moov Togo (`moov_tg`) et Celtiis (`sbin`) à confirmer en réel.
- Frais de retrait chez le prestataire : à lire dans leur grille tarifaire (non couverts par les frais du membre, réglés dans Finances).
- Aucun contrôle d'identité (KYC) avant gros retrait n'est codé : voir le plafond et le contrôle manuel au-dessus de `auto_max`.
