<?php

/**
 * Lives : cadeaux virtuels, niveaux de fans, duels, modération.
 * Les prix sont en XOF. `tier` : 1 = petit cadeau flottant, 2 = carte animée, 3 = animation plein écran.
 */
return [
    'gifts' => [
        'confetti' => ['label' => 'Confetti',  'emoji' => '🎉', 'price' => 10,    'tier' => 1],
        'clap'     => ['label' => 'Bravo',     'emoji' => '👏', 'price' => 25,    'tier' => 1],
        'rose'     => ['label' => 'Rose',      'emoji' => '🌹', 'price' => 50,    'tier' => 1],
        'heart'    => ['label' => 'Cœur',      'emoji' => '❤️', 'price' => 100,   'tier' => 1],
        'star'     => ['label' => 'Étoile',    'emoji' => '⭐', 'price' => 250,   'tier' => 1],
        'fire'     => ['label' => 'Flamme',    'emoji' => '🔥', 'price' => 300,   'tier' => 2],
        'diamond'  => ['label' => 'Diamant',   'emoji' => '💎', 'price' => 500,   'tier' => 2],
        'crown'    => ['label' => 'Couronne',  'emoji' => '👑', 'price' => 1000,  'tier' => 2],
        'guitar'   => ['label' => 'Guitare',   'emoji' => '🎸', 'price' => 1500,  'tier' => 2],
        'rocket'   => ['label' => 'Fusée',     'emoji' => '🚀', 'price' => 2000,  'tier' => 3],
        'car'      => ['label' => 'Bolide',    'emoji' => '🏎️', 'price' => 3000,  'tier' => 3],
        'lion'     => ['label' => 'Lion',      'emoji' => '🦁', 'price' => 5000,  'tier' => 3],
        'castle'   => ['label' => 'Château',   'emoji' => '🏰', 'price' => 10000, 'tier' => 3],
        'universe' => ['label' => 'Univers',   'emoji' => '🌌', 'price' => 20000, 'tier' => 3],
    ],

    'max_gift_quantity' => 99,

    /** Niveaux de fan : cumul des cadeaux envoyés à un même hôte (XOF). Niveau n = nombre de seuils atteints. */
    'fan_levels' => [100, 1000, 5000, 20000, 100000],

    'battle' => ['min' => 60, 'max' => 600, 'default' => 180, 'pause' => 8],   // pause : secondes entre deux manches relancées

    'slow_mode_options' => [0, 3, 5, 10, 30, 60],

    'mute_minutes' => 10,
    'max_moderators' => 5,
    'max_goal' => 10_000_000,

    /** Rediffusion : le navigateur de l'hôte enregistre son flux et l'envoie par morceaux ; le serveur assemble un MP4. */
    'replay' => [
        'retention_days'  => (int) env('LIVE_REPLAY_DAYS', 30),   // les rediffusions plus anciennes sont supprimées (0 = jamais)
        'min_seconds'     => 3,                                  // en dessous, rien n'est conservé
        'chunk_max_kb'    => 12288,
        'assemble_delay'  => 20,                                 // laisse arriver les derniers morceaux après la fin du live
        'grace_minutes'   => 15,                                 // morceaux acceptés après la fin du live
        'stale_minutes'   => 10,                                 // hôte disparu : sans morceau depuis ce délai, le live est clos
    ],
];
