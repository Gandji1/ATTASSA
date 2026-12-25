<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Matchs en direct à plusieurs (2 ou 4 camps) : chaque participant du match a sa ligne de score.
 * Purement additif : les duels à deux déjà enregistrés continuent de fonctionner avec leurs colonnes d'origine.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('live_battle_sides')) {
            Schema::create('live_battle_sides', function (Blueprint $table) {
                $table->id();
                $table->foreignId('battle_id')->constrained('live_battles')->cascadeOnDelete();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->unsignedBigInteger('score')->default(0);
                $table->timestamps();
                $table->unique(['battle_id', 'user_id']);
            });
        }
    }

    public function down(): void
    {
        // Rien : on ne retire pas une table qui porte l'historique des matchs.
    }
};
