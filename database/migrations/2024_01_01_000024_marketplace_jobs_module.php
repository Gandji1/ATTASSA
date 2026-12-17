<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Marketplace (offres, vente) et Emplois (suivi des candidatures) : colonnes et index manquants. */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('marketplace_listings', function (Blueprint $t) {
            if (!Schema::hasColumn('marketplace_listings', 'sold_at')) $t->timestamp('sold_at')->nullable();
            if (!Schema::hasColumn('marketplace_listings', 'sold_to_id')) $t->foreignId('sold_to_id')->nullable()->constrained('users')->nullOnDelete();
            $t->index(['status', 'created_at'], 'ml_status_created_idx');
            $t->index('group_id', 'ml_group_idx');
        });

        Schema::table('marketplace_offers', function (Blueprint $t) {
            if (!Schema::hasColumn('marketplace_offers', 'counter_amount')) $t->decimal('counter_amount', 12, 2)->nullable();
            if (!Schema::hasColumn('marketplace_offers', 'response_message')) $t->text('response_message')->nullable();
            if (!Schema::hasColumn('marketplace_offers', 'responded_at')) $t->timestamp('responded_at')->nullable();
            $t->index(['listing_id', 'status'], 'mo_listing_status_idx');
            $t->index(['buyer_id', 'status'], 'mo_buyer_status_idx');
        });

        Schema::table('jobs_postings', function (Blueprint $t) {
            $t->index(['is_active', 'expires_at'], 'jp_active_exp_idx');
            $t->index('user_id', 'jp_user_idx');
        });

        Schema::table('job_applications', function (Blueprint $t) {
            if (!Schema::hasColumn('job_applications', 'recruiter_note')) $t->text('recruiter_note')->nullable();
            if (!Schema::hasColumn('job_applications', 'status_changed_at')) $t->timestamp('status_changed_at')->nullable();
            $t->index(['job_id', 'status'], 'ja_job_status_idx');
        });
    }

    public function down(): void
    {
        Schema::table('job_applications', function (Blueprint $t) {
            $t->dropIndex('ja_job_status_idx');
            $t->dropColumn(['recruiter_note', 'status_changed_at']);
        });
        Schema::table('jobs_postings', function (Blueprint $t) {
            $t->dropIndex('jp_active_exp_idx');
            $t->dropIndex('jp_user_idx');
        });
        Schema::table('marketplace_offers', function (Blueprint $t) {
            $t->dropIndex('mo_listing_status_idx');
            $t->dropIndex('mo_buyer_status_idx');
            $t->dropColumn(['counter_amount', 'response_message', 'responded_at']);
        });
        Schema::table('marketplace_listings', function (Blueprint $t) {
            $t->dropIndex('ml_status_created_idx');
            $t->dropIndex('ml_group_idx');
            $t->dropConstrainedForeignId('sold_to_id');
            $t->dropColumn('sold_at');
        });
    }
};
