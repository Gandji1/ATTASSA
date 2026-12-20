<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Artisan;

/** Reprend dans le fil les objets récents déjà publiés (30 derniers jours). */
return new class extends Migration
{
    public function up(): void
    {
        try {
            Artisan::call('feed:annonces-rattrapage', ['--days' => 30]);
        } catch (\Throwable $e) {
            report($e);   // un rattrapage manqué ne doit jamais empêcher le démarrage
        }
    }

    public function down(): void {}
};
