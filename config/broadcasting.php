<?php

return [
    'default' => env('BROADCAST_CONNECTION', 'log'),
    'connections' => [
        'reverb' => [
            'driver'  => 'reverb',
            'key'     => env('REVERB_APP_KEY'),
            'secret'  => env('REVERB_APP_SECRET'),
            'app_id'  => env('REVERB_APP_ID'),
            'options' => [
                'host'   => env('REVERB_HOST', 'localhost'),
                'port'   => env('REVERB_PORT', 8080),
                'scheme' => env('REVERB_SCHEME', 'http'),
                'useTLS' => env('REVERB_SCHEME', 'http') === 'https',
                'timeout' => (int) env('REVERB_TIMEOUT', 4),     // un Reverb muet ne doit pas bloquer une page
            ],
            'client_options' => [],
            // Adresse que le NAVIGATEUR utilise pour se connecter. Par défaut, la même que celle
            // où le serveur publie les événements (options ci-dessus). Les deux diffèrent quand
            // Reverb est joint en interne (docker compose : REVERB_HOST=reverb) mais publié
            // ailleurs pour les visiteurs (REVERB_CLIENT_HOST=localhost ou ws.mondomaine.com).
            'client' => [
                'host'   => env('REVERB_CLIENT_HOST'),
                'port'   => env('REVERB_CLIENT_PORT'),
                'scheme' => env('REVERB_CLIENT_SCHEME'),
            ],
        ],
        'pusher' => [
            'driver' => 'pusher',
            'key'    => env('PUSHER_APP_KEY'),
            'secret' => env('PUSHER_APP_SECRET'),
            'app_id' => env('PUSHER_APP_ID'),
            'options' => [
                'host'    => env('PUSHER_HOST') ?: 'api-'.env('PUSHER_APP_CLUSTER', 'mt1').'.pusher.com',
                'port'    => env('PUSHER_PORT', 443),
                'scheme'  => env('PUSHER_SCHEME', 'https'),
                'cluster' => env('PUSHER_APP_CLUSTER', 'mt1'),
            ],
        ],
        'log'  => ['driver' => 'log'],
        'null' => ['driver' => 'null'],
    ],
];
