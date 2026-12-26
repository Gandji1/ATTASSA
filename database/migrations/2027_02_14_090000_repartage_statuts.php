<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Repartager le statut d'une autre personne dans le sien (si son auteur l'autorise).
 * Migration additive. Le repartage ne copie pas le fichier : il renvoie au statut d'origine.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('stories', 'allow_reshare')) {
            Schema::table('stories', fn (Blueprint $t) => $t->boolean('allow_reshare')->default(true));
        }
        if (! Schema::hasColumn('stories', 'reshared_story_id')) {
            Schema::table('stories', fn (Blueprint $t) => $t->foreignId('reshared_story_id')->nullable()->constrained('stories')->cascadeOnDelete());
        }
    }

    public function down(): void
    {
        // Rien : migration additive (voir docs/PASSATION.md).
    }
};
