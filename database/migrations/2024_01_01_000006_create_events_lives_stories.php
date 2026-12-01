<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // ÉVÉNEMENTS
        Schema::create('events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->morphs('eventable'); // profile, page, group
            $table->string('title');
            $table->string('slug')->unique();
            $table->text('description')->nullable();
            $table->string('cover_photo')->nullable();
            $table->enum('type', ['in_person','online'])->default('in_person');
            $table->enum('privacy', ['public','friends','private'])->default('public');
            $table->string('location_name')->nullable();
            $table->string('location_address')->nullable();
            $table->decimal('location_lat', 10, 7)->nullable();
            $table->decimal('location_lng', 10, 7)->nullable();
            $table->string('online_link')->nullable();
            $table->timestamp('starts_at');
            $table->timestamp('ends_at')->nullable();
            $table->string('timezone', 60)->default('UTC');
            $table->boolean('is_recurring')->default(false);
            $table->string('recurrence_rule')->nullable();
            $table->boolean('is_paid')->default(false);
            $table->decimal('ticket_price', 10, 2)->nullable();
            $table->string('ticket_currency', 5)->default('XOF');
            $table->unsignedInteger('ticket_quantity')->nullable();
            $table->string('ticket_url')->nullable();
            $table->unsignedBigInteger('going_count')->default(0);
            $table->unsignedBigInteger('interested_count')->default(0);
            $table->unsignedBigInteger('invited_count')->default(0);
            $table->boolean('is_cancelled')->default(false);
            $table->softDeletes();
            $table->timestamps();
            $table->index(['starts_at', 'privacy']);
            $table->index(['eventable_type', 'eventable_id']);
            $table->fullText(['title', 'description']);
        });

        Schema::create('event_guests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->onDelete('cascade');
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->enum('status', ['going','interested','not_going','invited'])->default('invited');
            $table->foreignId('invited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('ticket_paid')->default(false);
            $table->string('ticket_reference')->nullable();
            $table->timestamps();
            $table->unique(['event_id', 'user_id']);
            $table->index(['event_id', 'status']);
        });

        Schema::create('event_co_organizers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_id')->constrained()->onDelete('cascade');
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->timestamps();
            $table->unique(['event_id', 'user_id']);
        });

        // LIVES
        Schema::create('lives', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->morphs('liveable'); // profile, page, group
            $table->string('title')->nullable();
            $table->text('description')->nullable();
            $table->string('thumbnail')->nullable();
            $table->string('stream_key', 128)->unique();
            $table->string('stream_url')->nullable();
            $table->string('playback_url')->nullable();
            $table->enum('status', ['scheduled','live','ended','cancelled'])->default('scheduled');
            $table->enum('privacy', ['public','friends','only_me'])->default('public');
            $table->timestamp('scheduled_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->string('recording_path')->nullable();
            $table->unsignedBigInteger('peak_viewers')->default(0);
            $table->unsignedBigInteger('total_viewers')->default(0);
            $table->unsignedBigInteger('reactions_count')->default(0);
            $table->boolean('allow_comments')->default(true);
            $table->boolean('allow_reactions')->default(true);
            $table->boolean('is_multi')->default(false); // live entre amis
            $table->timestamps();
            $table->index(['status', 'started_at']);
            $table->index(['liveable_type', 'liveable_id']);
        });

        Schema::create('live_guests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('live_id')->constrained()->onDelete('cascade');
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->enum('status', ['invited','joined','declined','left'])->default('invited');
            $table->timestamp('joined_at')->nullable();
            $table->timestamps();
            $table->unique(['live_id', 'user_id']);
        });

        Schema::create('live_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('live_id')->constrained()->onDelete('cascade');
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->text('content');
            $table->boolean('is_pinned')->default(false);
            $table->boolean('is_highlighted')->default(false);
            $table->timestamps();
            $table->index(['live_id', 'created_at']);
        });

        Schema::create('live_viewers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('live_id')->constrained()->onDelete('cascade');
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->timestamp('joined_at')->useCurrent();
            $table->timestamp('left_at')->nullable();
            $table->timestamps();
            $table->index(['live_id', 'joined_at']);
        });

        // STORIES
        Schema::create('stories', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->morphs('storiable'); // profile, page
            $table->enum('type', ['photo','video','text'])->default('photo');
            $table->string('media_path')->nullable();
            $table->string('thumbnail')->nullable();
            $table->text('text_content')->nullable();
            $table->string('text_color', 10)->nullable();
            $table->string('background_color', 20)->nullable();
            $table->string('font_style', 30)->nullable();
            $table->json('stickers')->nullable();
            $table->json('mentions')->nullable();
            $table->json('links')->nullable();
            $table->string('music_name')->nullable();
            $table->string('music_artist')->nullable();
            $table->string('music_path')->nullable();
            $table->string('poll_question')->nullable();
            $table->json('poll_options')->nullable();
            $table->enum('privacy', ['public','friends','only_me','custom'])->default('friends');
            $table->json('privacy_custom')->nullable();
            $table->unsignedBigInteger('views_count')->default(0);
            $table->timestamp('expires_at');
            $table->softDeletes();
            $table->timestamps();
            $table->index(['user_id', 'expires_at']);
        });

        Schema::create('story_views', function (Blueprint $table) {
            $table->id();
            $table->foreignId('story_id')->constrained()->onDelete('cascade');
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->timestamp('viewed_at')->useCurrent();
            $table->unique(['story_id', 'user_id']);
        });

        Schema::create('story_replies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('story_id')->constrained()->onDelete('cascade');
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->foreignId('message_id')->constrained()->onDelete('cascade');
            $table->timestamps();
        });

        Schema::create('story_highlights', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->string('title');
            $table->string('cover_image')->nullable();
            $table->integer('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('story_highlight_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('highlight_id')->constrained('story_highlights')->onDelete('cascade');
            $table->foreignId('story_id')->constrained()->onDelete('cascade');
            $table->timestamps();
            $table->unique(['highlight_id', 'story_id']);
        });

        // REELS
        Schema::create('reels', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->foreignId('post_id')->constrained()->onDelete('cascade');
            $table->string('video_path');
            $table->string('thumbnail')->nullable();
            $table->integer('duration')->nullable();
            $table->string('audio_name')->nullable();
            $table->string('audio_artist')->nullable();
            $table->string('audio_path')->nullable();
            $table->foreignId('original_reel_id')->nullable()->constrained('reels')->nullOnDelete(); // remix
            $table->unsignedBigInteger('views_count')->default(0);
            $table->unsignedBigInteger('shares_count')->default(0);
            $table->timestamps();
            $table->index(['user_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reels');
        Schema::dropIfExists('story_highlight_items');
        Schema::dropIfExists('story_highlights');
        Schema::dropIfExists('story_replies');
        Schema::dropIfExists('story_views');
        Schema::dropIfExists('stories');
        Schema::dropIfExists('live_viewers');
        Schema::dropIfExists('live_messages');
        Schema::dropIfExists('live_guests');
        Schema::dropIfExists('lives');
        Schema::dropIfExists('event_co_organizers');
        Schema::dropIfExists('event_guests');
        Schema::dropIfExists('events');
    }
};
