<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Vidéos diffusées en version légère : « allegee_at » dit qu'une vidéo est passée par le recodage,
 * « path_origine » garde à part la qualité d'origine (jamais diffusée).
 * Migration additive : rien n'est retiré ni modifié.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('post_media', 'path_origine')) {
            Schema::table('post_media', function (Blueprint $t) {
                $t->string('path_origine')->nullable();
            });
        }
        if (! Schema::hasColumn('post_media', 'allegee_at')) {
            Schema::table('post_media', function (Blueprint $t) {
                $t->timestamp('allegee_at')->nullable();
                $t->index(['type', 'allegee_at']);
            });
        }
    }

    public function down(): void {}
};
