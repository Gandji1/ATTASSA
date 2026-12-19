<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Défis d'échecs entre amis : la partie se joue sur Lichess, nous gardons le défi et l'historique.
        Schema::create('game_challenges', function (Blueprint $table) {
            $table->id();
            $table->string('game', 20)->default('chess');
            $table->foreignId('challenger_id')->constrained('users')->onDelete('cascade');
            $table->foreignId('opponent_id')->constrained('users')->onDelete('cascade');
            $table->string('status', 12)->default('pending');   // pending | accepted | declined | expired
            $table->string('external_id', 40)->nullable();      // identifiant du défi chez Lichess
            $table->string('challenger_url', 300)->nullable();
            $table->string('opponent_url', 300)->nullable();
            $table->unsignedSmallInteger('time_minutes');       // temps initial par joueur
            $table->unsignedSmallInteger('increment_seconds')->default(0);
            $table->timestamp('expires_at');
            $table->timestamp('responded_at')->nullable();
            $table->timestamps();
            $table->index(['challenger_id', 'status']);
            $table->index(['opponent_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('game_challenges');
    }
};
