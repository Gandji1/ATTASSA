<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Compte & authentification : appareils de confiance (jeton haché + expiration), anti-rejeu TOTP,
 * vœux d'anniversaire, sections de groupe rattachées aux publications, pixels publicitaires (événements).
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('trusted_devices', function (Blueprint $t) {
            $t->timestamp('expires_at')->nullable()->index();
        });
        // Les jetons déjà émis étaient stockés en clair : on ne conserve plus que leur empreinte SHA-256
        foreach (DB::table('trusted_devices')->get(['id', 'device_token']) as $row) {
            DB::table('trusted_devices')->where('id', $row->id)->update([
                'device_token' => hash('sha256', $row->device_token),
                'expires_at'   => now()->addDays(30),
            ]);
        }

        Schema::table('users', function (Blueprint $t) {
            $t->unsignedBigInteger('two_factor_last_step')->nullable();
        });

        // Sondages : les votes n'étaient reliés qu'à l'option (le code lit/écrit poll_id) → colonne ajoutée et reprise des votes existants
        Schema::table('poll_votes', function (Blueprint $t) {
            $t->foreignId('poll_id')->nullable()->constrained('polls')->cascadeOnDelete();
        });
        DB::statement('UPDATE poll_votes SET poll_id = (SELECT poll_options.poll_id FROM poll_options WHERE poll_options.id = poll_votes.poll_option_id)');
        Schema::table('poll_votes', fn (Blueprint $t) => $t->index(['poll_id', 'user_id'], 'poll_votes_poll_user_idx'));

        Schema::create('birthday_wishes', function (Blueprint $t) {
            $t->id();
            $t->foreignId('sender_id')->constrained('users')->cascadeOnDelete();
            $t->foreignId('recipient_id')->constrained('users')->cascadeOnDelete();
            $t->unsignedSmallInteger('year');
            $t->string('message', 500);
            $t->string('channel', 10)->default('message');   // message | wall
            $t->timestamps();
            $t->unique(['sender_id', 'recipient_id', 'year']);
            $t->index(['recipient_id', 'year']);
        });

        Schema::table('posts', function (Blueprint $t) {
            $t->foreignId('group_section_id')->nullable()->constrained('group_sections')->nullOnDelete();
            $t->index(['postable_type', 'postable_id', 'group_section_id'], 'posts_group_section_idx');
        });

        Schema::create('ad_pixel_events', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ad_pixel_id')->constrained()->cascadeOnDelete();
            $t->string('event', 40);                                  // PageView, Purchase, Lead…
            $t->string('url', 500)->nullable();
            $t->decimal('value', 12, 2)->nullable();
            $t->string('currency', 3)->nullable();
            $t->string('visitor_hash', 64);                           // empreinte du visiteur (aucune donnée brute)
            $t->foreignId('ad_id')->nullable()->constrained('ads')->nullOnDelete();   // pub d'origine (clic)
            $t->timestamp('created_at')->useCurrent();
            $t->index(['ad_pixel_id', 'event', 'created_at']);
            $t->index(['ad_id', 'event']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ad_pixel_events');
        Schema::table('posts', function (Blueprint $t) {
            $t->dropIndex('posts_group_section_idx');
            $t->dropConstrainedForeignId('group_section_id');
        });
        Schema::dropIfExists('birthday_wishes');
        Schema::table('poll_votes', function (Blueprint $t) {
            $t->dropIndex('poll_votes_poll_user_idx');
            $t->dropConstrainedForeignId('poll_id');
        });
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('two_factor_last_step'));
        Schema::table('trusted_devices', fn (Blueprint $t) => $t->dropColumn('expires_at'));
    }
};
