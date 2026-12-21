<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Découpe choisie par le membre avant de publier une vidéo : début et fin (en secondes) à garder. Appliquée par la tâche vidéo. */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('post_media', function (Blueprint $t) {
            $t->decimal('trim_start', 8, 2)->nullable()->after('duration');
            $t->decimal('trim_end', 8, 2)->nullable()->after('trim_start');
        });
    }

    public function down(): void
    {
        Schema::table('post_media', fn (Blueprint $t) => $t->dropColumn(['trim_start', 'trim_end']));
    }
};
