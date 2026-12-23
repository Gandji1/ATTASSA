<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Contenu réservé aux adultes : une publication marquée ainsi n'apparaît jamais publiquement.
 * Elle n'est visible que pour son auteur, pour les membres majeurs qui ont activé ce centre d'intérêt,
 * et par lien direct après un avertissement. Migration additive : rien n'est retiré.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('posts', function (Blueprint $t) {
            $t->boolean('is_sensitive')->default(false)->index();
            // 'declare' (l'auteur l'a indiqué), 'detecte' (le système l'a reconnu), 'moderation' (un modérateur l'a marqué)
            $t->string('sensitive_source', 20)->nullable();
        });

        Schema::table('users', function (Blueprint $t) {
            $t->boolean('adult_opt_in')->default(false);      // le centre d'intérêt est activé
            $t->timestamp('adult_confirmed_at')->nullable();  // majorité confirmée par le membre
        });

        if (Schema::hasTable('reels')) {
            Schema::table('reels', fn (Blueprint $t) => $t->boolean('is_sensitive')->default(false)->index());
        }
    }

    public function down(): void
    {
        Schema::table('posts', fn (Blueprint $t) => $t->dropColumn(['is_sensitive', 'sensitive_source']));
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn(['adult_opt_in', 'adult_confirmed_at']));
        if (Schema::hasTable('reels')) {
            Schema::table('reels', fn (Blueprint $t) => $t->dropColumn('is_sensitive'));
        }
    }
};
