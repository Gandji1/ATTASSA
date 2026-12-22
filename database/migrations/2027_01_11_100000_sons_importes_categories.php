<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Mes sons : sons importés (fichier audio ou vidéo de n'importe quel format, ou enregistrement de la voix), sons de la bibliothèque Attasa,
 * catégories, partage privé / public. Les sons déjà extraits de reels restent publics et prêts.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('sounds', function (Blueprint $t) {
            $t->string('origin', 10)->default('reel');          // reel | upload | record | library
            $t->string('category', 12)->nullable();
            $t->string('visibility', 8)->default('public');     // private (moi seul) | public (tout le monde peut l'utiliser)
            $t->string('status', 10)->default('ready');         // processing | ready | failed
            $t->string('error', 200)->nullable();
            $t->string('license_note')->nullable();             // source / licence (bibliothèque)
            $t->timestamp('rights_confirmed_at')->nullable();   // le membre certifie avoir le droit de partager ce son
            $t->json('import_opts')->nullable();
            $t->index(['status', 'visibility', 'category']);
            $t->index(['user_id', 'origin']);
        });
    }

    public function down(): void
    {
        Schema::table('sounds', function (Blueprint $t) {
            $t->dropIndex(['status', 'visibility', 'category']);
            $t->dropIndex(['user_id', 'origin']);
            $t->dropColumn(['origin', 'category', 'visibility', 'status', 'error', 'license_note', 'rights_confirmed_at', 'import_opts']);
        });
    }
};
