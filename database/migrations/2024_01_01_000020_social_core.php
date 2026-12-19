<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Audience personnalisée des publications (listes d'amis incluses / exclues)
        Schema::create('post_audiences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('post_id')->constrained()->cascadeOnDelete();
            $table->foreignId('friend_list_id')->constrained()->cascadeOnDelete();
            $table->string('mode', 10); // include | exclude
            $table->timestamps();
            $table->unique(['post_id', 'friend_list_id', 'mode']);
        });

        Schema::table('posts', function (Blueprint $table) {
            $table->timestamp('edited_at')->nullable();
            $table->index(['user_id', 'published_at']);
            $table->index(['postable_type', 'postable_id', 'published_at']);
        });

        Schema::table('comments', function (Blueprint $table) {
            $table->timestamp('edited_at')->nullable();
        });

        Schema::table('friend_lists', function (Blueprint $table) {
            $table->unique(['user_id', 'name']);
        });

        // Jetons d'API Sanctum (garde « api » déclarée dans config/auth.php) : la table manquait,
        // ce qui faisait échouer toute action qui touche aux jetons d'un compte.
        if (! Schema::hasTable('personal_access_tokens')) {
            Schema::create('personal_access_tokens', function (Blueprint $table) {
                $table->id();
                $table->morphs('tokenable');
                $table->text('name');
                $table->string('token', 64)->unique();
                $table->text('abilities')->nullable();
                $table->timestamp('last_used_at')->nullable();
                $table->timestamp('expires_at')->nullable()->index();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::table('friend_lists', fn (Blueprint $t) => $t->dropUnique(['user_id', 'name']));
        Schema::table('comments', fn (Blueprint $t) => $t->dropColumn('edited_at'));
        Schema::table('posts', function (Blueprint $t) {
            $t->dropIndex(['postable_type', 'postable_id', 'published_at']);
            $t->dropIndex(['user_id', 'published_at']);
            $t->dropColumn('edited_at');
        });
        Schema::dropIfExists('post_audiences');
        Schema::dropIfExists('personal_access_tokens');
    }
};
