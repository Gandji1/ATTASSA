<?php

/**
 * Traitement des médias envoyés par les membres (voir App\Services\ImageProcessor et VideoProcessor).
 * Les images JPEG/PNG/WebP sont décodées puis ré-encodées : réduites à la taille utile, redressées selon leur orientation,
 * et débarrassées de toutes leurs métadonnées (EXIF, dont la position GPS de la prise de vue).
 */
return [
    // Plus grand côté (en pixels) conservé, par usage. Une image plus petite n'est jamais agrandie.
    'max_side' => [
        'post'     => 2048,
        'avatar'   => 512,
        'cover'    => 1600,
        'listing'  => 1600,
        'story'    => 1440,
        'message'  => 1600,
        'sticker'  => 512,
        'ad'       => 1600,
        'event'    => 1600,
        'thumb'    => 480,
    ],
    'quality' => (int) env('MEDIA_IMAGE_QUALITY', 82),

    // Tailles d'affichage fabriquées à la demande (voir media_apercu() et MediaApercuController).
    // Un téléphone n'affiche jamais 2048 pixels de large : envoyer l'original coûte au membre
    // plusieurs fois le poids utile. Ces versions WebP sont fabriquées une fois, puis servies
    // comme des fichiers normaux (cache d'un an).
    'apercus' => [
        'avatar'   => 256,    // photos de profil (affichées de 32 à 112 points)
        'vignette' => 480,    // grilles, galeries, cartes
        'moyen'    => 1080,   // photo d'une publication en pleine largeur
    ],
    'apercu_qualite' => (int) env('MEDIA_APERCU_QUALITY', 72),
    // Garde-fou contre les images « bombes » : au-delà, l'image est refusée sans être décodée (la mémoire d'une image
    // décodée vaut ~4 octets par pixel).
    'max_pixels' => (int) env('MEDIA_MAX_PIXELS', 40_000_000),

    // Vidéo courte autorisée sur une annonce Marketplace : au-delà, seules les
    // premières secondes sont gardées. Le vendeur n'a aucun montage à faire.
    'listing_video' => [
        'max_seconds' => (int) env('LISTING_VIDEO_SECONDS', 15),
        'max_upload'  => (int) env('LISTING_VIDEO_MAX_MB', 60),   // mégaoctets acceptés à l'envoi
    ],

    'video' => [
        // Transcodage H.264/AAC + démarrage rapide en tâche de fond, et image d'aperçu. Nécessite ffmpeg (présent dans l'image Docker).
        'transcode'   => filter_var(env('VIDEO_TRANSCODE', true), FILTER_VALIDATE_BOOL),
        'ffmpeg'      => env('FFMPEG_BIN', 'ffmpeg'),
        'ffprobe'     => env('FFPROBE_BIN', 'ffprobe'),
        // Qualité des montages intermédiaires (reels composés, découpe) : la version diffusée est faite ensuite
        'crf'         => (int) env('VIDEO_CRF', 26),
        'master_max_height' => (int) env('VIDEO_MASTER_MAX_HEIGHT', 1080),
        // Version DIFFUSÉE (ce que les membres téléchargent) : légère, l'Internet mobile est cher
        'light_side'       => (int) env('VIDEO_LIGHT_SIDE', 480),          // plus petit côté, en pixels
        'light_target_kb'  => (int) env('VIDEO_LIGHT_TARGET_KB', 1000),    // poids visé d'une vidéo courte, en kilooctets
        'light_min_kbps'   => (int) env('VIDEO_LIGHT_MIN_KBPS', 300),      // en dessous, l'image n'est plus regardable
        'light_max_kbps'   => (int) env('VIDEO_LIGHT_MAX_KBPS', 600),
        'light_audio_kbps' => (int) env('VIDEO_LIGHT_AUDIO_KBPS', 64),
        'light_crf'        => (int) env('VIDEO_LIGHT_CRF', 28),
        'light_preset'     => env('VIDEO_LIGHT_PRESET', 'faster'),
        // Qualités de diffusion que l'auteur peut choisir à la publication. « standard » (par défaut) = les réglages « light_* » ci-dessus.
        'qualites' => [
            'eco' => ['side' => 360,  'target_kb' => 700,   'min_kbps' => 220,  'max_kbps' => 400,  'audio_kbps' => 64, 'crf' => 28],
            'hd'  => ['side' => 720,  'target_kb' => 6000,  'min_kbps' => 900,  'max_kbps' => 1800, 'audio_kbps' => 96, 'crf' => 25],
            'fhd' => ['side' => 1080, 'target_kb' => 12000, 'min_kbps' => 1800, 'max_kbps' => 3500, 'audio_kbps' => 96, 'crf' => 25],
        ],
        // Garder à part (jamais diffusée) la vidéo en qualité d'origine, sans métadonnées : permet de revenir en arrière.
        // La copie va sur le disque « originals » du serveur, seulement s'il est persistant (null : détecté).
        'keep_original'    => filter_var(env('VIDEO_KEEP_ORIGINAL', true), FILTER_VALIDATE_BOOL),
        'originals_persistent' => env('ORIGINALS_PERSISTENT'),
        'originals_max_mb' => (int) env('VIDEO_ORIGINALS_MAX_MB', 300),   // au-delà, pas de copie d'origine : le disque se remplirait
        'originals_min_free'   => (int) env('ORIGINALS_MIN_FREE_BYTES', 5_000_000_000),   // place toujours laissée libre
        'timeout'     => (int) env('VIDEO_TIMEOUT', 1800),   // secondes, par vidéo
        'threads'     => (int) env('VIDEO_THREADS', 2),      // cœurs laissés à ffmpeg (0 : tous)
    ],
];
