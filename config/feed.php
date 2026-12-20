<?php

return [
    // Une publication publique toute neuve est montrée à tout le monde (fenêtre d'exposition de départ) ;
    // passé ce délai, seule l'engagement (j'aime, commentaires, partages, réactions fortes) la maintient dans les fils.
    'fresh_hours'    => (int) env('FEED_FRESH_HOURS', 24),
    // Âge maximal d'une publication proposée à des inconnus.
    'discovery_days' => (int) env('FEED_DISCOVERY_DAYS', 3),
    // Sondage de secours du fil (secondes) quand le temps réel est coupé ; 0 = désactivé.
    'poll_seconds'   => (int) env('FEED_POLL_SECONDS', 45),

    // Mentions de groupe (@amis, @abonnes, @public) : plafonds anti-spam et durée de mise à la une.
    'group_mentions' => [
        'per_day'        => (int) env('GROUP_MENTIONS_PER_DAY', 5),     // publications avec mention de groupe, par auteur et par jour
        'max_recipients' => (int) env('GROUP_MENTIONS_MAX', 2000),      // personnes prévenues au plus, par mention
        'featured_hours' => (int) env('GROUP_MENTIONS_FEATURED_HOURS', 24),
        'featured_boost' => (float) env('GROUP_MENTIONS_BOOST', 5),     // multiplicateur de rang pendant la mise à la une
    ],
];
