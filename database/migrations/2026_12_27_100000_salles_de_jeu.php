<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Salles de jeu à deux (course, football) : un ami invité rejoint en temps réel ; résultat enregistré. */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('game_rooms', function (Blueprint $t) {
            $t->id();
            $t->string('game', 20);                                   // race | football
            $t->foreignId('host_id')->constrained('users')->cascadeOnDelete();
            $t->foreignId('guest_id')->constrained('users')->cascadeOnDelete();
            $t->string('status', 20)->default('waiting');             // waiting | playing | finished | declined | expired
            $t->json('settings')->nullable();                         // tours, durée du match…
            $t->json('results')->nullable();                          // résultat annoncé par chaque joueur
            $t->foreignId('winner_id')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('expires_at');
            $t->timestamp('started_at')->nullable();
            $t->timestamp('finished_at')->nullable();
            $t->timestamps();
            $t->index(['guest_id', 'status']);
            $t->index(['host_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('game_rooms');
    }
};
