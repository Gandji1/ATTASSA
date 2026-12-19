<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Favoris des lives : un spectateur met un live en favori (et suit ainsi son hôte pour être prévenu de ses prochains directs). */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('live_favorites', function (Blueprint $table) {
            $table->id();
            $table->foreignId('live_id')->constrained()->onDelete('cascade');
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->timestamps();
            $table->unique(['live_id', 'user_id']);
            $table->index('user_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('live_favorites');
    }
};
