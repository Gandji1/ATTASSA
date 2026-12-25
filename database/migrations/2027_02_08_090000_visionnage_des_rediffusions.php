<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Temps regardé sur les lives republiés (rediffusions), agrégé par live et par jour, comme pour les publications.
 * Migration additive : rien n'est modifié ni supprimé.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('live_watch_stats')) return;
        Schema::create('live_watch_stats', function (Blueprint $table) {
            $table->id();
            $table->foreignId('live_id')->constrained()->cascadeOnDelete();
            $table->foreignId('owner_id')->constrained('users')->cascadeOnDelete();
            $table->date('day');
            $table->unsignedBigInteger('seconds')->default(0);
            $table->unsignedBigInteger('member_seconds')->default(0);
            $table->unsignedInteger('plays')->default(0);
            $table->timestamps();
            $table->unique(['live_id', 'day']);
            $table->index(['owner_id', 'day']);
        });
    }

    public function down(): void {}
};
