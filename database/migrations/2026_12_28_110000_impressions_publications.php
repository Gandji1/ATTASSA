<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Impressions organiques : une ligne par membre, par publication et par jour (portée = membres distincts),
 * `hits` compte les affichages répétés (impressions). Sert aux statistiques sous chaque publication.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('post_impressions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('post_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('day');
            $table->unsignedSmallInteger('hits')->default(1);
            $table->unique(['post_id', 'user_id', 'day']);
            $table->index(['post_id', 'day']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('post_impressions');
    }
};
