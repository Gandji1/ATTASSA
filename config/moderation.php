<?php
return [
    // Avertissements cumulés avant suspension automatique (chaque multiple déclenche une suspension)
    'warnings_before_suspension' => 3,
    'auto_suspension_days'       => 7,
    // Durée maximale d'une suspension décidée par un modérateur (les administrateurs peuvent aller au-delà ou bannir définitivement)
    'moderator_max_suspension_days' => 30,
    'default_suspension_days'    => 7,
    // Un recours est possible dans les N jours suivant la sanction
    'appeal_window_days'        => 30,
];
