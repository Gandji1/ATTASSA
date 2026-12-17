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
        'client_secret' => env('APPLE_CLIENT_SECRET'),
        'redirect'      => env('APPLE_REDIRECT_URI'),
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
    ],
    'wallet' => [
        // Recharge simulée (sans paiement réel), autorisée UNIQUEMENT si APP_ENV=local
        'fake_topup' => env('WALLET_FAKE_TOPUP', false),
    ],
];
