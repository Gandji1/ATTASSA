<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Temps réellement regardé (vidéos) et écouté (audios), agrégé par publication et par jour.
 * Sert aux statistiques du créateur et au seuil de minutes du programme de rémunération.
 * Migration additive : rien n'est modifié ni supprimé, l'ancienne application continue de fonctionner.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('media_watch_stats')) {
            Schema::create('media_watch_stats', function (Blueprint $table) {
                $table->id();
                $table->foreignId('post_id')->constrained()->cascadeOnDelete();
                $table->foreignId('owner_id')->constrained('users')->cascadeOnDelete();
                $table->date('day');
                $table->string('kind', 10)->default('video');          // video | audio
                $table->unsignedBigInteger('seconds')->default(0);       // tout le monde, visiteurs compris
                $table->unsignedBigInteger('member_seconds')->default(0); // membres connectés : base de la rémunération
                $table->unsignedInteger('plays')->default(0);            // lectures démarrées
                $table->timestamps();
                $table->unique(['post_id', 'day']);
                $table->index(['owner_id', 'day']);
            });
        }

        // Abonnés déjà payés : le programme ne paie que les nouveaux, jamais deux fois les mêmes.
        if (Schema::hasTable('creator_programs') && ! Schema::hasColumn('creator_programs', 'followers_paid')) {
            Schema::table('creator_programs', function (Blueprint $table) {
                $table->unsignedInteger('followers_paid')->default(0)->after('watch_views_paid');
            });
        }
    }

    /** Rien à défaire : une ancienne version de l'application ignore simplement ces données. */
    public function down(): void {}
};
