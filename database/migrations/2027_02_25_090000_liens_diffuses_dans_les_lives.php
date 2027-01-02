<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Lien diffusé pendant un live (YouTube, Facebook, TikTok, fichier vidéo, page…) et liste de ceux déjà diffusés. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lives', function (Blueprint $table) {
            $table->json('lien')->nullable();    // ce qui est à l'écran maintenant (lecteur, lecture/pause, position)
            $table->json('liens')->nullable();   // tout ce qui a été diffusé, pour la rediffusion
        });
    }

    public function down(): void
    {
        Schema::table('lives', function (Blueprint $table) {
            $table->dropColumn(['lien', 'liens']);
        });
    }
};
