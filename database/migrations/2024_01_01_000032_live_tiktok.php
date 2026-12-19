<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Lives « façon TikTok » : cadeaux avec combos, objectif, message épinglé, modération, mode lent, duels. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lives', function (Blueprint $table) {
            $table->decimal('gifts_total', 14, 2)->default(0);
            $table->string('goal_label', 60)->nullable();
            $table->decimal('goal_amount', 14, 2)->nullable();
            $table->unsignedBigInteger('pinned_message_id')->nullable();
            $table->unsignedSmallInteger('slow_mode_seconds')->default(0);
        });

        Schema::create('live_moderators', function (Blueprint $table) {
            $table->id();
            $table->foreignId('live_id')->constrained()->onDelete('cascade');
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->timestamps();
            $table->unique(['live_id', 'user_id']);
        });

        Schema::create('live_restrictions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('live_id')->constrained()->onDelete('cascade');
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->string('type', 10); // mute | kick
            $table->foreignId('by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
            $table->unique(['live_id', 'user_id', 'type']);
        });

        Schema::create('live_battles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('live_id')->constrained()->onDelete('cascade');
            $table->foreignId('opponent_id')->constrained('users')->onDelete('cascade');
            $table->string('status', 10)->default('active'); // active | ended
            $table->unsignedSmallInteger('duration_seconds');
            $table->timestamp('starts_at');
            $table->timestamp('ends_at');
            $table->unsignedBigInteger('host_score')->default(0);
            $table->unsignedBigInteger('opponent_score')->default(0);
            $table->foreignId('winner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['live_id', 'status']);
        });

        Schema::table('live_badges', function (Blueprint $table) {
            $table->decimal('amount', 14, 2)->change();
            $table->unsignedSmallInteger('quantity')->default(1);
            $table->unsignedBigInteger('battle_id')->nullable();
            $table->index(['live_id', 'sender_id']);
            $table->index(['receiver_id', 'sender_id']);
        });
        // Reste d'un retour arrière MySQL : l'index composite sert de nouveau d'index à la clé étrangère
        if (Schema::hasIndex('live_badges', 'live_badges_receiver_fk_tmp')) {
            Schema::table('live_badges', fn (Blueprint $t) => $t->dropIndex('live_badges_receiver_fk_tmp'));
        }
    }

    public function down(): void
    {
        Schema::table('live_badges', function (Blueprint $table) {
            // MySQL/MariaDB utilisent l'index composite comme index de la clé étrangère : on en recrée un simple avant de le retirer
            if (in_array(DB::getDriverName(), ['mysql', 'mariadb'], true) && ! Schema::hasIndex('live_badges', 'live_badges_receiver_fk_tmp')) {
                $table->index('receiver_id', 'live_badges_receiver_fk_tmp');
            }
            $table->dropIndex(['live_id', 'sender_id']);
            $table->dropIndex(['receiver_id', 'sender_id']);
            $table->dropColumn(['quantity', 'battle_id']);
        });
        Schema::dropIfExists('live_battles');
        Schema::dropIfExists('live_restrictions');
        Schema::dropIfExists('live_moderators');
        Schema::table('lives', function (Blueprint $table) {
            $table->dropColumn(['gifts_total', 'goal_label', 'goal_amount', 'pinned_message_id', 'slow_mode_seconds']);
        });
    }
};
