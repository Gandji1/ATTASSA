<?php
return [
    'default' => env('MAIL_MAILER', 'smtp'),
    'mailers' => [
        'smtp' => ['transport' => 'smtp', 'scheme' => env('MAIL_SCHEME'), 'url' => env('MAIL_URL'), 'host' => env('MAIL_HOST', '127.0.0.1'), 'port' => env('MAIL_PORT', 587), 'encryption' => env('MAIL_ENCRYPTION', 'tls'), 'username' => env('MAIL_USERNAME'), 'password' => env('MAIL_PASSWORD'), 'timeout' => null, 'local_domain' => env('MAIL_EHLO_DOMAIN', parse_url(env('APP_URL', 'https://localhost'), PHP_URL_HOST))],
        'ses'      => ['transport' => 'ses'],
        'postmark' => ['transport' => 'postmark'],
        'resend'   => ['transport' => 'resend'],
        // Secours : tente Resend, puis SMTP, avant de renoncer (jamais le journal en production).
        'failover' => ['transport' => 'failover', 'mailers' => ['resend', 'smtp'], 'retry_after' => 60],
        'sendmail' => ['transport' => 'sendmail', 'path' => env('MAIL_SENDMAIL_PATH', '/usr/sbin/sendmail -bs -i')],
        'log'      => ['transport' => 'log', 'channel' => env('MAIL_LOG_CHANNEL')],
        'array'    => ['transport' => 'array'],
    ],
    'from' => ['address' => env('MAIL_FROM_ADDRESS', 'noreply@attasabook.com'), 'name' => env('MAIL_FROM_NAME', 'Attasa Book')],
];
