<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Remplace des adresses de fichiers écrites en dur dans les colonnes de texte (données des notifications…). */
class AdressesEnBase
{
    /**
     * @param  array<string,string>  $remplacements  ancienne adresse => nouvelle
     * @param  string  $repere  morceau commun aux anciennes adresses (le nom d'hôte), pour ne visiter que les colonnes concernées
     */
    public static function remplacer(array $remplacements, string $repere): void
    {
        if (! $remplacements || $repere === '') return;

        $pg = DB::connection()->getDriverName() === 'pgsql';
        $grammaire = DB::connection()->getQueryGrammar();

        // Les tables de cette base seulement (MariaDB listerait aussi celles des bases voisines)
        foreach (Schema::getTables(Schema::getCurrentSchemaName()) as $table) {
            $nom = $table['name'];
            foreach (Schema::getColumns($nom) as $colonne) {
                $type = strtolower($colonne['type_name']);
                if (! preg_match('/char|text|json/', $type)) continue;

                $col = $grammaire->wrap($colonne['name']);
                $texte = $pg ? "CAST($col AS TEXT)" : "CAST($col AS CHAR)";
                if (! DB::table($nom)->whereRaw("$texte LIKE ?", ['%'.$repere.'%'])->exists()) continue;

                $retour = $pg && str_starts_with($type, 'json') ? "::$type" : '';
                foreach ($remplacements as $ancienne => $nouvelle) {
                    // Deux écritures possibles : telle quelle, ou échappée par JSON (https:\/\/…)
                    foreach ([[$ancienne, $nouvelle], [str_replace('/', '\/', $ancienne), str_replace('/', '\/', $nouvelle)]] as [$a, $n]) {
                        DB::update('UPDATE '.$grammaire->wrapTable($nom)." SET $col = REPLACE($texte, ?, ?)$retour WHERE POSITION(? IN $texte) > 0", [$a, $n, $a]);
                    }
                }
            }
        }
    }
}
