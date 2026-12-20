<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Boost : numéro WhatsApp de l'annonceur (bouton « Écrire sur WhatsApp » sous la publication sponsorisée) et nombre de clics dessus. */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('post_boosts', function (Blueprint $t) {
            $t->string('whatsapp_number', 20)->nullable();
            $t->string('whatsapp_message', 160)->nullable();
            $t->unsignedInteger('whatsapp_clicks')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('post_boosts', fn (Blueprint $t) => $t->dropColumn(['whatsapp_number', 'whatsapp_message', 'whatsapp_clicks']));
    }
};
