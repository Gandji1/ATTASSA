<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\Process\Process;

/**
 * Sauvegarde logique de la base PostgreSQL (pg_dump, format « custom » compressé), déposée sur le disque
 * privé (bucket S3/R2 non public en production), validée par pg_restore --list, avec rotation.
 * Neon conserve aussi un historique (restauration à un instant donné) : cette copie est INDÉPENDANTE du
 * fournisseur et reste exploitable si le projet Neon est perdu.
 */
class BackupDatabase extends Command
{
    protected $signature = 'db:backup {--keep=14 : nombre de sauvegardes conservées} {--disk= : disque de destination (défaut : disque privé)}';
    protected $description = 'Sauvegarde la base PostgreSQL (pg_dump), la vérifie et supprime les plus anciennes';

    public function handle(): int
    {
        $conn = config('database.default');
        $cfg = config("database.connections.{$conn}");
        if (($cfg['driver'] ?? null) !== 'pgsql') {
            $this->error('db:backup ne gère que PostgreSQL (connexion actuelle : '.($cfg['driver'] ?? '?').').');
            return self::FAILURE;
        }

        // Neon : la sauvegarde passe par l'hôte DIRECT (le pooler ne convient pas à pg_dump).
        $host = config('backup.db_host') ?: $cfg['host'];
        $env = array_filter([
            'PGHOST'     => is_array($host) ? $host[0] : $host,
            'PGPORT'     => (string) $cfg['port'],
            'PGUSER'     => $cfg['username'],
            'PGPASSWORD' => (string) $cfg['password'],
            'PGDATABASE' => $cfg['database'],
            'PGSSLMODE'  => $cfg['sslmode'] ?? null,
        ], fn ($v) => $v !== null && $v !== '');

        $tmp = tempnam(sys_get_temp_dir(), 'attasa-dump-');
        try {
            $dump = new Process(['pg_dump', '--format=custom', '--compress=6', '--no-owner', '--no-privileges', '--file='.$tmp], null, $env, null, 1800);
            $dump->run();
            if (! $dump->isSuccessful()) {
                $this->error('pg_dump a échoué : '.trim($dump->getErrorOutput()));
                return self::FAILURE;
            }
            if (! is_file($tmp) || filesize($tmp) < 200) {
                $this->error('La sauvegarde est vide.');
                return self::FAILURE;
            }
            // La sauvegarde n'est bonne que si elle se relit : le sommaire doit contenir des tables.
            $check = new Process(['pg_restore', '--list', $tmp]);
            $check->run();
            if (! $check->isSuccessful() || ! str_contains($check->getOutput(), ' TABLE ')) {
                $this->error('La sauvegarde est illisible (pg_restore --list a échoué).');
                return self::FAILURE;
            }

            $disk = $this->option('disk') ?: private_disk();
            $name = 'backups/db/attasa-'.now()->utc()->format('Ymd-His').'.dump';
            $stream = fopen($tmp, 'rb');
            Storage::disk($disk)->put($name, $stream);
            if (is_resource($stream)) fclose($stream);
            if (! Storage::disk($disk)->exists($name)) {
                $this->error("Écriture sur le disque « {$disk} » non confirmée.");
                return self::FAILURE;
            }
            $this->info(sprintf('Sauvegarde %s (%s) sur « %s ».', $name, $this->human(filesize($tmp)), $disk));

            // Rotation : on garde les N plus récentes (les noms sont horodatés).
            $all = collect(Storage::disk($disk)->files('backups/db'))->filter(fn ($f) => str_ends_with($f, '.dump'))->sort()->values();
            $surplus = $all->slice(0, max(0, $all->count() - max(1, (int) $this->option('keep'))));
            foreach ($surplus as $old) {
                Storage::disk($disk)->delete($old);
            }
            if ($surplus->isNotEmpty()) $this->line($surplus->count().' ancienne(s) sauvegarde(s) supprimée(s).');
            return self::SUCCESS;
        } finally {
            if (is_file($tmp)) @unlink($tmp);
        }
    }

    private function human(int $bytes): string
    {
        return $bytes >= 1048576 ? round($bytes / 1048576, 1).' Mo' : round($bytes / 1024).' Ko';
    }
}
