<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Lives à plusieurs : un spectateur peut demander à monter sur scène (statut « requested »),
 * l'hôte choisit la disposition de l'écran (auto, grille, côte à côte, vedette, incrustation) et peut couper les demandes.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Le statut d'un invité devient un texte libre (il ne pouvait être qu'invited/joined/declined/left)
        match (DB::getDriverName()) {
            'pgsql' => $this->pgsql(),
            'mysql', 'mariadb' => DB::statement("ALTER TABLE live_guests MODIFY status VARCHAR(12) NOT NULL DEFAULT 'invited'"),
            default => null,
        };

        Schema::table('lives', function (Blueprint $table) {
            if (! Schema::hasColumn('lives', 'layout')) $table->string('layout', 12)->default('auto');
            if (! Schema::hasColumn('lives', 'layout_focus')) $table->unsignedBigInteger('layout_focus')->nullable();
            if (! Schema::hasColumn('lives', 'allow_join_requests')) $table->boolean('allow_join_requests')->default(true);
        });
    }

    private function pgsql(): void
    {
        DB::statement('ALTER TABLE live_guests DROP CONSTRAINT IF EXISTS live_guests_status_check');
        DB::statement('ALTER TABLE live_guests ALTER COLUMN status TYPE VARCHAR(12)');
        DB::statement("ALTER TABLE live_guests ALTER COLUMN status SET DEFAULT 'invited'");
    }

    public function down(): void
    {
        // Volontairement vide : rétrécir la colonne perdrait les demandes en cours.
    }
};
