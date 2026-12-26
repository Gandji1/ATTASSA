<?php

return [
    // Une publication publique toute neuve est montrée à tout le monde (fenêtre d'exposition de départ) ;
    // passé ce délai, seule l'engagement (j'aime, commentaires, partages, réactions fortes) la maintient dans les fils.
    'fresh_hours'    => (int) env('FEED_FRESH_HOURS', 24),
    // Âge maximal d'une publication proposée à des inconnus.
    'discovery_days' => (int) env('FEED_DISCOVERY_DAYS', 3),
    // Tendances : score à partir duquel une publication est « virale », durée pendant laquelle elle est proposée aux
    // inconnus, demi-vie de sa force (heures), et délai après lequel une publication vue recule dans mon fil.
    'viral_min'          => (float) env('FEED_VIRAL_MIN', 5),
    'viral_days'         => (int) env('FEED_VIRAL_DAYS', 30),
    'viral_half_life'    => (int) env('FEED_VIRAL_HALF_LIFE', 48),
    'seen_after_minutes' => (int) env('FEED_SEEN_AFTER_MINUTES', 10),
    // Sondage de secours du fil (secondes) quand le temps réel est coupé ; 0 = désactivé.
    'poll_seconds'   => (int) env('FEED_POLL_SECONDS', 45),

    // Mentions de groupe (@amis, @abonnes, @public) : plafonds anti-spam et durée de mise à la une.
    'group_mentions' => [
        'per_day'        => (int) env('GROUP_MENTIONS_PER_DAY', 5),     // publications avec mention de groupe, par auteur et par jour
        'max_recipients' => (int) env('GROUP_MENTIONS_MAX', 2000),      // personnes prévenues au plus, par mention
        'featured_hours' => (int) env('GROUP_MENTIONS_FEATURED_HOURS', 24),
        'featured_boost' => (float) env('GROUP_MENTIONS_BOOST', 5),     // multiplicateur de rang pendant la mise à la une
    ],

    // Statuts (stories) du bandeau d'accueil : les statuts publics de toute la plateforme y figurent,
    // ce nombre borne la requête aux plus récents pour que le bandeau reste léger.
    'stories_max' => (int) env('FEED_STORIES_MAX', 150),

    // « X a publié » envoyé aux amis et abonnés, et aux membres qui suivent un #hashtag de la publication.
    'post_notifications' => [
        'enabled'          => (bool) env('POST_NOTIFICATIONS', true),
        'max_recipients'   => (int) env('POST_NOTIFICATIONS_MAX', 5000),   // personnes prévenues au plus, par publication
        'per_author_hours' => (int) env('POST_NOTIFICATIONS_HOURS', 3),    // au plus une alerte par auteur (ou hashtag) et par personne dans ce délai
        'per_day'          => (int) env('POST_NOTIFICATIONS_PER_DAY', 12), // plafond quotidien d'alertes « X a publié » par personne
        'hashtag_per_day'  => (int) env('POST_NOTIFICATIONS_HASHTAG_PER_DAY', 8),
    ],
];
