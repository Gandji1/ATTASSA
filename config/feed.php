<?php

return [
    // Une publication publique toute neuve est montrée à tout le monde (fenêtre d'exposition de départ) ;
    // passé ce délai, seule l'engagement (j'aime, commentaires, partages, réactions fortes) la maintient dans les fils.
    'fresh_hours'    => (int) env('FEED_FRESH_HOURS', 24),
    // Âge maximal d'une publication proposée à des inconnus.
    'discovery_days' => (int) env('FEED_DISCOVERY_DAYS', 3),
    // Sondage de secours du fil (secondes) quand le temps réel est coupé ; 0 = désactivé.
    'poll_seconds'   => (int) env('FEED_POLL_SECONDS', 45),
];
