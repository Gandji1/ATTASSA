<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** L'auteur d'une publication (photo, vidéo, audio, reel) décide si les autres peuvent télécharger ses fichiers. Autorisé par défaut, comme avant. */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('posts', function (Blueprint $t) {
            $t->boolean('allow_download')->default(true)->after('reactions_disabled');
        });
    }

    public function down(): void
    {
        Schema::table('posts', fn (Blueprint $t) => $t->dropColumn('allow_download'));
    }
};
