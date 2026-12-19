<?php
use Illuminate\Support\Str;
return [
    'default' => env('DB_CONNECTION', 'pgsql'),
    'connections' => [
        'sqlite' => ['driver'=>'sqlite','url'=>env('DB_URL'),'database'=>env('DB_DATABASE',database_path('database.sqlite')),'prefix'=>'','foreign_key_constraints'=>env('DB_FOREIGN_KEYS',true),'busy_timeout'=>null,'journal_mode'=>null,'synchronous'=>null],
        'mysql' => [
            'driver'         => 'mysql',
            'url'            => env('DB_URL'),
            'host'           => env('DB_HOST','127.0.0.1'),
            'port'           => env('DB_PORT','3306'),
            'database'       => env('DB_DATABASE','attasabook'),
            'username'       => env('DB_USERNAME','root'),
            'password'       => env('DB_PASSWORD',''),
            'unix_socket'    => env('DB_SOCKET',''),
            'charset'        => env('DB_CHARSET','utf8mb4'),
            'collation'      => env('DB_COLLATION','utf8mb4_unicode_ci'),
            'prefix'         => '',
            'prefix_indexes' => true,
            'strict'         => env('DB_STRICT', true),
            'engine'         => null,
            'options'        => extension_loaded('pdo_mysql') ? array_filter([PDO::MYSQL_ATTR_SSL_CA => env('MYSQL_ATTR_SSL_CA')]) : [],
        ],
        'pgsql' => [
            'driver'         => 'pgsql',
            'url'            => env('DB_URL'),
            'host'           => env('DB_HOST', '127.0.0.1'),
            'port'           => env('DB_PORT', '5432'),
            'database'       => env('DB_DATABASE', 'attasabook'),
            'username'       => env('DB_USERNAME', 'postgres'),
            'password'       => env('DB_PASSWORD', ''),
            'charset'        => env('DB_CHARSET', 'utf8'),
            'prefix'         => '',
            'prefix_indexes' => true,
            // DB_STARTUP_OPTIONS=true : le schéma est fixé dans le paquet de démarrage de la connexion (aucun aller-retour
            // réseau en plus, contrairement à « SET search_path » qui coûte un échange complet avec la base distante).
            // Réservé aux connexions DIRECTES (le pooler de Neon refuse les options de démarrage).
            'search_path'    => env('DB_STARTUP_OPTIONS', false) ? null : 'public',
            'server_options' => env('DB_STARTUP_OPTIONS', false) ? ['search_path' => 'public'] : [],
            // Neon exige SSL en production : DB_SSLMODE=require
            'sslmode'        => env('DB_SSLMODE', 'prefer'),
            // Neon met la base en veille après quelques minutes sans trafic : la première connexion
            // peut prendre plusieurs secondes. Délai de connexion en secondes (PDO::ATTR_TIMEOUT).
            // DB_PERSISTENT=true : connexions réutilisées d'une requête à l'autre par PHP-FPM. La base Neon est distante :
            // ouvrir une connexion (TLS + authentification) coûte plusieurs aller-retours réseau à CHAQUE page sinon.
            'options'        => extension_loaded('pdo_pgsql') ? array_filter([
                \PDO::ATTR_TIMEOUT => (int) env('DB_CONNECT_TIMEOUT', 15),
                \PDO::ATTR_PERSISTENT => env('DB_PERSISTENT', false) ? true : null,
            ], fn ($v) => $v !== null) : [],
        ],
        // Connexions réservées à `php artisan db:move` (déménagement de la base). Inutilisées en temps normal.
        'move_source' => [
            'driver' => 'pgsql', 'host' => env('SOURCE_DB_HOST'), 'port' => env('SOURCE_DB_PORT', '5432'),
            'database' => env('SOURCE_DB_DATABASE'), 'username' => env('SOURCE_DB_USERNAME'), 'password' => env('SOURCE_DB_PASSWORD', ''),
            'charset' => 'utf8', 'prefix' => '', 'search_path' => 'public', 'sslmode' => env('SOURCE_DB_SSLMODE', 'prefer'),
            'options' => extension_loaded('pdo_pgsql') ? [\PDO::ATTR_TIMEOUT => 30] : [],
        ],
        'move_target' => [
            'driver' => 'pgsql', 'host' => env('TARGET_DB_HOST'), 'port' => env('TARGET_DB_PORT', '5432'),
            'database' => env('TARGET_DB_DATABASE'), 'username' => env('TARGET_DB_USERNAME'), 'password' => env('TARGET_DB_PASSWORD', ''),
            'charset' => 'utf8', 'prefix' => '', 'search_path' => 'public', 'sslmode' => env('TARGET_DB_SSLMODE', 'prefer'),
            'options' => extension_loaded('pdo_pgsql') ? [\PDO::ATTR_TIMEOUT => 30] : [],
        ],
    ],
    'migrations' => ['table'=>'migrations','update_date_on_publish'=>true],
    'redis' => [
        'client'  => env('REDIS_CLIENT','phpredis'),
        'options' => ['cluster'=>env('REDIS_CLUSTER','redis'),'prefix'=>env('REDIS_PREFIX',Str::slug(env('APP_NAME','laravel'),'_').'_database_')],
        'default' => ['url'=>env('REDIS_URL'),'host'=>env('REDIS_HOST','127.0.0.1'),'username'=>env('REDIS_USERNAME'),'password'=>env('REDIS_PASSWORD'),'port'=>env('REDIS_PORT','6379'),'database'=>env('REDIS_DB','0')],
        'cache'   => ['url'=>env('REDIS_URL'),'host'=>env('REDIS_HOST','127.0.0.1'),'username'=>env('REDIS_USERNAME'),'password'=>env('REDIS_PASSWORD'),'port'=>env('REDIS_PORT','6379'),'database'=>env('REDIS_CACHE_DB','1')],
    ],
];
