<?php

namespace App\Console\Commands;

use App\Support\Origines;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

/**
 * Déplace les copies « qualité d'origine » du stockage en ligne vers le disque du serveur, une par une. Le fichier en
 * ligne n'est retiré qu'après vérification de la copie (taille, et empreinte quand le stockage la donne). Rejouable.
 */
class DeplacerOrigines extends Command
{
    protected $signature = 'videos:deplacer-origines';
    protected $description = 'Déplace les copies d\'origine des vidéos vers le disque du serveur';

    public function handle(): int
    {
        if (! Origines::pret()) {
            $this->warn('Aucun disque persistant monté : rien n\'est déplacé.');
            return self::SUCCESS;
        }
        $source = Storage::disk(media_disk());
        $cible = Origines::disque();
        $n = $octets = 0;

        foreach ($source->allFiles('posts/videos') as $chemin) {
            if (! str_contains($chemin, '/origine/')) continue;
            try {
                $taille = $source->size($chemin);
                if (disk_free_space($cible->path('')) < $taille + (int) config('media.video.originals_min_free')) {
                    Log::warning('Copies d\'origine : plus assez de place sur le serveur, déplacement arrêté');
                    break;
                }
                $flux = $source->readStream($chemin);
                $cible->writeStream($chemin, $flux);
                if (is_resource($flux)) fclose($flux);

                clearstatcache();
                $empreinte = trim((string) rescue(fn () => $source->checksum($chemin), null, false), '"');
                if ($cible->size($chemin) !== $taille || (strlen($empreinte) === 32 && md5_file($cible->path($chemin)) !== $empreinte)) {
                    $cible->delete($chemin);
                    throw new \RuntimeException('copie différente de l\'original');
                }
                $source->delete($chemin);
                $n++;
                $octets += $taille;
            } catch (\Throwable $e) {
                Log::warning('Copie d\'origine non déplacée', ['chemin' => $chemin, 'erreur' => $e->getMessage()]);
            }
        }
        if ($n) Log::warning("Copies d'origine déplacées sur le serveur : {$n} (".round($octets / 1e6).' Mo libérés en ligne)');
        $this->info("{$n} copie(s) déplacée(s).");

        return self::SUCCESS;
    }
}
