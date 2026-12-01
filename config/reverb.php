<?php
return [
    'servers' => [
        'reverb' => [
            'host'     => env('REVERB_HOST', '0.0.0.0'),
            'port'     => env('REVERB_PORT', 8080),
            'hostname' => env('APP_URL'),
            'options'  => [
                'tls' => [],
            ],
            'max_request_size' => env('REVERB_MAX_REQUEST_SIZE', 10_000),
            'scaling' => [
                'enabled' => env('REVERB_SCALING_ENABLED', false),
                'channel' => env('REVERB_SCALING_CHANNEL', 'reverb'),
                'server'  => [
                    'url'      => env('REDIS_URL'),
                    'host'     => env('REDIS_HOST', '127.0.0.1'),
                    'port'     => env('REDIS_PORT', '6379'),
                    'username' => env('REDIS_USERNAME'),
                    'password' => env('REDIS_PASSWORD'),
                    'database' => env('REDIS_DB', '0'),
                ],
            ],
            'pulse_ingest_interval' => env('REVERB_PULSE_INGEST_INTERVAL', 15),
        ],
    ],

    'apps' => [
        'provider' => 'config',
        'apps'     => [
            [
                'key'              => env('REVERB_APP_KEY', 'attasabook_key'),
                'secret'           => env('REVERB_APP_SECRET', 'attasabook_secret'),
                'app_id'           => env('REVERB_APP_ID', 'attasabook'),
                'options'          => [],
                'allowed_origins'  => ['*'],
                'ping_interval'    => env('REVERB_APP_PING_INTERVAL', 60),
                'max_message_size' => env('REVERB_APP_MAX_MESSAGE_SIZE', 10_000),
            ],
        ],
    ],
];
