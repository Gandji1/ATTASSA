<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('reels', function (Blueprint $table) {
            $table->boolean('allow_remix')->default(true);   // l'auteur peut refuser les remix
            $table->index('original_reel_id');
            $table->index('created_at');
        });
        Schema::table('watch_histories', fn (Blueprint $t) => $t->index(['user_id', 'updated_at']));
        Schema::table('video_playlists', fn (Blueprint $t) => $t->index(['user_id', 'created_at']));
    }

    public function down(): void
    {
        Schema::table('video_playlists', fn (Blueprint $t) => $t->dropIndex(['user_id', 'created_at']));
        Schema::table('watch_histories', fn (Blueprint $t) => $t->dropIndex(['user_id', 'updated_at']));
        Schema::table('reels', function (Blueprint $t) {
            $t->dropIndex(['created_at']); $t->dropIndex(['original_reel_id']); $t->dropColumn('allow_remix');
        });
    }
};
