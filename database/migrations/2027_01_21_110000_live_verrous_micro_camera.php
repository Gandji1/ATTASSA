<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lives : quand l'hôte ou un modérateur coupe le micro ou la caméra d'un invité, la coupure est verrouillée jusqu'à ce qu'il
 * l'autorise de nouveau (sinon l'invité la rallumerait aussitôt). Colonnes ajoutées, rien d'existant n'est modifié.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('live_guests', function (Blueprint $table) {
            if (! Schema::hasColumn('live_guests', 'mic_locked')) $table->boolean('mic_locked')->default(false);
            if (! Schema::hasColumn('live_guests', 'cam_locked')) $table->boolean('cam_locked')->default(false);
        });
    }

    public function down(): void
    {
        // Volontairement vide : migrations additives seulement.
    }
};
