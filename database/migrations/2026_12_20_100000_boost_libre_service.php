<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Boost en libre-service : démarrage automatique (contrôles automatiques), pause/reprise, résultats. */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('post_boosts', function (Blueprint $t) {
            $t->timestamp('paused_at')->nullable();
            $t->boolean('auto_approved')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('post_boosts', fn (Blueprint $t) => $t->dropColumn(['paused_at', 'auto_approved']));
    }
};
