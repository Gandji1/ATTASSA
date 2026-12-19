<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Classement du fil : chaque publication porte un score d'engagement (j'aime, commentaires, partages, enregistrements,
 * vitesse récente) recalculé au fil des interactions, plus une mesure de « controverse » et de « surprise ».
 * Chaque commentaire porte une « chaleur » (ton vif/critique) qui permet de le mettre en avant.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('posts', function (Blueprint $table) {
            $table->double('hot_score')->default(0);
            $table->float('controversy')->default(0);
            $table->float('surprise')->default(0);
            $table->timestamp('ranked_at')->nullable();
            $table->index('hot_score');
        });
        Schema::table('comments', function (Blueprint $table) {
            $table->float('heat')->default(0);
            $table->index(['post_id', 'heat']);
        });
    }

    public function down(): void
    {
        Schema::table('comments', function (Blueprint $table) { $table->dropIndex(['post_id', 'heat']); $table->dropColumn('heat'); });
        Schema::table('posts', function (Blueprint $table) { $table->dropIndex(['hot_score']); $table->dropColumn(['hot_score', 'controversy', 'surprise', 'ranked_at']); });
    }
};
