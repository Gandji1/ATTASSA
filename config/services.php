<?php
return [
    'mailgun'  => ['domain' => env('MAILGUN_DOMAIN'), 'secret' => env('MAILGUN_SECRET'), 'endpoint' => env('MAILGUN_ENDPOINT', 'api.mailgun.net'), 'scheme' => 'https'],
    'postmark' => ['token' => env('POSTMARK_TOKEN')],
    'resend'   => ['key' => env('RESEND_API_KEY')],
    'ses'      => ['key' => env('AWS_ACCESS_KEY_ID'), 'secret' => env('AWS_SECRET_ACCESS_KEY'), 'region' => env('AWS_DEFAULT_REGION', 'us-east-1')],
    'google' => [
        'client_id'     => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
        'redirect'      => env('GOOGLE_REDIRECT_URI'),
    ],
    'apple' => [
        'client_id'     => env('APPLE_CLIENT_ID'),
        'client_secret' => env('APPLE_CLIENT_SECRET'),   // ou laisser vide et fournir la clé privée ci-dessous
        'redirect'      => env('APPLE_REDIRECT_URI'),
        'key_id'        => env('APPLE_KEY_ID'),
        'team_id'       => env('APPLE_TEAM_ID'),
        'private_key'   => env('APPLE_PRIVATE_KEY'),     // chemin absolu du fichier AuthKey_XXXX.p8
        'passphrase'    => env('APPLE_PASSPHRASE'),
    ],
    // CinetPay : Mobile Money et cartes (Afrique francophone). Laisser vide pour désactiver la recharge.
    'lichess' => [
        'base_url' => env('LICHESS_BASE_URL', 'https://lichess.org'),
    ],

    'cinetpay' => [
        'api_key'    => env('CINETPAY_API_KEY'),
        'site_id'    => env('CINETPAY_SITE_ID'),
        'secret_key' => env('CINETPAY_SECRET_KEY'),
        'base_url'   => env('CINETPAY_BASE_URL', 'https://api-checkout.cinetpay.com/v2'),
        'channels'   => env('CINETPAY_CHANNELS', 'ALL'),
        // Service « Transfert » (envoi d'argent vers Mobile Money) : mot de passe propre au transfert, défini dans le back-office CinetPay.
        'transfer'   => [
            'base_url' => env('CINETPAY_TRANSFER_BASE_URL', 'https://client.cinetpay.com/v1'),
            'password' => env('CINETPAY_TRANSFER_PASSWORD'),
        ],
    ],
    'livekit' => [
        // URL WebSocket publique du serveur LiveKit (ex: wss://xxx.livekit.cloud) — utilisée par le navigateur
        'url'        => env('LIVEKIT_URL'),
        // URL HTTP(S) de l'API serveur (par défaut dérivée de LIVEKIT_URL : wss→https, ws→http)
        'api_url'    => env('LIVEKIT_API_URL'),
        'api_key'    => env('LIVEKIT_API_KEY'),
        'api_secret' => env('LIVEKIT_API_SECRET'),
        'token_ttl'  => (int) env('LIVEKIT_TOKEN_TTL', 7200),
        'call_room_max' => (int) env('LIVEKIT_CALL_ROOM_MAX', 12),
        // Appels à deux : liaison directe entre les deux appareils (le moins de retard). APPEL_DIRECT=false : tout par le serveur.
        'direct' => (bool) env('APPEL_DIRECT', true),
        'stun'   => explode(',', (string) env('APPEL_STUN', 'stun:stun.l.google.com:19302,stun:stun.cloudflare.com:3478')),
    ],
    'wallet' => [
        // Recharge simulée (sans paiement réel), autorisée UNIQUEMENT si APP_ENV=local
        'fake_topup' => env('WALLET_FAKE_TOPUP', false),
    ],
];
