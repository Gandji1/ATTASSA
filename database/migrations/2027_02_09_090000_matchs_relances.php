<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Matchs en direct relancés d'une manche à l'autre. Purement additif. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('live_battles', 'auto_repeat')) {
            Schema::table('live_battles', fn (Blueprint $t) => $t->boolean('auto_repeat')->default(false));
        }
        if (! Schema::hasColumn('live_battles', 'round')) {
            Schema::table('live_battles', fn (Blueprint $t) => $t->unsignedInteger('round')->default(1));
        }
        if (! Schema::hasColumn('live_battles', 'series_id')) {
            Schema::table('live_battles', fn (Blueprint $t) => $t->unsignedBigInteger('series_id')->nullable()->index());
        }
    }

    public function down(): void
    {
        // Rien : on ne retire pas des colonnes qui portent l'historique des matchs.
    }
};
