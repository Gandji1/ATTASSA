# Gestion financière d'Attasa Book

Tout l'argent passe par le **portefeuille Attasa Pay** de chaque membre (montants en XOF). Aucun franc n'est créé ou perdu sans trace.

## Entrées d'argent
| Origine | Comment | Trace |
|---|---|---|
| Recharge (Mobile Money, carte) | FedaPay / CinetPay / PayDunya / KKiaPay (Administration → Passerelles de paiement) → le portefeuille n'est crédité qu'après confirmation serveur à serveur | `payment_transactions` + `wallet_transactions` |
| Crédit offert par Attasa | Administration → Finances → « Offrir des crédits » (promotion, test) | `wallet_transactions` + `platform_revenues` (dépense) + journal d'audit |

## Dépenses entre membres (cadeaux de live, pourboires, étoiles, abonnements de pages)
Une seule opération atomique (`Wallet::transfer`) :

1. le portefeuille de l'acheteur est **débité du montant total**, seulement si le solde suffit (`UPDATE … WHERE balance >= montant` : impossible de dépenser deux fois le même solde) ;
2. le portefeuille du créateur est **crédité de sa part** (cadeaux de live : 80 %, `BADGE_CREATOR_SHARE`) ;
3. la **commission d'Attasa** (la différence) est inscrite dans `platform_revenues`, dans la même transaction.

Pour chaque opération : débit acheteur = crédit créateur + commission. Les billets d'événements (95 %) inscrivent leur commission au règlement.
Si le solde est insuffisant, rien n'est écrit (ni cadeau, ni trace) et le spectateur est invité à recharger.

## Sorties d'argent
Le créateur demande un retrait (minimum 5 000 XOF, `WITHDRAWAL_MIN`) vers Mobile Money ou banque : la somme est retenue immédiatement, un administrateur envoie l'argent puis marque « payé » (ou refuse : remboursement intégral).

## Suivi
Administration → **Finances** : commissions du jour / du mois / depuis le début, détail par source (cadeaux, pourboires, étoiles, abonnements, billets, crédits offerts), cadeaux du mois, soldes détenus, retraits à traiter, recharges récentes.

## Taux réglables par l'administration
Administration → Finances → **Taux de commission et retraits** : part gardée par Attasa sur les cadeaux de live, étoiles, abonnements de pages, billets, pourboires ; frais et minimum de retrait. Appliqué aussitôt aux opérations suivantes (sans redéploiement) et inscrit au journal d'audit (avant/après). Les valeurs du `.env` ci-dessous ne servent que de valeurs par défaut.

## Qui reçoit quoi, et quand
- **Instantané** : à chaque cadeau/pourboire/étoile/abonnement/billet, la part du bénéficiaire est créditée sur son portefeuille et la commission d'Attasa inscrite au registre, dans la même transaction. Rien n'attend la fin du live.
- À la fin du live, le bilan indique le **gain net** (ce qui est déjà dans le portefeuille) et la commission ; le créateur retire ensuite sa part (Mobile Money / banque).
- L'argent réel des recharges est sur le compte marchand CinetPay du propriétaire ; les soldes des membres sont une dette envers eux ; les commissions sont la marge d'Attasa (Finances → Trésorerie donne les repères).
- Les ventes du Marketplace ne passent pas par le portefeuille (accord et paiement entre membres) : pas de commission sur elles.

## Réglages (variables d'environnement)
`BADGE_CREATOR_SHARE` (0,80), `TIP_COMMISSION` (0,05), `STAR_PRICE` / `STAR_CREATOR_SHARE`, `PAGE_SUBSCRIPTION_SHARE`, `EVENT_TICKET_SHARE`, `TOPUP_MIN`, `WITHDRAWAL_MIN`, `WITHDRAWAL_FEE_PERCENT`, `CINETPAY_API_KEY` / `CINETPAY_SITE_ID` / `CINETPAY_SECRET_KEY`.
Les cadeaux (prix, icônes) sont dans `config/live.php` : de 10 XOF (Confetti) à 20 000 XOF (Univers).

## Boost et publicité
- **Boost libre-service** : menu ⋯ d'une publication publique → « Booster », dès **25 XOF** et pour une durée dès **30 minutes** (budget libre, durée au choix de 30 min à 30 jours ; réglable : Finances → Taux, `ADS_BOOST_MIN`). Budget retenu sur le portefeuille, démarrage immédiat si les contrôles automatiques passent (publique, parue, non signalée, aucun mot interdit, auteur non suspendu, pas déjà boostée) — sinon examen par un administrateur. Facturé à l'affichage (CPM, 1 000 XOF les 1 000), jamais au-delà du budget ; reliquat remboursé à la fin, à l'arrêt ou au refus.
- **Mes boosts** (`/ads/boosts`) : personnes atteintes, affichages, clics, dépenses, détail par jour ; pause, reprise (la durée en pause est rendue), arrêt avec remboursement ; notifications au démarrage, à la fin (bilan) et à l'arrêt.
- Un administrateur peut arrêter un boost en cours (Administration → Publicités → « Arrêter », motif obligatoire, remboursement automatique, annonceur prévenu).
- Ciblage facultatif : genre, tranche d'âge, ville (seuls les membres ayant accepté la publicité personnalisée sont ciblés).

## Paiement sécurisé Marketplace (séquestre)

Sur une annonce, l'acheteur peut **payer en sécurité avec Attasa Pay** (code PIN requis). Le paiement en main propre reste possible, sans protection ni commission.

1. **Payé** : le montant est débité du portefeuille de l'acheteur et gardé en séquestre (table `marketplace_orders`). L'annonce passe « réservée » et ne peut plus être archivée, supprimée ou remise en ligne tant que la vente n'est pas close. Prix négocié (offre acceptée) respecté ; minimum 500 XOF.
2. **Remise** : le vendeur clique « J'ai remis l'article » → l'acheteur a 72 h (réglable) pour confirmer ; sans réaction, le paiement est libéré automatiquement.
3. **Confirmation** : l'acheteur clique « J'ai reçu l'article » (possible dès le paiement) → le vendeur est crédité du prix moins la commission ; la commission est inscrite dans `platform_revenues` (source `vente_marketplace`).
4. **Remboursement** : annulation avant remise (acheteur ou vendeur), ou rien remis sous 7 jours → l'acheteur est remboursé intégralement et l'annonce repasse en ligne. Rappel au vendeur à mi-délai.
5. **Litige** : l'acheteur signale un problème (motif obligatoire) → fonds bloqués, le vendeur peut répondre ; l'administration tranche depuis *Administration → Ventes sécurisées* (payer le vendeur ou rembourser), avec motif obligatoire envoyé aux deux parties et inscrit au journal d'audit.

Commission : **5 %** du prix, minimum **100 XOF** (jamais plus que le prix), à la charge du vendeur — l'acheteur paie exactement le prix affiché. Réglable sans redéploiement dans *Administration → Finances → Taux* (part d'Attasa, commission minimum, délai de libération automatique). Variables d'environnement par défaut : `MARKETPLACE_FEE_PERCENT`, `MARKETPLACE_MIN_FEE`, `MARKETPLACE_MIN_AMOUNT`, `MARKETPLACE_AUTO_RELEASE_HOURS`, `MARKETPLACE_DELIVERY_DAYS`.

La tâche planifiée `marketplace:settle-orders` (toutes les heures) libère, rembourse et rappelle. Le total en séquestre apparaît dans le bloc « Trésorerie » : c'est de l'argent que vous détenez mais qui n'est pas à vous.

## Garde-fous de retrait
Plafonds par demande et sur 24 h, nombre de demandes, ancienneté du compte, blocage des recharges récentes et seuil d'envoi automatique : voir `docs/CINETPAY.md` (tableau) et Administration → Finances → Taux.
