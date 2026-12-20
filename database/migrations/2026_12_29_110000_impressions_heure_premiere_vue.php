<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Heure de la première impression du jour : sert à tracer la courbe du trafic organique heure par heure. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('post_impressions', function (Blueprint $table) {
            $table->timestamp('first_seen_at')->nullable();
            $table->index(['post_id', 'first_seen_at']);
        });
    }

    public function down(): void
    {
        Schema::table('post_impressions', function (Blueprint $table) {
            $table->dropIndex(['post_id', 'first_seen_at']);
            $table->dropColumn('first_seen_at');
        });
    }
};
