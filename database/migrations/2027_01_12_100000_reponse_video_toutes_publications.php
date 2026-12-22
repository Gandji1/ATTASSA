<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Réponse par vidéo à un commentaire de n'importe quelle publication :
 *  - users.reel_allow_video_reply : le membre autorise (ou non) qu'on réponde à ses commentaires par une vidéo ;
 *  - reels.reply_quote_* : le commentaire cité est conservé tel qu'il était (la bulle est de toute façon incrustée dans la vidéo),
 *    pour que la citation reste affichée même si le commentaire est supprimé plus tard.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('users', function (Blueprint $t) { $t->boolean('reel_allow_video_reply')->default(true); });
        Schema::table('reels', function (Blueprint $t) {
            $t->string('reply_quote_name', 120)->nullable();
            $t->string('reply_quote_text', 300)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('reel_allow_video_reply'));
        Schema::table('reels', fn (Blueprint $t) => $t->dropColumn(['reply_quote_name', 'reply_quote_text']));
    }
};
