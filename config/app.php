<?php

use Illuminate\Support\Facades\Facade;

return [
    'name'     => env('APP_NAME', 'Attasa Book'),
    'env'      => env('APP_ENV', 'production'),
    'debug'    => (bool) env('APP_DEBUG', false),
    'url'      => env('APP_URL', 'https://attasabook.com'),
    'asset_url'=> env('ASSET_URL'),
    'timezone' => env('APP_TIMEZONE', 'Africa/Abidjan'),

    /** Au-delà de ce délai (ms), une requête web est signalée dans les journaux (voir RequestTiming). 0 = désactivé. */
    'slow_request_ms' => (int) env('SLOW_REQUEST_MS', 600),
    'locale'   => env('APP_LOCALE', 'fr'),
    'fallback_locale' => 'fr',
    // Mot de passe du super administrateur créé par les seeders (obligatoire en production).
    'admin_password' => env('ADMIN_PASSWORD'),

    // Indicatif pays (sans « + ») ajouté aux numéros saisis sans indicatif : 229 = Bénin, 225 = Côte d'Ivoire, 228 = Togo…
    'phone_country_code' => env('PHONE_DEFAULT_COUNTRY_CODE', '229'),

    'faker_locale'    => 'fr_FR',
    'key'     => env('APP_KEY'),
    'cipher'  => 'AES-256-CBC',
    'maintenance' => [
        'driver' => 'file',
        'store'  => 'redis',
    ],
    'providers' => [
        Illuminate\Auth\AuthServiceProvider::class,
        Illuminate\Broadcasting\BroadcastServiceProvider::class,
        Illuminate\Bus\BusServiceProvider::class,
        Illuminate\Cache\CacheServiceProvider::class,
        Illuminate\Foundation\Providers\ConsoleSupportServiceProvider::class,
        Illuminate\Cookie\CookieServiceProvider::class,
        Illuminate\Database\DatabaseServiceProvider::class,
        Illuminate\Encryption\EncryptionServiceProvider::class,
        Illuminate\Filesystem\FilesystemServiceProvider::class,
        Illuminate\Foundation\Providers\FoundationServiceProvider::class,
        Illuminate\Hashing\HashServiceProvider::class,
        Illuminate\Mail\MailServiceProvider::class,
        Illuminate\Notifications\NotificationServiceProvider::class,
        Illuminate\Pagination\PaginationServiceProvider::class,
        Illuminate\Pipeline\PipelineServiceProvider::class,
        Illuminate\Queue\QueueServiceProvider::class,
        Illuminate\Redis\RedisServiceProvider::class,
        Illuminate\Auth\Passwords\PasswordResetServiceProvider::class,
        Illuminate\Session\SessionServiceProvider::class,
        Illuminate\Translation\TranslationServiceProvider::class,
        Illuminate\Validation\ValidationServiceProvider::class,
        Illuminate\View\ViewServiceProvider::class,
        App\Providers\AppServiceProvider::class,
        Spatie\Permission\PermissionServiceProvider::class,
        Laravel\Socialite\SocialiteServiceProvider::class,
    ],
    'aliases' => Facade::defaultAliases()->merge([
        'Socialite' => Laravel\Socialite\Facades\Socialite::class,
    ])->toArray(),
];
