<?php

namespace App\Console\Commands;

use App\Support\AdressesEnBase;
use Illuminate\Console\Command;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Quand Neon est plein, ses fichiers les plus anciens rejoignent le volume du serveur.
 *
 * Rien n'est supprimé avant que la copie ait été vérifiée et qu'un délai soit passé (les téléphones gardent des pages
 * en mémoire, avec l'ancienne adresse). Tant que Neon accepte les fichiers, la commande ne touche à rien.
 */
class DechargerNeon extends Command
{
    protected $signature = 'stockage:decharger';

    protected $description = 'Décharge Neon vers le serveur quand Neon est saturé';

    private const TEMOIN = 'preflight/essai-de-place.bin';

    public function handle(): int
    {
        if (media_disk() !== 'medias') {
            $this->line('Stockage partagé inactif : rien à faire.');

            return self::SUCCESS;
        }

        $neon = Storage::disk('s3');
        $serveur = Storage::build([
            'driver' => 'local', 'root' => config('filesystems.disks.medias.racine'),
            'visibility' => 'public', 'directory_visibility' => 'public', 'throw' => true,
        ]);

        $retires = $this->retirer($neon, $serveur);
        $copies = $this->copier($neon, $serveur);

        $this->line("{$copies} fichier(s) copié(s) sur le serveur, {$retires} retiré(s) de Neon.");

        return self::SUCCESS;
    }

    /** Supprime de Neon ce qui est sur le serveur depuis assez longtemps. */
    private function retirer(Filesystem $neon, Filesystem $serveur): int
    {
        $limite = now()->subHours((int) config('filesystems.decharge.attente_heures'));
        $lignes = DB::table('stockage_decharges')->whereNull('retire_le')->where('copie_le', '<=', $limite)->orderBy('id')->get();
        if ($lignes->isEmpty()) return 0;

        $prets = [];
        foreach ($lignes as $l) {
            if ($serveur->exists($l->chemin) && $serveur->size($l->chemin) === (int) $l->taille) {
                $prets[$l->chemin] = $l;
            } elseif ($neon->exists($l->chemin)) {
                DB::table('stockage_decharges')->where('id', $l->id)->delete();      // copie perdue : sera refaite
            } else {
                DB::table('stockage_decharges')->where('id', $l->id)->update(['retire_le' => now()]);   // effacé par son auteur
            }
        }

        // D'abord les adresses Neon écrites en dur en base (notifications…), ensuite seulement la suppression
        $racine = rtrim((string) config('app.url'), '/').'/storage/';
        AdressesEnBase::remplacer(
            collect($prets)->keys()->mapWithKeys(fn ($c) => [$neon->url($c) => $racine.$c])->all(),
            (string) parse_url($neon->url('x'), PHP_URL_HOST),
        );

        $n = 0;
        foreach ($prets as $chemin => $l) {
            $neon->delete($chemin);
            DB::table('stockage_decharges')->where('id', $l->id)->update(['retire_le' => now()]);
            $n++;
        }
        if ($n) Log::warning("Décharge de Neon : {$n} fichier(s) retiré(s) après copie vérifiée.");

        return $n;
    }

    /** Si Neon refuse les fichiers, copie un lot de ses fichiers les plus anciens sur le serveur. */
    private function copier(Filesystem $neon, Filesystem $serveur): int
    {
        // Un lot à la fois : on attend qu'il soit retiré, puis que Neon ait recompté (il garde 6 h d'historique)
        if (DB::table('stockage_decharges')->whereNull('retire_le')->exists()) return 0;
        if (DB::table('stockage_decharges')->where('retire_le', '>', now()->subHours(12))->exists()) return 0;
        if (! $this->neonEstPlein($neon)) {
            $this->line('Neon accepte les fichiers : rien à déplacer.');

            return 0;
        }

        $fichiers = collect($neon->getDriver()->listContents('', true)->toArray())
            ->filter(fn ($e) => $e->isFile() && ! str_starts_with($e->path(), 'preflight/') && ! str_contains($e->path(), '/origine/'))
            ->sortBy(fn ($e) => [$e->lastModified(), $e->path()]);
        $total = (int) $fichiers->sum(fn ($e) => $e->fileSize());

        $lot = (int) config('filesystems.decharge.lot_octets');
        $reserve = (int) config('filesystems.volume_place_minimale');
        $copies = 0;
        $octets = 0;

        foreach ($fichiers as $e) {
            if ($octets >= $lot) break;
            $chemin = $e->path();
            $taille = (int) $e->fileSize();
            $libre = @disk_free_space(config('filesystems.disks.medias.racine'));
            if ($libre !== false && $libre - $taille < $reserve) break;

            try {
                $this->copierUn($neon, $serveur, $chemin, $taille);
            } catch (\Throwable $ex) {
                Log::warning("Décharge de Neon : copie impossible de {$chemin} : ".mb_substr($ex->getMessage(), 0, 150));
                continue;
            }
            DB::table('stockage_decharges')->updateOrInsert(['chemin' => $chemin], ['taille' => $taille, 'copie_le' => now(), 'retire_le' => null]);
            $copies++;
            $octets += $taille;
        }

        Log::warning(sprintf('Neon saturé (%d fichiers, %.0f Mo) : %d copiés sur le serveur (%.0f Mo), retrait dans %d h.',
            $fichiers->count(), $total / 1e6, $copies, $octets / 1e6, config('filesystems.decharge.attente_heures')));

        return $copies;
    }

    /** Copie sous un nom provisoire, vérifie taille et empreinte, puis met en place (jamais de fichier à moitié servi). */
    private function copierUn(Filesystem $neon, Filesystem $serveur, string $chemin, int $taille): void
    {
        if ($serveur->exists($chemin) && $serveur->size($chemin) === $taille) return;

        $provisoire = $chemin.'.decharge';
        $flux = $neon->readStream($chemin);
        try {
            $serveur->writeStream($provisoire, $flux);
        } finally {
            if (is_resource($flux)) fclose($flux);
        }

        $empreinte = trim((string) rescue(fn () => $neon->checksum($chemin), '', false), '"');
        if ($serveur->size($provisoire) !== $taille || (strlen($empreinte) === 32 && ctype_xdigit($empreinte) && md5_file($serveur->path($provisoire)) !== $empreinte)) {
            $serveur->delete($provisoire);
            throw new \RuntimeException('copie différente de l\'original');
        }
        $serveur->move($provisoire, $chemin);
    }

    /** Neon refuse-t-il un fichier pour cause de quota ? (une panne passagère ne compte pas) */
    private function neonEstPlein(Filesystem $neon): bool
    {
        $force = config('filesystems.decharge.neon_plein');
        if ($force !== null) return (bool) $force;

        try {
            $neon->put(self::TEMOIN, str_repeat('0', 256 * 1024));
            $neon->delete(self::TEMOIN);

            return false;
        } catch (\Throwable $e) {
            return str_contains($e->getMessage().($e->getPrevious()?->getMessage() ?? ''), 'QuotaExceeded');
        }
    }
}
