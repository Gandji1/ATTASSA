# Gestion financière d'Attasa Book

Tout l'argent passe par le **portefeuille Attasa Pay** de chaque membre (montants en XOF). Aucun franc n'est créé ou perdu sans trace.

## Entrées d'argent
| Origine | Comment | Trace |
|---|---|---|
| Recharge (Mobile Money, carte) | CinetPay → le portefeuille n'est crédité qu'après confirmation serveur à serveur | `payment_transactions` + `wallet_transactions` |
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

## Réglages (variables d'environnement)
`BADGE_CREATOR_SHARE` (0,80), `TIP_COMMISSION` (0,05), `STAR_PRICE` / `STAR_CREATOR_SHARE`, `PAGE_SUBSCRIPTION_SHARE`, `EVENT_TICKET_SHARE`, `TOPUP_MIN`, `WITHDRAWAL_MIN`, `WITHDRAWAL_FEE_PERCENT`, `CINETPAY_API_KEY` / `CINETPAY_SITE_ID` / `CINETPAY_SECRET_KEY`.
Les cadeaux (prix, icônes) sont dans `config/live.php` : de 10 XOF (Confetti) à 20 000 XOF (Univers).
