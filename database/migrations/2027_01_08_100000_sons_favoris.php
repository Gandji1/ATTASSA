<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Sons mis en favori par les membres (page « Découvrir les sons »). */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('sound_favorites', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('sound_id')->constrained()->cascadeOnDelete();
            $t->timestamps();
            $t->unique(['user_id', 'sound_id']);
            $t->index('sound_id');
        });
        Schema::table('sounds', fn (Blueprint $t) => $t->index('created_at'));
    }

    public function down(): void
    {
        Schema::table('sounds', fn (Blueprint $t) => $t->dropIndex(['created_at']));
        Schema::dropIfExists('sound_favorites');
    }
};
