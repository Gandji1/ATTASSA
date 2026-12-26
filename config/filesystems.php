<?php
// Fichier reconstruit (l'original était corrompu) — valeurs Laravel 11 par défaut.
return [
    'default' => env('FILESYSTEM_DISK', 'local'),

    // Disque des médias envoyés par les membres : 'public' (local) ou 's3' (S3, Cloudflare R2).
    'media' => env('MEDIA_DISK', 'public'),

    // Disque des documents privés (CV des candidats) : jamais servis par une URL publique.
    // 'local' (défaut) ou 's3_private' (bucket S3/R2 distinct, sans accès public).
    'private' => env('PRIVATE_DISK', 'local'),

    // Volumes du serveur : null = détectés (montés par Coolify) ; true/false pour imposer (tests).
    'volume_serveur' => env('VOLUME_SERVEUR'),
    // Place à toujours laisser libre sur le serveur (la base de données est sur la même machine).
    'volume_place_minimale' => (int) env('VOLUME_PLACE_MINIMALE', 8_000_000_000),

    // Décharge de Neon vers le serveur quand Neon est plein (stockage:decharger, toutes les heures).
    'decharge' => [
        'attente_heures' => (int) env('DECHARGE_ATTENTE_HEURES', 48),          // copie vérifiée → suppression chez Neon
        'lot_octets'     => (int) env('DECHARGE_LOT_OCTETS', 500_000_000),
        'neon_plein'     => env('DECHARGE_NEON_PLEIN'),                        // null : détecté ; true/false : imposé
    ],

    'disks' => [
        'local' => [
            'driver' => 'local',
            'root'   => storage_path('app'),
            'throw'  => false,
        ],
        'public' => [
            'driver'     => 'local',
            'root'       => storage_path('app/public'),
            'url'        => env('APP_URL').'/storage',
            'visibility' => 'public',
            'throw'      => false,
        ],
        // Fichiers des membres : nouveaux sur le volume du serveur, anciens (et secours) chez Neon. Voir DisqueHybride.
        'medias' => [
            'driver'         => 'hybride',
            'racine'         => storage_path('app/public'),
            'distant'        => 's3',
            'serveur_dabord' => true,
            'throw'          => true,
        ],
        // Documents privés : restent en ligne (hors du serveur), le volume ne sert que si Neon refuse.
        'prive' => [
            'driver'         => 'hybride',
            'racine'         => storage_path('app/prive'),
            'distant'        => 's3_private',
            'serveur_dabord' => false,
            'throw'          => true,
        ],
        // Copies « qualité d'origine » des vidéos (jamais servies) : volume du serveur, monté ici par Coolify
        'originals' => [
            'driver' => 'local',
            'root'   => storage_path('app/originals'),
            'throw'  => true,
        ],

        's3' => [
            'driver'                  => 's3',
            'key'                     => env('AWS_ACCESS_KEY_ID'),
            'secret'                  => env('AWS_SECRET_ACCESS_KEY'),
            'region'                  => env('AWS_DEFAULT_REGION'),
            'bucket'                  => env('AWS_BUCKET'),
            'url'                     => env('AWS_URL'),
            'endpoint'                => env('AWS_ENDPOINT'),
            'use_path_style_endpoint' => env('AWS_USE_PATH_STYLE_ENDPOINT', false),
            // Cloudflare R2 : laisser AWS_VISIBILITY vide (R2 ne gère pas les ACL) et
            // exposer le bucket via un domaine public (AWS_URL). AWS S3 avec ACL : 'public'.
            'visibility'              => env('AWS_VISIBILITY'),
            // Une écriture qui échoue doit lever une erreur (visible dans Sentry),
            // jamais enregistrer un chemin vers un fichier absent.
            'throw'                   => true,
        ],
        's3_private' => [
            'driver'                  => 's3',
            'key'                     => env('AWS_ACCESS_KEY_ID'),
            'secret'                  => env('AWS_SECRET_ACCESS_KEY'),
            'region'                  => env('AWS_DEFAULT_REGION'),
            'bucket'                  => env('AWS_PRIVATE_BUCKET'),
            'endpoint'                => env('AWS_ENDPOINT'),
            'use_path_style_endpoint' => env('AWS_USE_PATH_STYLE_ENDPOINT', false),
            'throw'                   => true,
        ],
    ],

    'links' => [
        public_path('storage') => storage_path('app/public'),
    ],
];
