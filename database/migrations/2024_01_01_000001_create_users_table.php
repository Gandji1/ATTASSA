<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('first_name');
            $table->string('last_name');
            $table->string('username')->unique()->nullable();
            $table->string('email')->unique()->nullable();
            $table->string('phone', 20)->unique()->nullable();
            $table->timestamp('email_verified_at')->nullable();
            $table->timestamp('phone_verified_at')->nullable();
            $table->string('password')->nullable();
            $table->string('avatar')->nullable();
            $table->string('cover_photo')->nullable();
            $table->text('bio')->nullable();
            $table->string('gender', 20)->nullable();
            $table->date('birth_date')->nullable();
            $table->string('relationship_status', 30)->nullable();
            $table->string('website')->nullable();
            $table->string('current_city')->nullable();
            $table->string('hometown')->nullable();
            $table->string('language', 10)->default('fr');
            $table->enum('theme', ['orange', 'blue'])->default('orange');
            $table->string('profile_frame')->nullable();
            $table->boolean('is_verified')->default(false);
            $table->boolean('is_active')->default(true);
            $table->boolean('is_banned')->default(false);
            $table->string('ban_reason')->nullable();
            $table->timestamp('banned_until')->nullable();
            $table->string('account_type', 20)->default('personal');
            $table->string('two_factor_secret')->nullable();
            $table->text('two_factor_recovery_codes')->nullable();
            $table->timestamp('two_factor_confirmed_at')->nullable();
            $table->enum('privacy_profile', ['public','friends','only_me'])->default('public');
            $table->enum('privacy_friends', ['public','friends','only_me'])->default('public');
            $table->enum('privacy_posts_default', ['public','friends','only_me'])->default('friends');
            $table->enum('privacy_search_email', ['everyone','friends','only_me'])->default('friends');
            $table->enum('privacy_search_phone', ['everyone','friends','only_me'])->default('friends');
            $table->enum('who_can_add_friends', ['everyone','friends_of_friends'])->default('everyone');
            $table->boolean('show_online_status')->default(true);
            $table->timestamp('last_seen_at')->nullable();
            $table->string('remember_token', 100)->nullable();
            $table->softDeletes();
            $table->timestamps();
            $table->index(['email', 'phone', 'username']);
            $table->index(['is_active', 'is_banned']);
            $table->fullText(['first_name', 'last_name', 'username', 'bio']);
        });

        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->constrained()->onDelete('cascade');
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sessions');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('users');
    }
};
