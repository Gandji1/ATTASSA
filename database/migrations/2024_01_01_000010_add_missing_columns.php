<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Colonne notification_preferences dans users
        if (!Schema::hasColumn('users', 'notification_preferences')) {
            Schema::table('users', function (Blueprint $table) {
                $table->json('notification_preferences')->nullable()->after('show_online_status');
            });
        }

        // Colonne is_active dans groups si manquante
        if (Schema::hasTable('groups') && !Schema::hasColumn('groups', 'is_active')) {
            Schema::table('groups', function (Blueprint $table) {
                $table->boolean('is_active')->default(true)->after('privacy');
            });
        }

        // Colonnes manquantes dans pages
        if (Schema::hasTable('pages')) {
            if (!Schema::hasColumn('pages', 'rating')) {
                Schema::table('pages', function (Blueprint $table) {
                    $table->decimal('rating', 3, 2)->default(0)->after('followers_count');
                    $table->unsignedInteger('reviews_count')->default(0)->after('rating');
                    $table->decimal('subscription_price', 10, 2)->nullable()->after('reviews_count');
                    $table->boolean('is_banned')->default(false)->after('is_published');
                });
            }
        }

        // Colonne duration dans post_media si manquante
        if (Schema::hasTable('post_media') && !Schema::hasColumn('post_media', 'thumbnail_url')) {
            Schema::table('post_media', function (Blueprint $table) {
                $table->string('thumbnail_url')->nullable()->after('thumbnail');
            });
        }

        // Colonne views_count dans posts si manquante
        if (Schema::hasTable('posts') && !Schema::hasColumn('posts', 'comments_count')) {
            Schema::table('posts', function (Blueprint $table) {
                $table->unsignedBigInteger('comments_count')->default(0)->after('views_count');
                $table->unsignedBigInteger('reactions_count')->default(0)->after('comments_count');
            });
        }

        // Table playlist_videos (pour WatchController)
        if (!Schema::hasTable('playlist_videos')) {
            Schema::create('playlist_videos', function (Blueprint $table) {
                $table->id();
                $table->foreignId('playlist_id')->constrained('video_playlists')->cascadeOnDelete();
                $table->foreignId('post_id')->constrained()->cascadeOnDelete();
                $table->unsignedSmallInteger('sort_order')->default(0);
                $table->timestamps();
                $table->unique(['playlist_id','post_id']);
            });
        }

        // Table video_playlists si manquante
        if (!Schema::hasTable('video_playlists')) {
            Schema::create('video_playlists', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->foreignId('page_id')->nullable()->constrained()->nullOnDelete();
                $table->string('title');
                $table->text('description')->nullable();
                $table->string('cover')->nullable();
                $table->enum('privacy', ['public','private'])->default('public');
                $table->unsignedInteger('videos_count')->default(0);
                $table->timestamps();
            });
        }

        // Table watch_histories si manquante
        if (!Schema::hasTable('watch_histories')) {
            Schema::create('watch_histories', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->foreignId('post_id')->constrained()->cascadeOnDelete();
                $table->unsignedInteger('watched_seconds')->default(0);
                $table->boolean('completed')->default(false);
                $table->timestamps();
                $table->unique(['user_id','post_id']);
            });
        }

        // Table saved_videos si manquante
        if (!Schema::hasTable('saved_videos')) {
            Schema::create('saved_videos', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->foreignId('post_id')->constrained()->cascadeOnDelete();
                $table->timestamps();
                $table->unique(['user_id','post_id']);
            });
        }

        // user_warnings si manquant
        if (!Schema::hasTable('user_warnings')) {
            Schema::create('user_warnings', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->foreignId('issued_by')->constrained('users')->cascadeOnDelete();
                $table->string('reason');
                $table->text('details')->nullable();
                $table->timestamps();
            });
        }

        // verification_requests si manquant
        if (!Schema::hasTable('verification_requests')) {
            Schema::create('verification_requests', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->string('document_type');
                $table->string('document_path');
                $table->enum('status',['pending','approved','rejected'])->default('pending');
                $table->text('admin_note')->nullable();
                $table->timestamp('reviewed_at')->nullable();
                $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('verification_requests');
        Schema::dropIfExists('user_warnings');
        Schema::dropIfExists('saved_videos');
        Schema::dropIfExists('watch_histories');
        Schema::dropIfExists('playlist_videos');
        Schema::dropIfExists('video_playlists');
    }
};
