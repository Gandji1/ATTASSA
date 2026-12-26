<?php

namespace App\Support;

/** Dossiers du serveur qui survivent aux redéploiements (volumes montés par Coolify). */
class Volume
{
    private static array $vus = [];

    /** Vrai si ce dossier est un volume monté et inscriptible : ce qu'on y écrit ne sera pas perdu. */
    public static function monte(string $dossier): bool
    {
        $force = config('filesystems.volume_serveur');        // null : détection ; true/false : imposé (tests)
        if ($force !== null) return (bool) $force;

        $dossier = rtrim($dossier, '/');

        return self::$vus[$dossier] ??= (function () use ($dossier) {
            foreach (@file('/proc/self/mountinfo') ?: [] as $ligne) {
                if ((explode(' ', $ligne)[4] ?? null) === $dossier) return is_writable($dossier);
            }

            return false;
        })();
    }
}
