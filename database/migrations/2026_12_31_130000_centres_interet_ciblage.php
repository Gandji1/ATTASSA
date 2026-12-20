<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ciblage d'un boost par centres d'intérêt :
 *  - users.interests : intérêts choisis par le membre (inscription, profil) ;
 *  - user_interests  : intérêts devinés d'après ce que le membre regarde (recalculés chaque nuit, seulement s'il accepte la publicité personnalisée).
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->json('interests')->nullable());
        Schema::create('user_interests', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('interest', 30);
            $t->unsignedInteger('score')->default(0);
            $t->timestamp('updated_at')->nullable();
            $t->unique(['user_id', 'interest']);
            $t->index('interest');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_interests');
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('interests'));
    }
};
