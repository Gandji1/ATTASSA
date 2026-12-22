<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Valeurs par défaut du membre pour ses futurs reels : autoriser le duo, le collage, l'usage de son son (modifiables reel par reel). */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) {
            $t->boolean('reel_allow_duet')->default(true);
            $t->boolean('reel_allow_stitch')->default(true);
            $t->boolean('reel_allow_sound')->default(true);
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['reel_allow_duet', 'reel_allow_stitch', 'reel_allow_sound']));
    }
};
