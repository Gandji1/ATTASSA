<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // NOTIFICATIONS
        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->json('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
            $table->index(['notifiable_type', 'notifiable_id', 'read_at']);
        });

        // PORTEFEUILLE (Attasa Pay)
        Schema::create('wallets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->decimal('balance', 14, 2)->default(0);
            $table->decimal('pending_balance', 14, 2)->default(0);
            $table->decimal('total_earned', 14, 2)->default(0);
            $table->decimal('total_withdrawn', 14, 2)->default(0);
            $table->string('currency', 5)->default('XOF');
            $table->string('pin_hash')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique('user_id');
        });

        Schema::create('wallet_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('wallet_id')->constrained()->onDelete('cascade');
            $table->enum('type', ['credit','debit']);
            $table->decimal('amount', 12, 2);
            $table->decimal('fee', 10, 2)->default(0);
            $table->decimal('balance_after', 12, 2);
            $table->string('currency', 5)->default('XOF');
            $table->string('description');
            $table->string('reference', 64)->unique();
            $table->enum('status', ['pending','completed','failed','cancelled'])->default('completed');
            $table->morphs('transactionable', 'wallet_tx_transactionable_index'); // ad_campaign, live_badge, etc.
            $table->json('metadata')->nullable();
            $table->timestamps();
            $table->index(['wallet_id', 'type', 'created_at']);
        });

        Schema::create('payment_methods', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->enum('type', ['card','mobile_money','paypal','bank']);
            $table->string('provider', 30)->nullable(); // stripe, orange_money, etc.
            $table->string('token')->nullable(); // provider token
            $table->string('last_four', 4)->nullable();
            $table->string('brand', 20)->nullable();
            $table->string('name')->nullable();
            $table->string('phone', 20)->nullable();
            $table->string('email')->nullable();
            $table->boolean('is_default')->default(false);
            $table->timestamps();
        });

        // PUBLICITÉS
        Schema::create('ad_accounts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->string('name');
            $table->string('currency', 5)->default('XOF');
            $table->decimal('spending_limit', 12, 2)->nullable();
            $table->decimal('total_spent', 14, 2)->default(0);
            $table->enum('status', ['active','disabled'])->default('active');
            $table->timestamps();
        });

        Schema::create('ad_campaigns', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ad_account_id')->constrained()->onDelete('cascade');
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->string('name');
            $table->enum('objective', ['awareness','reach','traffic','engagement','leads','app_installs','video_views','conversions','catalog_sales','store_traffic']);
            $table->decimal('daily_budget', 10, 2)->nullable();
            $table->decimal('total_budget', 10, 2)->nullable();
            $table->timestamp('starts_at');
            $table->timestamp('ends_at')->nullable();
            $table->enum('status', ['active','paused','completed','cancelled','pending_review','rejected'])->default('pending_review');
            $table->text('rejection_reason')->nullable();
            $table->decimal('total_spent', 12, 2)->default(0);
            $table->unsignedBigInteger('impressions')->default(0);
            $table->unsignedBigInteger('clicks')->default(0);
            $table->unsignedBigInteger('conversions')->default(0);
            $table->decimal('ctr', 8, 4)->default(0);
            $table->decimal('cpm', 10, 2)->default(0);
            $table->decimal('cpc', 10, 2)->default(0);
            $table->timestamps();
            $table->index(['status', 'starts_at']);
            $table->index('user_id');
        });

        Schema::create('ad_sets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campaign_id')->constrained('ad_campaigns')->onDelete('cascade');
            $table->string('name');
            $table->json('audience')->nullable(); // targeting JSON
            $table->json('placements')->nullable(); // feed, story, reel...
            $table->decimal('daily_budget', 10, 2)->nullable();
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->enum('status', ['active','paused'])->default('active');
            $table->enum('bid_strategy', ['lowest_cost','cost_cap','bid_cap'])->default('lowest_cost');
            $table->decimal('bid_amount', 10, 2)->nullable();
            $table->timestamps();
        });

        Schema::create('ads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ad_set_id')->constrained()->onDelete('cascade');
            $table->string('name');
            $table->enum('format', ['image','video','carousel','story','collection','reel']);
            $table->string('headline')->nullable();
            $table->text('body')->nullable();
            $table->string('cta_button', 40)->nullable();
            $table->string('destination_url')->nullable();
            $table->json('media')->nullable(); // paths to images/videos
            $table->enum('status', ['active','paused'])->default('active');
            $table->unsignedBigInteger('impressions')->default(0);
            $table->unsignedBigInteger('clicks')->default(0);
            $table->timestamps();
        });

        Schema::create('ad_pixels', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ad_account_id')->constrained()->onDelete('cascade');
            $table->string('name');
            $table->string('pixel_id', 40)->unique();
            $table->string('token', 128)->unique();
            $table->unsignedBigInteger('events_count')->default(0);
            $table->timestamp('last_event_at')->nullable();
            $table->timestamps();
        });

        // BOOST (boost rapide d'une publication)
        Schema::create('post_boosts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('post_id')->constrained()->onDelete('cascade');
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->foreignId('campaign_id')->nullable()->constrained('ad_campaigns')->nullOnDelete();
            $table->decimal('budget', 10, 2);
            $table->string('currency', 5)->default('XOF');
            $table->integer('duration_days');
            $table->json('audience')->nullable();
            $table->enum('status', ['active','paused','completed','pending_review'])->default('pending_review');
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->unsignedBigInteger('reach')->default(0);
            $table->unsignedBigInteger('impressions')->default(0);
            $table->timestamps();
        });

        // MONÉTISATION CRÉATEURS
        Schema::create('creator_programs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->enum('status', ['pending','active','suspended','rejected'])->default('pending');
            $table->json('eligibility_met')->nullable();
            $table->date('approved_at')->nullable();
            $table->decimal('total_earnings', 14, 2)->default(0);
            $table->timestamps();
            $table->unique('user_id');
        });

        Schema::create('live_badges', function (Blueprint $table) {
            $table->id();
            $table->foreignId('live_id')->constrained()->onDelete('cascade');
            $table->foreignId('sender_id')->constrained('users')->onDelete('cascade');
            $table->foreignId('receiver_id')->constrained('users')->onDelete('cascade');
            $table->string('badge_type', 30);
            $table->decimal('amount', 8, 2);
            $table->string('currency', 5)->default('XOF');
            $table->timestamps();
            $table->index(['live_id', 'created_at']);
        });

        Schema::create('tips', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sender_id')->constrained('users')->onDelete('cascade');
            $table->foreignId('receiver_id')->constrained('users')->onDelete('cascade');
            $table->morphs('tippable'); // post, live
            $table->decimal('amount', 10, 2);
            $table->string('currency', 5)->default('XOF');
            $table->string('message')->nullable();
            $table->timestamps();
        });

        Schema::create('stars', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sender_id')->constrained('users')->onDelete('cascade');
            $table->foreignId('receiver_id')->constrained('users')->onDelete('cascade');
            // Aligné sur le modèle Star et database/attasabook_backup.sql
            $table->nullableMorphs('starable'); // post, live, reel
            $table->unsignedInteger('amount');
            $table->decimal('price_per_star', 10, 2);
            $table->string('currency', 5)->default('XOF');
            $table->decimal('total_price', 10, 2);
            $table->string('payment_reference', 100)->nullable();
            $table->timestamps();
            $table->index(['receiver_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stars');
        Schema::dropIfExists('tips');
        Schema::dropIfExists('live_badges');
        Schema::dropIfExists('creator_programs');
        Schema::dropIfExists('post_boosts');
        Schema::dropIfExists('ad_pixels');
        Schema::dropIfExists('ads');
        Schema::dropIfExists('ad_sets');
        Schema::dropIfExists('ad_campaigns');
        Schema::dropIfExists('ad_accounts');
        Schema::dropIfExists('payment_methods');
        Schema::dropIfExists('wallet_transactions');
        Schema::dropIfExists('wallets');
        Schema::dropIfExists('notifications');
    }
};
