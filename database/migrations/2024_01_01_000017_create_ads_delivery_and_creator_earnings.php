<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // ── Publicités : budget prépayé retenu sur le portefeuille, dépense suivie au dixième de XOF ──
        Schema::table('ad_campaigns', function (Blueprint $table) {
            $table->decimal('total_spent', 14, 4)->default(0)->change();
            $table->decimal('budget_held', 12, 2)->default(0)->after('total_budget');
            $table->timestamp('refunded_at')->nullable();
        });

        // Le statut d'un boost doit pouvoir être « rejected » / « cancelled » : on quitte l'ENUM.
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE post_boosts DROP CONSTRAINT IF EXISTS post_boosts_status_check');
        }
        Schema::table('post_boosts', function (Blueprint $table) {
            $table->string('status', 20)->default('pending_review')->change();
            $table->decimal('spent', 14, 4)->default(0)->after('budget');
            $table->decimal('budget_held', 12, 2)->default(0)->after('spent');
            $table->unsignedBigInteger('clicks')->default(0);
            $table->text('rejection_reason')->nullable();
            $table->timestamp('refunded_at')->nullable();
        });

        // Un événement (impression ou clic) n'est facturé qu'une fois par membre, par jour et par annonce.
        Schema::create('ad_events', function (Blueprint $table) {
            $table->id();
            $table->string('subject_key', 40);               // « ad:12 » ou « boost:5 »
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->string('type', 12);                       // impression | click
            $table->date('event_date');
            $table->decimal('cost', 10, 4)->default(0);
            $table->timestamps();
            $table->unique(['subject_key', 'user_id', 'type', 'event_date'], 'ad_events_dedup');
        });

        Schema::create('ad_daily_stats', function (Blueprint $table) {
            $table->id();
            $table->string('subject_key', 40);
            $table->foreignId('campaign_id')->nullable()->constrained('ad_campaigns')->onDelete('cascade');
            $table->foreignId('boost_id')->nullable()->constrained('post_boosts')->onDelete('cascade');
            $table->date('stat_date');
            $table->unsignedBigInteger('impressions')->default(0);
            $table->unsignedBigInteger('clicks')->default(0);
            $table->decimal('spent', 12, 4)->default(0);
            $table->timestamps();
            $table->unique(['subject_key', 'stat_date']);
            $table->index(['campaign_id', 'stat_date']);
            $table->index(['boost_id', 'stat_date']);
        });

        // ── Vues comptées une seule fois par membre, par contenu et par jour (anti-gonflage des gains) ──
        Schema::create('content_views', function (Blueprint $table) {
            $table->id();
            $table->string('viewable_type', 40);
            $table->unsignedBigInteger('viewable_id');
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->date('view_date');
            $table->unique(['viewable_type', 'viewable_id', 'user_id', 'view_date'], 'content_views_dedup');
        });

        // ── Gains créateurs ──
        Schema::table('creator_programs', function (Blueprint $table) {
            $table->unsignedBigInteger('reel_views_paid')->default(0);
            $table->unsignedBigInteger('watch_views_paid')->default(0);
        });

        Schema::create('creator_earnings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->onDelete('cascade');
            $table->string('source', 10);                     // reels | watch
            $table->date('accrued_on');
            $table->unsignedBigInteger('views');
            $table->decimal('rate_per_1000', 10, 2);
            $table->decimal('amount', 12, 2);
            $table->timestamps();
            $table->unique(['user_id', 'source', 'accrued_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('creator_earnings');
        Schema::table('creator_programs', fn (Blueprint $t) => $t->dropColumn(['reel_views_paid', 'watch_views_paid']));
        Schema::dropIfExists('content_views');
        Schema::dropIfExists('ad_daily_stats');
        Schema::dropIfExists('ad_events');
        Schema::table('post_boosts', fn (Blueprint $t) => $t->dropColumn(['spent', 'budget_held', 'clicks', 'rejection_reason', 'refunded_at']));
        Schema::table('ad_campaigns', fn (Blueprint $t) => $t->dropColumn(['budget_held', 'refunded_at']));
    }
};
