<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('lives', function (Blueprint $t) {
            $t->boolean('record')->default(true);              // l'hôte enregistre-t-il ce live pour la rediffusion ?
            $t->boolean('allow_download')->default(true);      // les autres peuvent-ils télécharger la rediffusion ?
            $t->string('rec_key', 40)->nullable();             // dossier (aléatoire) des morceaux en cours d'envoi
            $t->string('rec_mime', 60)->nullable();
            $t->timestamp('rec_last_at')->nullable();          // dernier morceau reçu
            $t->string('replay_status', 16)->nullable()->index(); // recording | processing | ready | failed | expired
            $t->unsignedInteger('replay_duration')->nullable();
            $t->unsignedBigInteger('replay_size')->nullable();
            $t->unsignedInteger('replay_views')->default(0);
            $t->string('replay_thumbnail')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('lives', function (Blueprint $t) {
            $t->dropColumn(['record', 'allow_download', 'rec_key', 'rec_mime', 'rec_last_at', 'replay_status', 'replay_duration', 'replay_size', 'replay_views', 'replay_thumbnail']);
        });
    }
};
