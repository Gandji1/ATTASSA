<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ajout purement additif (aucune colonne existante n'est touchée) :
 *  - users.data_saver : le membre demande à économiser son forfait Internet.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            if (! Schema::hasColumn('users', 'data_saver')) {
                $t->boolean('data_saver')->default(false);
            }
        });
    }

    public function down(): void
    {
        // Rien : on ne retire pas de colonnes d'une base déjà en service.
    }
};
