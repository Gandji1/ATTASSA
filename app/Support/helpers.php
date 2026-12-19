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
        return config('filesystems.media', 'public');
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
        return config('filesystems.private', 'local');
    }
}
