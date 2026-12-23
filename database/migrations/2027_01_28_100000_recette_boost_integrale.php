<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Nouvelle règle décidée par la plateforme : le boost démarre dès le paiement, sans validation humaine, donc
 * ce que l'annonceur paie est une recette tout de suite et en entier. La part rendue quand un boost est arrêté
 * avant la fin (références ADREFUND-) vient en déduction. Cette migration remet les écritures déjà inscrites
 * à cette règle ; elle ne crée ni ne supprime aucune ligne.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach ([['post_boosts', 'spent', 'BOOST-B', 'boost_publication'],
                  ['ad_campaigns', 'total_spent', 'ADS-C', 'publicite']] as [$table, $colonne, $prefixe, $source]) {
            DB::table($table)->where('budget_held', '>', 0)
                ->select('id', 'budget_held', 'refunded_at', $colonne)->orderBy('id')
                ->chunk(200, function ($lignes) use ($colonne, $prefixe, $source) {
                    foreach ($lignes as $l) {
                        $encaisse = round((float) $l->budget_held, 2);
                        $rendu    = $l->refunded_at ? round(max(0, $encaisse - (float) $l->{$colonne}), 2) : 0.0;
                        DB::table('platform_revenues')->where('source', $source)->where('reference', $prefixe.$l->id)
                            ->update(['gross' => $encaisse, 'payee_amount' => $rendu, 'commission' => round($encaisse - $rendu, 2)]);
                    }
                });
        }
    }

    public function down(): void
    {
        // Un registre ne se réécrit pas en arrière.
    }
};
