# Brancher CinetPay (recharge et retraits Mobile Money) — pas à pas

> Depuis le 2027-01-06, les clés se saisissent dans **Administration → Passerelles de paiement** (voir `docs/PASSERELLES.md`) ; les variables `CINETPAY_*` ci-dessous
> restent acceptées tant qu'aucune ligne CinetPay n'est enregistrée en administration.

But : que les membres (Bénin, Togo, Côte d'Ivoire, Sénégal…) puissent **recharger** Attasa Pay avec leur Mobile Money ou leur carte,
et **retirer** leurs gains sur leur Mobile Money. Le code est prêt ; il manque les comptes et les clés (qui ne vont jamais dans le dépôt).

> Ce guide a été écrit sans pouvoir ouvrir le site de CinetPay depuis le serveur de développement. Les noms exacts des menus du
> back-office peuvent donc différer légèrement : en cas de doute, le support CinetPay (via le chat de leur site) tranche en 2 minutes.
> Ce qui est certain : « Intégrations » donne `APIKEY` et `SITEID` (documentation officielle CinetPay).

## Étape 1 — Créer le compte marchand CinetPay

1. Ouvrir <https://cinetpay.com> → **Créer un compte** (compte « marchand »).
2. Remplir l'identité de l'entreprise ou de la personne, puis déposer les pièces demandées (pièce d'identité, et selon le pays :
   registre de commerce / IFU ou équivalent). C'est la **validation (KYC)** : elle peut prendre de quelques heures à quelques jours.
3. Choisir les **pays** et **moyens de paiement** à activer. Cocher au minimum : **Bénin** (MTN MoMo, Moov Money), **Togo**
   (T-Money, Flooz), Côte d'Ivoire, Sénégal, Burkina, Mali… selon vos membres, plus **Visa/Mastercard**.
   Tous ces pays utilisent le franc CFA (XOF) : aucune conversion de devise.

## Étape 2 — Récupérer les 3 clés de paiement (recharge)

Dans le back-office CinetPay (espace marchand) :

1. Menu **Intégrations** (le menu qui affiche votre `APIKEY` et votre `SITEID`).
2. Noter : **API Key** → `CINETPAY_API_KEY`, **Site ID** → `CINETPAY_SITE_ID`, et la **clé secrète** si elle est affichée → `CINETPAY_SECRET_KEY`.
3. Si le back-office demande une **URL de notification / de retour**, ne rien y mettre de fixe : Attasa envoie la bonne adresse à
   chaque paiement (`/webhooks/cinetpay` et `/wallet/topup/return` sur votre domaine).

## Étape 3 — Activer les retraits automatiques (service « Transfert »)

Sans cette étape, tout fonctionne mais **chaque retrait est envoyé à la main** par un administrateur (Administration → Finances).

1. Dans le back-office CinetPay, activer le service **Transfert** (si absent du menu : le demander au support CinetPay, il est souvent
   soumis à validation).
2. Définir le **mot de passe API de transfert** (c'est un mot de passe distinct du mot de passe de connexion) → `CINETPAY_TRANSFER_PASSWORD`.
3. **Approvisionner le solde de transfert** : c'est la réserve d'où partent les retraits des membres (CinetPay propose de virer
   vos fonds de paiement vers le solde de transfert). Si ce solde est trop bas, le retrait reste « en attente » avec l'erreur
   visible dans Administration → Finances, et vous pouvez cliquer « Réessayer » après avoir rechargé.
4. Demander au support si l'**adresse IP du serveur** doit être autorisée pour l'API de transfert (certains comptes l'exigent).
   L'IP du serveur Coolify : celle de `coolify.artbenshow.com` (169.58.169.169).
5. Vérifier que les opérateurs **Bénin** (indicatif 229) et **Togo** (indicatif 228) sont bien disponibles pour les transferts sur votre
   compte ; sinon CinetPay répond « OPERATOR_NOT_AVAILABLE » et le retrait reste à envoyer à la main.

## Étape 4 — Saisir les clés sur Coolify (une seule fois)

Ne les envoyez à personne, ne les mettez pas dans le dépôt : elles se saisissent directement dans Coolify.

1. Ouvrir <https://coolify.artbenshow.com> → **Projects** → **ATTASSA** → environnement **production**.
2. Ouvrir l'application **attasa-web** → onglet **Environment Variables** → bouton **+ Add** pour chaque ligne :

| Nom | Valeur |
|---|---|
| `CINETPAY_API_KEY` | l'API Key de l'étape 2 |
| `CINETPAY_SITE_ID` | le Site ID de l'étape 2 |
| `CINETPAY_SECRET_KEY` | la clé secrète de l'étape 2 (si elle existe) |
| `CINETPAY_TRANSFER_PASSWORD` | le mot de passe de transfert de l'étape 3 |

3. Refaire **exactement les mêmes lignes** dans **attasa-queue** et **attasa-scheduler** (le retrait part depuis la file d'attente,
   le suivi depuis le planificateur). `attasa-reverb` n'en a pas besoin.
4. Dans chacune des 3 applications : bouton **Redeploy** (ou **Restart**). Attendre « Running (healthy) ».

Réglages facultatifs (mêmes écrans, valeurs par défaut déjà bonnes) : `CINETPAY_CHANNELS` (`ALL` = Mobile Money + cartes),
`WITHDRAWAL_AUTO` (`true`).

## Étape 5 — Tester avec de petits montants

1. Se connecter avec un compte membre → **Attasa Pay** → **Recharger** → 100 ou 500 XOF → payer avec son Mobile Money.
   Retour sur Attasa Pay : le solde augmente après confirmation (quelques secondes).
2. Retrait : Attasa applique des garde-fous (voir ci-dessous). Pour tester sans attendre, dans **Administration → Finances → Taux**,
   mettre temporairement « Retrait minimum » à 100 et « blocage des recharges récentes » à 0, faire un retrait de 100 XOF vers
   son numéro (Bénin/Togo…), vérifier la réception, puis **remettre les valeurs normales**.
3. Dans **Administration → Finances**, le retrait passe de « en cours » à « payé ». En cas de problème, la raison est affichée
   (`payout_error`) et le retrait peut toujours être payé ou refusé à la main.

## Garde-fous de retrait (réglables dans Administration → Finances → Taux, sans redéploiement)

| Réglage | Valeur par défaut | Rôle |
|---|---|---|
| Retrait minimum | 5 000 XOF | |
| Plafond par demande | 200 000 XOF | limite l'exposition en cas de compte piraté |
| Plafond sur 24 h glissantes | 300 000 XOF | idem |
| Demandes maximum sur 24 h | 3 | empêche de vider un compte par petites sommes |
| Envoi automatique jusqu'à | 100 000 XOF | au-delà, la demande attend le contrôle d'un administrateur (bouton « Contrôlé : envoyer maintenant ») |
| Ancienneté minimale du compte | 48 h | bloque les comptes créés pour frauder |
| Blocage des recharges récentes | 24 h | l'argent rechargé reste dépensable dans Attasa mais n'est pas retirable avant 24 h (une carte volée peut être contestée) ; les gains (cadeaux, ventes…) restent retirables tout de suite |

Un compte suspendu ou désactivé ne peut pas retirer. Le PIN à 4 chiffres reste exigé (verrouillé 30 min après 5 erreurs).

## Coût et trésorerie à garder en tête

- CinetPay prélève une commission sur chaque recharge (de l'ordre de 2 % d'après des sources tierces, **à confirmer dans votre contrat**).
  Les frais de transfert sont aussi à confirmer. Si besoin, répercutez-les avec « Frais de retrait (%) » (Administration → Finances → Taux).
- L'argent des membres qui n'a pas été retiré reste une dette d'Attasa envers eux : gardez de quoi payer les retraits (voir le
  contrôle d'intégrité de la page Finances).
- Garder de l'argent de clients dans un portefeuille peut relever d'un agrément de monnaie électronique (zone UEMOA) : à valider avec un juriste.
