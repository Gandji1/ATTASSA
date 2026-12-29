<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Envois par morceaux : le fichier arrive petit à petit (et reprend après une coupure) avant la publication.
 * Un dossier par membre, sur le disque du service web ; tout ce qui a plus de 24 h est effacé.
 */
class Televersements
{
    /** Taille maximale d'un morceau accepté (l'application en envoie de 512 Ko à 6 Mo). */
    public const MORCEAU_MAX = 16 * 1048576;
    private const EN_ATTENTE_MAX = 30;
    private const PLACE_LIBRE_MIN = 2_000_000_000;

    public static function racine(): string
    {
        return config('media.televersements') ?: storage_path('app/televersements');
    }

    public static function idValide(string $id): bool
    {
        return (bool) preg_match('/^[A-Za-z0-9]{40}$/', $id);
    }

    /** Place occupée par les envois en attente d'un membre (au plus deux fois la plus grosse vidéo autorisée, plus un). */
    public static function quotaAtteint(int $membre, int $enPlus = 0): bool
    {
        clearstatcache();
        $total = array_sum(array_map(fn ($f) => (int) @filesize($f), glob(self::racine()."/{$membre}/*.part") ?: []));

        return $total + $enPlus > 3 * \App\Services\MediaService::limits()['video'] * 1048576;
    }

    public static function chemin(int $membre, string $id): string
    {
        return self::racine()."/{$membre}/{$id}.part";
    }

    public static function fiche(int $membre, string $id): ?array
    {
        if (! self::idValide($id)) return null;
        $f = self::racine()."/{$membre}/{$id}.json";

        return is_file($f) && is_file(self::chemin($membre, $id)) ? (json_decode((string) file_get_contents($f), true) ?: null) : null;
    }

    public static function noter(int $membre, string $id, array $fiche): void
    {
        file_put_contents(self::racine()."/{$membre}/{$id}.json", json_encode($fiche));
    }

    public static function recu(int $membre, string $id): int
    {
        clearstatcache(true, self::chemin($membre, $id));

        return (int) @filesize(self::chemin($membre, $id));
    }

    /** Ouvre un envoi ; null si le membre en a trop en attente ou si le disque est presque plein. */
    public static function ouvrir(int $membre, string $nom): ?string
    {
        self::purger();
        $dossier = self::racine()."/{$membre}";
        if (! is_dir($dossier)) @mkdir($dossier, 0700, true);
        if (count(glob($dossier.'/*.part') ?: []) >= self::EN_ATTENTE_MAX || self::quotaAtteint($membre)) return null;
        $libre = @disk_free_space($dossier);
        if ($libre !== false && $libre < self::PLACE_LIBRE_MIN && ! app()->runningUnitTests()) return null;

        $id = Str::random(40);
        touch(self::chemin($membre, $id));
        self::noter($membre, $id, ['nom' => Str::limit(basename($nom), 180, ''), 'fini' => false]);

        return $id;
    }

    public static function supprimer(int $membre, string $id): void
    {
        if (! self::idValide($id)) return;
        @unlink(self::chemin($membre, $id));
        @unlink(self::racine()."/{$membre}/{$id}.json");
    }

    public static function purger(int $age = 86400): void
    {
        foreach (glob(self::racine().'/*/*') ?: [] as $f) {
            if (is_file($f) && filemtime($f) < time() - $age) @unlink($f);
        }
    }
}
