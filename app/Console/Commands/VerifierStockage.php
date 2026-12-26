<?php

namespace App\Console\Commands;

use App\Support\DisqueHybride;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/** Écrit, relit et efface un petit fichier sur les disques des membres : dit dans les journaux où vont les envois. */
class VerifierStockage extends Command
{
    protected $signature = 'stockage:verifier';

    protected $description = 'Vérifie que les fichiers des membres peuvent être enregistrés';

    public function handle(): int
    {
        $ok = true;
        foreach (['médias' => media_disk(), 'documents privés' => private_disk()] as $nom => $disque) {
            try {
                $disk = Storage::disk($disque);
                $chemin = 'preflight/verif-'.bin2hex(random_bytes(4)).'.txt';
                $disk->put($chemin, 'ok');
                $relu = $disk->get($chemin) === 'ok';
                $adaptateur = $disk->getAdapter();
                $lieu = $adaptateur instanceof DisqueHybride && $adaptateur->surServeur($chemin) ? 'sur le serveur' : "disque « {$disque} »";
                $disk->delete($chemin);
                $this->line("Stockage {$nom} : écriture ".($relu ? 'réussie' : 'RELECTURE FAUSSE')." ({$lieu}).");
                $ok = $ok && $relu;
            } catch (\Throwable $e) {
                $this->error("Stockage {$nom} : ÉCHEC — ".mb_substr($e->getMessage(), 0, 250));
                $ok = false;
            }
        }

        return $ok ? self::SUCCESS : self::FAILURE;
    }
}
