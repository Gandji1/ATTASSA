<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Réponse par vidéo à un commentaire : le reel garde le commentaire auquel il répond (remix_type = 'reply'). */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('reels', function (Blueprint $t) {
            $t->foreignId('reply_comment_id')->nullable()->constrained('comments')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('reels', function (Blueprint $t) {
            $t->dropConstrainedForeignId('reply_comment_id');
        });
    }
};
