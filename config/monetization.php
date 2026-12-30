<?php

/*
|--------------------------------------------------------------------------
| Paramètres monétaires d'Attasa Book (montants en XOF)
|--------------------------------------------------------------------------
| Tout ce qui touche à l'argent est ici, modifiable par variable d'environnement,
| plutôt que codé en dur dans les contrôleurs.
*/
return [
    'currency' => 'XOF',

    // Recharge du portefeuille (CinetPay exige un montant multiple de 5 en XOF).
    'topup' => [
        'min'  => (int) env('TOPUP_MIN', 100),
        'max'  => (int) env('TOPUP_MAX', 500000),
        'step' => 5,
    ],

    // Retraits : validés à la main par un administrateur, qui envoie l'argent puis le marque « payé ».
    'withdrawal' => [
        'min'         => (int) env('WITHDRAWAL_MIN', 5000),
        'fee_percent' => (float) env('WITHDRAWAL_FEE_PERCENT', 0),
        // Garde-fous anti-fraude (réglables dans Administration → Finances) :
        'max'              => (int) env('WITHDRAWAL_MAX', 200000),        // plafond d'un retrait (XOF)
        'daily_max'        => (int) env('WITHDRAWAL_DAILY_MAX', 300000),  // total sur 24 h glissantes (XOF)
        'daily_count'      => (int) env('WITHDRAWAL_DAILY_COUNT', 3),     // nombre de demandes sur 24 h
        'auto_max'         => (int) env('WITHDRAWAL_AUTO_MAX', 100000),   // au-delà : contrôle d'un administrateur avant l'envoi
        'new_account_hours' => (int) env('WITHDRAWAL_NEW_ACCOUNT_HOURS', 48), // ancienneté minimale du compte (0 = aucune)
        'topup_hold_hours' => (int) env('WITHDRAWAL_TOPUP_HOLD_HOURS', 24), // une recharge récente n'est pas retirable (rétrofacturation carte) ; 0 = aucune
        // Envoi automatique sur Mobile Money (CinetPay Transfert) dès que les clés sont saisies ; sinon retrait à traiter par un administrateur.
        'auto'        => (bool) env('WITHDRAWAL_AUTO', true),
        // Moyens de réception proposés (les cartes ne sont jamais enregistrées : elles servent seulement à la recharge, chez CinetPay).
        'max_methods' => 5,
        'mobile_money_providers' => [
            'orange_money' => 'Orange Money',
            'mtn_momo'     => 'MTN MoMo',
            'wave'         => 'Wave',
            'moov_money'   => 'Moov Money',
            'free_money'   => 'Free Money',
            'celtiis_cash' => 'Celtiis Cash',
            'mixx_yas'     => 'Mixx by Yas (T-Money)',
        ],
    ],

    // Envoi d'argent entre membres (XOF)
    'transfer' => [
        'min' => (int) env('TRANSFER_MIN', 100),
        'max' => (int) env('TRANSFER_MAX', 500000),
    ],

    // Code PIN du portefeuille : verrouillage après des essais ratés (4 chiffres = 10 000 combinaisons).
    'pin' => [
        'max_attempts' => 5,
        'lock_minutes' => 30,
    ],

    // Revenus du créateur
    'tip_commission'       => (float) env('TIP_COMMISSION', 0.05),   // part gardée par la plateforme
    'star' => [
        'price'         => (int) env('STAR_PRICE', 25),
        'creator_share' => (float) env('STAR_CREATOR_SHARE', 0.80),
    ],
    // Abonnements payants de pages : part reversée au propriétaire de la page (le reste = commission plateforme)
    // Prix minimum (XOF/mois) d'un abonnement payant de page
    'page_subscription_min' => (int) env('PAGE_SUBSCRIPTION_MIN', 500),
    // Billets d'événements payés par portefeuille : part reversée à l'organisateur au début de l'événement,
    // prix minimum (XOF) et délai (heures avant le début) jusqu'auquel un participant peut se faire rembourser
    'event_ticket_share'  => (float) env('EVENT_TICKET_SHARE', 0.95),
    'event_ticket_min'    => (int) env('EVENT_TICKET_MIN', 100),
    'event_refund_hours'  => (int) env('EVENT_REFUND_HOURS', 24),
    // Paiement sécurisé Marketplace (séquestre) : commission en %, minimum en XOF, délais en heures/jours
    'marketplace' => [
        'fee_percent'          => (float) env('MARKETPLACE_FEE_PERCENT', 5),
        'min_fee'              => (int) env('MARKETPLACE_MIN_FEE', 100),
        'min_amount'           => (int) env('MARKETPLACE_MIN_AMOUNT', 500),
        'auto_release_hours'   => (int) env('MARKETPLACE_AUTO_RELEASE_HOURS', 72),
        'delivery_deadline_days' => (int) env('MARKETPLACE_DELIVERY_DAYS', 7),
    ],
    'page_subscription_share' => (float) env('PAGE_SUBSCRIPTION_SHARE', 0.85),
    'badge_creator_share'  => (float) env('BADGE_CREATOR_SHARE', 0.80),
    'creator' => [
        'rate_per_1000_views' => (float) env('CREATOR_RATE_PER_1000_VIEWS', 100),
        'min_followers'       => (int) env('CREATOR_MIN_FOLLOWERS', 1000),
        'min_views_60_days'   => (int) env('CREATOR_MIN_VIEWS_60_DAYS', 10000),
        // Rémunération par abonné : chaque abonné vaut `rate_per_follower` XOF, affichés en « virtuel » et versés
        // sur demande validée par l'administration, une fois les deux seuils atteints — un nombre d'abonnés ET un
        // temps de visionnage des membres, pour que l'argent récompense de vraies audiences. Réglable dans
        // Administration → Finances.
        'rate_per_follower'    => (float) env('CREATOR_RATE_PER_FOLLOWER', 2),
        'follower_min'         => (int) env('CREATOR_FOLLOWER_MIN', 1000),
        'follower_min_minutes' => (int) env('CREATOR_FOLLOWER_MIN_MINUTES', 4000),
    ],

    // Publicité : budget payé d'avance depuis le portefeuille, dépensé à l'impression ou au clic.
    'ads' => [
        'cpm'                => (float) env('ADS_CPM', 1000),   // XOF pour 1000 impressions
        'cpc'                => (float) env('ADS_CPC', 60),     // XOF par clic
        'min_budget'         => (int) env('ADS_MIN_BUDGET', 1000),
        // Boost d'une publication (libre-service) : budget minimum, démarrage automatique après contrôles, durée maximale.
        'boost_min_budget'   => (int) env('ADS_BOOST_MIN', 25),
        'boost_auto_approve' => filter_var(env('ADS_BOOST_AUTO', true), FILTER_VALIDATE_BOOLEAN),
        'boost_max_days'     => 30,
        'boost_min_minutes'  => 30,        // durée minimale d'un boost
        'boost_presets'      => [25, 50, 100, 200, 500, 1000, 2000, 5000],
        // Objectifs facturés à l'impression ; tous les autres sont facturés au clic.
        'cpm_objectives'     => ['awareness', 'reach', 'video_views'],
        // Publicités dans les vidéos : seulement sur les vidéos populaires (score d'engagement ou vues), au plus une toutes les `video_gap_seconds` par membre.
        'video_min_hot'      => (float) env('ADS_VIDEO_MIN_HOT', 10),
        'video_min_views'    => (int) env('ADS_VIDEO_MIN_VIEWS', 100),
        'video_gap_seconds'  => (int) env('ADS_VIDEO_GAP_SECONDS', 180),
        'video_skip_after'   => (int) env('ADS_VIDEO_SKIP_AFTER', 5),
    ],
];
