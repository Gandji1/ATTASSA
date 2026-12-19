<?php
namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Mesure le temps d'un aller-retour vers la base et vers Redis DEPUIS le serveur (là où tourne vraiment l'application).
 * Une page qui fait N requêtes SQL coûte N × cette latence : c'est le chiffre qui explique la lenteur ressentie.
 * Le résultat est écrit dans les journaux du conteneur (ligne « [latence] »).
 */
class MeasureLatency extends Command
{
    protected $signature = 'perf:latency {--n=10 : nombre d\'échanges mesurés}';
    protected $description = 'Mesure la latence base de données / Redis depuis le serveur';

    public function handle(): int
    {
        $n = max(3, (int) $this->option('n'));
        DB::select('select 1');   // la connexion est ouverte avant la mesure
        $t = microtime(true);
        for ($i = 0; $i < $n; $i++) DB::select('select 1');
        $db = (microtime(true) - $t) * 1000 / $n;

        $t = microtime(true);
        for ($i = 0; $i < $n; $i++) Cache::get('perf:probe');
        $redis = (microtime(true) - $t) * 1000 / $n;

        $t = microtime(true);
        DB::purge(); DB::select('select 1');
        $connect = (microtime(true) - $t) * 1000;

        $line = sprintf('[latence] base : %.1f ms par requête ; Redis : %.1f ms ; ouverture d\'une connexion base : %.0f ms ; une page de 10 requêtes ≈ %.0f ms de base', $db, $redis, $connect, $db * 10);
        // Le planificateur n'affiche pas la sortie de ses commandes : le résultat est déposé dans Redis et le serveur web le recopie une fois dans ses journaux.
        Cache::put('perf:latency:last', $line, 7200);
        $this->info($line);
        return self::SUCCESS;
    }
}
