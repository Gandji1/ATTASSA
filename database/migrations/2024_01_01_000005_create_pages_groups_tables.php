<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // PAGES
        Schema::create('pages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade'); // créateur
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('category', 80);
            $table->text('description')->nullable();
            $table->string('avatar')->nullable();
            $table->string('cover_photo')->nullable();
            $table->string('email')->nullable();
            $table->string('phone', 20)->nullable();
            $table->string('website')->nullable();
            $table->string('address')->nullable();
            $table->decimal('lat', 10, 7)->nullable();
            $table->decimal('lng', 10, 7)->nullable();
            $table->json('hours')->nullable(); // horaires
            $table->string('price_range', 10)->nullable();
            $table->string('action_button', 30)->nullable(); // call, book, buy...
            $table->string('action_button_url')->nullable();
            $table->boolean('is_verified')->default(false);
            $table->boolean('is_published')->default(true);
            $table->boolean('is_banned')->default(false);
            $table->unsignedBigInteger('followers_count')->default(0);
            $table->unsignedBigInteger('likes_count')->default(0);
            $table->decimal('rating', 3, 2)->default(0);
            $table->unsignedInteger('reviews_count')->default(0);
            $table->json('tabs')->nullable(); // onglets actifs
            $table->foreignId('inbox_conversation_id')->nullable()->constrained('conversations')->nullOnDelete();
            $table->softDeletes();
            $table->timestamps();
            $table->index(['category', 'is_published']);
            $table->fullText(['name', 'description']);
        });

        Schema::create('page_admins', function (Blueprint $table) {
            $table->id();
            $table->foreignId('page_id')->constrained()->onDelete('cascade');
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->enum('role', ['admin','editor','moderator','advertiser','analyst']);
            $table->timestamps();
            $table->unique(['page_id', 'user_id']);
        });

        Schema::create('page_followers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('page_id')->constrained()->onDelete('cascade');
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->boolean('notifications_on')->default(true);
            $table->timestamps();
            $table->unique(['page_id', 'user_id']);
            $table->index('page_id');
        });

        Schema::create('page_reviews', function (Blueprint $table) {
            $table->id();
            $table->foreignId('page_id')->constrained()->onDelete('cascade');
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->unsignedTinyInteger('rating');
            $table->text('comment')->nullable();
            $table->timestamps();
            $table->unique(['page_id', 'user_id']);
        });

        Schema::create('page_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('page_id')->constrained()->onDelete('cascade');
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->string('plan', 30);
            $table->decimal('price', 10, 2);
            $table->string('currency', 5)->default('XOF');
            $table->enum('status', ['active','cancelled','expired']);
            $table->timestamp('expires_at');
            $table->timestamps();
            $table->unique(['page_id', 'user_id']);
        });

        // GROUPES
        Schema::create('groups', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade'); // créateur
            $table->string('name');
            $table->string('slug')->unique();
            $table->enum('privacy', ['public','private','secret'])->default('public');
            $table->text('description')->nullable();
            $table->string('avatar')->nullable();
            $table->string('cover_photo')->nullable();
            $table->string('category', 80)->nullable();
            $table->string('location')->nullable();
            $table->json('rules')->nullable();
            $table->json('questions')->nullable(); // questions d'adhésion
            $table->enum('approval', ['auto','manual'])->default('auto');
            $table->boolean('is_active')->default(true);
            $table->boolean('is_banned')->default(false);
            $table->unsignedBigInteger('members_count')->default(0);
            $table->unsignedBigInteger('posts_count')->default(0);
            $table->foreignId('linked_page_id')->nullable()->constrained('pages')->nullOnDelete();
            $table->softDeletes();
            $table->timestamps();
            $table->index(['privacy', 'is_active']);
            $table->fullText(['name', 'description']);
        });

        Schema::create('group_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('group_id')->constrained()->onDelete('cascade');
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->enum('role', ['admin','moderator','member'])->default('member');
            $table->enum('status', ['pending','approved','declined','banned'])->default('pending');
            $table->json('question_answers')->nullable();
            $table->foreignId('invited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->json('badges')->nullable();
            $table->timestamps();
            $table->unique(['group_id', 'user_id']);
            $table->index(['group_id', 'status']);
            $table->index(['user_id', 'status']);
        });

        Schema::create('group_sections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('group_id')->constrained()->onDelete('cascade');
            $table->string('name');
            $table->text('description')->nullable();
            $table->integer('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('group_announcements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('group_id')->constrained()->onDelete('cascade');
            $table->foreignId('post_id')->constrained()->onDelete('cascade');
            $table->foreignId('pinned_by')->constrained('users')->onDelete('cascade');
            $table->timestamps();
            $table->unique(['group_id', 'post_id']);
        });

        Schema::create('group_bans', function (Blueprint $table) {
            $table->id();
            $table->foreignId('group_id')->constrained()->onDelete('cascade');
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->foreignId('banned_by')->constrained('users')->onDelete('cascade');
            $table->string('reason')->nullable();
            $table->timestamp('banned_until')->nullable();
            $table->timestamps();
            $table->unique(['group_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('group_bans');
        Schema::dropIfExists('group_announcements');
        Schema::dropIfExists('group_sections');
        Schema::dropIfExists('group_members');
        Schema::dropIfExists('groups');
        Schema::dropIfExists('page_subscriptions');
        Schema::dropIfExists('page_reviews');
        Schema::dropIfExists('page_followers');
        Schema::dropIfExists('page_admins');
        Schema::dropIfExists('pages');
    }
};
