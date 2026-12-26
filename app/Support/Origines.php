<?php

namespace App\Support;

use Illuminate\Support\Facades\Storage;

/**
 * Copies « qualité d'origine » des vidéos : jamais diffusées, elles vivent sur le disque du serveur (disque « originals »)
 * et non dans le stockage en ligne, payant et limité. Sans disque persistant (volume monté), aucune copie n'est gardée.
 */
class Origines
{
    public static function disque(): \Illuminate\Contracts\Filesystem\Filesystem
    {
        return Storage::disk('originals');
    }

    /** Le dossier est-il un vrai disque qui survit aux redéploiements ? (volume monté dans le conteneur) */
    public static function pret(): bool
    {
        $force = config('media.video.originals_persistent');
        if ($force !== null) return (bool) $force;
        $dossier = rtrim((string) config('filesystems.disks.originals.root'), '/');
        $montages = @file('/proc/self/mountinfo') ?: [];
        foreach ($montages as $ligne) {
            if ((explode(' ', $ligne)[4] ?? null) === $dossier) return is_writable($dossier);
        }
        return false;
    }

    /** Efface des copies d'origine, où qu'elles soient (disque du serveur, ou stockage en ligne pour les anciennes). */
    public static function effacer(array $chemins): void
    {
        foreach (array_filter($chemins) as $chemin) {
            rescue(fn () => self::disque()->delete($chemin));
            rescue(fn () => Storage::disk(media_disk())->delete($chemin));
        }
    }
}
