<?php

use Illuminate\Support\Facades\Storage;

if (!function_exists('media_disk')) {
    /**
     * Disque où sont enregistrés les médias envoyés par les membres
     * (avatars, photos, vidéos, pièces jointes...).
     * MEDIA_DISK=public (disque local, défaut) ou s3 (AWS S3, Cloudflare R2...).
     * En production sur Coolify, utiliser s3 : le disque d'un conteneur est éphémère.
     */
    function media_disk(): string
    {
        $disque = config('filesystems.media', 'public');

        // Stockage en ligne + volume du serveur monté : les deux se partagent les fichiers (voir DisqueHybride).
        return $disque === 's3' && \App\Support\Volume::monte(storage_path('app/public')) ? 'medias' : $disque;
    }
}

if (!function_exists('media_url')) {
    /**
     * URL publique d'un média enregistré sur le disque média.
     * Une URL déjà complète (https://...) est renvoyée telle quelle.
     */
    function media_url(?string $path): ?string
    {
        if ($path === null || $path === '') {
            return null;
        }
        if (preg_match('#^(https?:)?//#i', $path)) {
            return $path;
        }

        $disk = media_disk();
        $path = ltrim($path, '/');

        // Disque local : URL relative au site (fonctionne sur 127.0.0.1:8000 comme en production).
        if (config("filesystems.disks.{$disk}.driver") === 'local') {
            return asset('storage/'.$path);
        }

        return Storage::disk($disk)->url($path);
    }
}

if (!function_exists('private_disk')) {
    /** Disque des documents privés (CV...), jamais exposé par une URL publique. */
    function private_disk(): string
    {
        $disque = config('filesystems.private', 'local');

        return $disque === 's3_private' && \App\Support\Volume::monte(storage_path('app/prive')) ? 'prive' : $disque;
    }
}

if (!function_exists('media_sur_place')) {
    /**
     * Sait-on, SANS interroger le stockage en ligne, que ce fichier est disponible ?
     * Une question au stockage distant coûte 0,3 à 0,6 s : posée pour chaque image pendant la
     * fabrication d'une page, elle faisait attendre plusieurs secondes avant d'afficher quoi que ce soit.
     */
    function media_sur_place(string $chemin): bool
    {
        try {
            $disque = media_disk();
            // Disque partagé : seul le volume du serveur est consulté (lecture locale, immédiate)
            if ($disque === 'medias') return is_file(rtrim((string) config('filesystems.disks.medias.racine'), '/').'/'.$chemin);
            if (config("filesystems.disks.{$disque}.driver") === 'local') return Storage::disk($disque)->exists($chemin);

            // Stockage en ligne seul : ce que le contrôleur d'aperçu a déjà constaté
            return (bool) \Illuminate\Support\Facades\Cache::get('apercu:'.$chemin, false);
        } catch (\Throwable) {
            return false;
        }
    }
}

if (!function_exists('media_apercu')) {
    /**
     * URL d'une image à la taille réellement affichée, au lieu de l'original.
     *
     * Un téléphone affiche une photo sur 390 points de large : lui envoyer l'original de 2048 pixels
     * fait payer au membre cinq à dix fois trop de données. Cette fonction renvoie l'adresse d'une
     * version réduite en WebP, fabriquée à la première demande puis conservée comme un fichier normal
     * (cache d'un an côté navigateur et côté serveur). Les anciennes photos en profitent aussi.
     *
     * $taille : 'avatar' (256 px), 'vignette' (480 px), 'moyen' (1080 px).
     */
    function media_apercu(?string $chemin, string $taille = 'moyen'): ?string
    {
        if ($chemin === null || $chemin === '') return null;
        if (preg_match('#^(https?:)?//#i', $chemin)) return $chemin;              // image hébergée ailleurs
        if (! array_key_exists($taille, (array) config('media.apercus'))) return media_url($chemin);

        $chemin = ltrim($chemin, '/');
        $ext = strtolower(pathinfo($chemin, PATHINFO_EXTENSION));
        if (! in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) return media_url($chemin);

        // Déjà fabriqué et sur place : on sert le fichier statique (aucun passage par PHP).
        $derive = 'apercus/'.$taille.'/'.preg_replace('/\.[A-Za-z0-9]+$/', '', $chemin).'.webp';
        if (media_sur_place($derive)) return media_url($derive);

        // Sinon le navigateur le demandera lui-même, image par image, sans retarder la page.
        return route('media.apercu', ['taille' => $taille, 'chemin' => $chemin]);
    }
}
