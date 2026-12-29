<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** Qualité de diffusion choisie par l'auteur d'une vidéo (vide : « standard », le réglage habituel). */
    public function up(): void
    {
        if (Schema::hasTable('post_media') && ! Schema::hasColumn('post_media', 'quality')) {
            Schema::table('post_media', fn (Blueprint $table) => $table->string('quality', 10)->nullable());
        }
    }

    public function down(): void {}
};
