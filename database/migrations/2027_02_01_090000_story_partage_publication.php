<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Partager une publication dans sa story (comme sur Facebook et Instagram).
 * Migration additive : une colonne qui peut rester vide ; rien n'est retiré, les applications
 * déjà installées continuent de fonctionner.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('stories', 'shared_post_id')) {
            Schema::table('stories', function (Blueprint $t) {
                $t->foreignId('shared_post_id')->nullable()->after('storiable_id')
                    ->constrained('posts')->nullOnDelete();
            });
        }
    }

    public function down(): void
    {
        // Rien : migration additive (voir docs/PASSATION.md).
    }
};
