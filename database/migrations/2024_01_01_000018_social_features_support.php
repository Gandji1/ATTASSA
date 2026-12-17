<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Chacun peut désactiver l'envoi de ses accusés de lecture (et, en échange, ne voit plus ceux des autres).
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('show_read_receipts')->default(true)->after('show_online_status');
        });

        // Une réponse à une story peut être une simple réaction emoji.
        Schema::table('story_replies', function (Blueprint $table) {
            $table->string('emoji', 20)->nullable();
        });

        // Les lecteurs et la modération retrouvent vite un message non lu / une demande en attente.
        Schema::table('message_reads', function (Blueprint $table) {
            $table->index(['user_id', 'message_id']);
        });
        Schema::table('verification_requests', function (Blueprint $table) {
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::table('verification_requests', fn (Blueprint $t) => $t->dropIndex(['status', 'created_at']));
        Schema::table('message_reads', fn (Blueprint $t) => $t->dropIndex(['user_id', 'message_id']));
        Schema::table('story_replies', fn (Blueprint $t) => $t->dropColumn('emoji'));
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('show_read_receipts'));
    }
};
