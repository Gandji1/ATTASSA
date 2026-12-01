<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('posts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->morphs('postable'); // profile, page, group
            $table->text('content')->nullable();
            $table->enum('type', ['text','photo','video','link','poll','feeling','checkin','reel','story','shared','colored_bg','document'])->default('text');
            $table->enum('privacy', ['public','friends','only_me','custom','page_followers'])->default('friends');
            $table->json('privacy_custom')->nullable(); // friend list ids to include/exclude
            $table->string('background_color', 20)->nullable();
            $table->string('feeling')->nullable();
            $table->string('feeling_emoji', 20)->nullable();
            $table->string('activity')->nullable();
            $table->string('location_name')->nullable();
            $table->decimal('location_lat', 10, 7)->nullable();
            $table->decimal('location_lng', 10, 7)->nullable();
            $table->string('link_url')->nullable();
            $table->string('link_title')->nullable();
            $table->text('link_description')->nullable();
            $table->string('link_image')->nullable();
            $table->foreignId('shared_post_id')->nullable()->constrained('posts')->nullOnDelete();
            $table->string('shared_message')->nullable();
            $table->boolean('is_pinned')->default(false);
            $table->boolean('is_sponsored')->default(false);
            $table->boolean('comments_disabled')->default(false);
            $table->boolean('reactions_disabled')->default(false);
            $table->foreignId('tagged_with')->nullable()->constrained('users')->nullOnDelete(); // co-author
            $table->json('tagged_users')->nullable();
            $table->unsignedBigInteger('views_count')->default(0);
            $table->unsignedBigInteger('shares_count')->default(0);
            $table->timestamp('published_at')->nullable();
            $table->softDeletes();
            $table->timestamps();
            $table->index(['user_id', 'created_at']);
            $table->index(['postable_type', 'postable_id', 'created_at']);
            $table->index(['privacy', 'published_at']);
            $table->index('is_sponsored');
            $table->fullText('content');
        });

        // Médias attachés aux posts
        Schema::create('post_media', function (Blueprint $table) {
            $table->id();
            $table->foreignId('post_id')->constrained()->onDelete('cascade');
            $table->enum('type', ['image','video','audio','document','gif']);
            $table->string('path');
            $table->string('thumbnail')->nullable();
            $table->string('original_name')->nullable();
            $table->unsignedBigInteger('size')->nullable();
            $table->string('mime_type', 80)->nullable();
            $table->integer('duration')->nullable(); // secondes (vidéo/audio)
            $table->integer('width')->nullable();
            $table->integer('height')->nullable();
            $table->string('alt_text')->nullable();
            $table->integer('sort_order')->default(0);
            $table->timestamps();
            $table->index(['post_id', 'sort_order']);
        });

        // Réactions
        Schema::create('reactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->morphs('reactable'); // post, comment, message
            $table->enum('type', ['like','love','haha','wow','sad','angry','pray']);
            $table->timestamps();
            $table->unique(['user_id', 'reactable_type', 'reactable_id']);
            $table->index(['reactable_type', 'reactable_id', 'type']);
        });

        // Commentaires
        Schema::create('comments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('post_id')->constrained()->onDelete('cascade');
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->foreignId('parent_id')->nullable()->constrained('comments')->onDelete('cascade');
            $table->text('content')->nullable();
            $table->string('attachment')->nullable();
            $table->string('attachment_type', 20)->nullable();
            $table->string('gif_url')->nullable();
            $table->json('mentioned_users')->nullable();
            $table->boolean('is_pinned')->default(false);
            $table->unsignedInteger('replies_count')->default(0);
            $table->softDeletes();
            $table->timestamps();
            $table->index(['post_id', 'parent_id', 'created_at']);
            $table->index(['user_id', 'created_at']);
        });

        // Sondages
        Schema::create('polls', function (Blueprint $table) {
            $table->id();
            $table->foreignId('post_id')->constrained()->onDelete('cascade');
            $table->string('question');
            $table->boolean('multiple_choice')->default(false);
            $table->timestamp('ends_at')->nullable();
            $table->timestamps();
        });

        Schema::create('poll_options', function (Blueprint $table) {
            $table->id();
            $table->foreignId('poll_id')->constrained()->onDelete('cascade');
            $table->string('text');
            $table->unsignedInteger('votes_count')->default(0);
            $table->integer('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('poll_votes', function (Blueprint $table) {
            $table->id();
            $table->foreignId('poll_option_id')->constrained()->onDelete('cascade');
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->timestamps();
            $table->unique(['poll_option_id', 'user_id']);
        });

        // Hashtags
        Schema::create('hashtags', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->unsignedBigInteger('posts_count')->default(0);
            $table->timestamps();
        });

        Schema::create('hashtaggables', function (Blueprint $table) {
            $table->id();
            $table->foreignId('hashtag_id')->constrained()->onDelete('cascade');
            $table->morphs('hashtaggable');
            $table->timestamps();
            $table->unique(['hashtag_id', 'hashtaggable_type', 'hashtaggable_id']);
        });

        // Sauvegardes
        Schema::create('saved_posts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->foreignId('post_id')->constrained()->onDelete('cascade');
            $table->string('collection')->default('default');
            $table->timestamps();
            $table->unique(['user_id', 'post_id']);
        });

        // Signalements
        Schema::create('reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('reporter_id')->constrained('users')->onDelete('cascade');
            $table->morphs('reportable');
            $table->string('reason', 80);
            $table->text('description')->nullable();
            $table->enum('status', ['pending','reviewed','resolved','dismissed'])->default('pending');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('admin_note')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
            $table->index(['reportable_type', 'reportable_id']);
            $table->index(['status', 'created_at']);
        });

        // Masquer des publications
        Schema::create('hidden_posts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->foreignId('post_id')->constrained()->onDelete('cascade');
            $table->timestamps();
            $table->unique(['user_id', 'post_id']);
        });

        // Mute un utilisateur (sans le supprimer)
        Schema::create('muted_users', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->foreignId('muted_user_id')->constrained('users')->onDelete('cascade');
            $table->timestamps();
            $table->unique(['user_id', 'muted_user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('muted_users');
        Schema::dropIfExists('hidden_posts');
        Schema::dropIfExists('reports');
        Schema::dropIfExists('saved_posts');
        Schema::dropIfExists('hashtaggables');
        Schema::dropIfExists('hashtags');
        Schema::dropIfExists('poll_votes');
        Schema::dropIfExists('poll_options');
        Schema::dropIfExists('polls');
        Schema::dropIfExists('comments');
        Schema::dropIfExists('reactions');
        Schema::dropIfExists('post_media');
        Schema::dropIfExists('posts');
    }
};
