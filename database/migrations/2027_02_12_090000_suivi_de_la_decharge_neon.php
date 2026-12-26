<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Suivi des fichiers copiés de Neon vers le serveur (voir `stockage:decharger`). */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('stockage_decharges')) {
            Schema::create('stockage_decharges', function (Blueprint $t) {
                $t->id();
                $t->string('chemin', 500)->unique();
                $t->unsignedBigInteger('taille');
                $t->timestamp('copie_le');
                $t->timestamp('retire_le')->nullable()->index();     // supprimé de Neon
            });
        }
    }

    public function down(): void {}
};
