<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

/**
 * Décision du propriétaire : un live n'est enregistré que si son hôte le demande, et les enregistrements déjà présents
 * sur le serveur, à tous les hôtes, sont effacés. Les lives, leurs statistiques et les cadeaux restent.
 * L'effacement est définitif : il n'y a pas de retour arrière.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('lives', 'replay_status') || ! DB::table('lives')->exists()) return;

        $disk = Storage::disk(media_disk());
        $enregistres = DB::table('lives')->whereNotNull('recording_path')->count();
        $fichiers = 0; $octets = 0;
        $effacer = function (string $chemin) use ($disk, &$fichiers, &$octets) {
            try {
                if (! $disk->exists($chemin)) return;
                $taille = $disk->size($chemin);
                if ($disk->delete($chemin)) { $fichiers++; $octets += $taille; }
            } catch (\Throwable $e) {
                Log::warning('Enregistrement de live non effacé', ['chemin' => $chemin, 'erreur' => $e->getMessage()]);
            }
        };

        foreach (DB::table('lives')->select('recording_path', 'replay_thumbnail')->whereNotNull('recording_path')->orWhereNotNull('replay_thumbnail')->get() as $l) {
            if ($l->recording_path) $effacer($l->recording_path);
            if ($l->replay_thumbnail) $effacer($l->replay_thumbnail);
        }
        // Les morceaux en cours d'envoi et les fichiers qui ne sont plus rattachés à aucun live
        foreach (['live-rec', 'lives/replays'] as $dossier) {
            try {   // le stockage en ligne peut être indisponible : le site doit quand même démarrer
                foreach ($disk->allFiles($dossier) as $f) $effacer($f);
                $disk->deleteDirectory($dossier);
            } catch (\Throwable $e) {
                Log::warning('Dossier d\'enregistrements non vidé', ['dossier' => $dossier, 'erreur' => $e->getMessage()]);
            }
        }

        $vide = ['recording_path' => null, 'replay_thumbnail' => null, 'rec_key' => null, 'rec_last_at' => null, 'replay_public' => false];
        DB::table('lives')->whereIn('status', ['live', 'scheduled'])->update($vide + ['replay_status' => null]);
        DB::table('lives')->whereNotIn('status', ['live', 'scheduled'])
            ->where(fn ($q) => $q->whereNotNull('replay_status')->orWhereNotNull('recording_path')->orWhereNotNull('rec_key'))
            ->update($vide + ['replay_status' => 'deleted']);
        DB::table('lives')->update(['record' => false]);

        $bilan = sprintf('Enregistrements de lives effacés : %d live(s), %d fichier(s), %.1f Mo', $enregistres, $fichiers, $octets / 1048576);
        Log::warning($bilan);
        echo PHP_EOL.'  '.$bilan.PHP_EOL;
    }

    public function down(): void {}
};
