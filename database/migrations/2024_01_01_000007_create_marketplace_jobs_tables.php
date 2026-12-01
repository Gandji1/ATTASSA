<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // MARKETPLACE
        Schema::create('marketplace_listings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->string('title');
            $table->text('description')->nullable();
            $table->string('category', 80);
            $table->decimal('price', 12, 2);
            $table->string('currency', 5)->default('XOF');
            $table->boolean('price_negotiable')->default(false);
            $table->enum('condition', ['new','like_new','good','fair','poor'])->nullable();
            $table->string('location_name')->nullable();
            $table->decimal('location_lat', 10, 7)->nullable();
            $table->decimal('location_lng', 10, 7)->nullable();
            $table->enum('status', ['active','sold','reserved','archived'])->default('active');
            $table->boolean('is_sponsored')->default(false);
            $table->unsignedBigInteger('views_count')->default(0);
            $table->unsignedBigInteger('saves_count')->default(0);
            $table->foreignId('group_id')->nullable()->constrained()->nullOnDelete(); // groupe buy/sell
            $table->softDeletes();
            $table->timestamps();
            $table->index(['category', 'status', 'created_at']);
            $table->index(['user_id', 'status']);
            $table->fullText(['title', 'description']);
        });

        Schema::create('marketplace_images', function (Blueprint $table) {
            $table->id();
            $table->foreignId('listing_id')->constrained('marketplace_listings')->onDelete('cascade');
            $table->string('path');
            $table->integer('sort_order')->default(0);
            $table->timestamps();
        });

        Schema::create('marketplace_saves', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->foreignId('listing_id')->constrained('marketplace_listings')->onDelete('cascade');
            $table->timestamps();
            $table->unique(['user_id', 'listing_id']);
        });

        Schema::create('marketplace_offers', function (Blueprint $table) {
            $table->id();
            $table->foreignId('listing_id')->constrained('marketplace_listings')->onDelete('cascade');
            $table->foreignId('buyer_id')->constrained('users')->onDelete('cascade');
            $table->decimal('amount', 12, 2);
            $table->enum('status', ['pending','accepted','declined','countered'])->default('pending');
            $table->text('message')->nullable();
            $table->foreignId('conversation_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });

        // OFFRES D'EMPLOI
        Schema::create('jobs_postings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('page_id')->constrained()->onDelete('cascade');
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->string('title');
            $table->text('description');
            $table->string('category', 80)->nullable();
            $table->string('location')->nullable();
            $table->boolean('is_remote')->default(false);
            $table->enum('type', ['full_time','part_time','contract','freelance','internship','volunteer']);
            $table->decimal('salary_min', 12, 2)->nullable();
            $table->decimal('salary_max', 12, 2)->nullable();
            $table->string('salary_currency', 5)->default('XOF');
            $table->string('salary_period', 20)->default('month');
            $table->json('requirements')->nullable();
            $table->json('benefits')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->unsignedInteger('applications_count')->default(0);
            $table->boolean('is_active')->default(true);
            $table->softDeletes();
            $table->timestamps();
            $table->index(['page_id', 'is_active']);
            $table->fullText(['title', 'description']);
        });

        Schema::create('job_applications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_id')->constrained('jobs_postings')->onDelete('cascade');
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->text('cover_letter')->nullable();
            $table->string('cv_path')->nullable();
            $table->json('answers')->nullable();
            $table->enum('status', ['applied','viewed','shortlisted','interview','rejected','hired'])->default('applied');
            $table->timestamps();
            $table->unique(['job_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('job_applications');
        Schema::dropIfExists('jobs_postings');
        Schema::dropIfExists('marketplace_offers');
        Schema::dropIfExists('marketplace_saves');
        Schema::dropIfExists('marketplace_images');
        Schema::dropIfExists('marketplace_listings');
    }
};
