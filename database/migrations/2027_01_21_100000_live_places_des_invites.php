<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lives à plusieurs : l'hôte choisit la place de chacun (vedette, modérateur, invités). Liste ordonnée d'identifiants,
 * la première place étant la vedette. Colonne ajoutée, rien d'existant n'est modifié.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lives', function (Blueprint $table) {
            if (! Schema::hasColumn('lives', 'layout_slots')) $table->json('layout_slots')->nullable();
        });
    }

    public function down(): void
    {
        // Volontairement vide : migrations additives seulement.
    }
};
