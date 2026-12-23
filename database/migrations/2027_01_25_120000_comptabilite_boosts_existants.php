<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Comptabilité : les boosts et campagnes lancés avant la mise en place du registre n'ont aucune écriture,
 * alors que l'argent a bien quitté le portefeuille de l'annonceur. On crée l'écriture manquante pour chacun :
 * payé par le membre = budget retenu, gardé par la plateforme = ce qui a été consommé, rendu = le reliquat
 * déjà remboursé. À partir d'ici, chaque nouveau boost reçoit son écriture dès son lancement.
 */
return new class extends Migration
{
    public function up(): void
    {
        $existantes = DB::table('platform_revenues')
            ->whereIn('source', ['boost_publication', 'publicite'])->pluck('reference')->flip();
        $lignes = [];
        $now = now();

        foreach ([
            ['post_boosts', 'boost_publication', 'BOOST-B', 'spent'],
            ['ad_campaigns', 'publicite', 'ADS-C', 'total_spent'],
        ] as [$table, $source, $prefixe, $colonneDepense]) {
            DB::table($table)->where('budget_held', '>', 0)
                ->select('id', 'user_id', 'budget_held', $colonneDepense.' as depense', 'refunded_at', 'created_at')
                ->orderBy('id')->chunk(500, function ($rows) use (&$lignes, $existantes, $source, $prefixe, $now) {
                    foreach ($rows as $r) {
                        $reference = $prefixe.$r->id;
                        if ($existantes->has($reference)) {
                            continue;
                        }
                        $encaisse = round((float) $r->budget_held, 2);
                        $garde    = round(min((float) $r->depense, $encaisse), 2);
                        $lignes[] = [
                            'source' => $source, 'reference' => $reference,
                            'payer_id' => $r->user_id, 'payee_id' => null,
                            'gross' => $encaisse,
                            'payee_amount' => $r->refunded_at ? round(max(0, $encaisse - $garde), 2) : 0,
                            'commission' => $garde,
                            'currency' => 'XOF',
                            'created_at' => $r->created_at ?: $now, 'updated_at' => $now,
                        ];
                    }
                });
        }

        foreach (array_chunk($lignes, 300) as $paquet) {
            DB::table('platform_revenues')->insert($paquet);
        }

        // La consommation déjà inscrite ne doit pas être recomptée par la tâche planifiée.
        DB::table('post_boosts')->update(['revenue_booked' => DB::raw('spent')]);
        DB::table('ad_campaigns')->update(['revenue_booked' => DB::raw('total_spent')]);
    }

    public function down(): void
    {
        // Les écritures comptables ne sont pas supprimées : un registre ne se réécrit pas.
    }
};
