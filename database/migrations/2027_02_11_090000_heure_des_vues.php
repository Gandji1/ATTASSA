<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** L'heure de chaque vue (la table ne gardait que le jour) : le fil fait reculer ce qui a déjà été vu. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('content_views') && ! Schema::hasColumn('content_views', 'created_at')) {
            Schema::table('content_views', fn (Blueprint $t) => $t->timestamp('created_at')->nullable());
        }
    }

    public function down(): void {}
};
