<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Modération : recours (table dédiée), traçabilité des sanctions, annonces masquables, journal d'audit indexé. */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('appeals', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('type', 30);                                   // ban | content_removal | account_restriction
            $t->foreignId('report_id')->nullable()->constrained('reports')->nullOnDelete();
            $t->text('reason');
            $t->text('evidence')->nullable();
            $t->string('status', 20)->default('pending');             // pending | accepted | rejected
            $t->text('admin_response')->nullable();
            $t->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $t->timestamp('reviewed_at')->nullable();
            $t->timestamps();
            $t->index(['status', 'created_at']);
            $t->index(['user_id', 'type', 'status']);
        });

        // Les recours déjà déposés (stockés autrefois dans le journal d'activité) passent dans la nouvelle table
        $legacy = DB::table('activity_logs')->where('action', 'appeal_submitted')->get();
        foreach ($legacy as $row) {
            $m = json_decode($row->metadata ?? '[]', true) ?: [];
            DB::table('appeals')->insert([
                'user_id' => $row->user_id, 'type' => $m['type'] ?? 'account_restriction', 'reason' => $m['reason'] ?? '',
                'evidence' => $m['evidence'] ?? null, 'status' => ($m['status'] ?? 'pending') === 'pending' ? 'pending' : 'rejected',
                'created_at' => $row->created_at, 'updated_at' => $row->updated_at,
            ]);
        }
        DB::table('activity_logs')->where('action', 'appeal_submitted')->delete();

        // Colonne des avertissements : le modèle utilise « details »
        if (Schema::hasColumn('user_warnings', 'description') && !Schema::hasColumn('user_warnings', 'details')) {
            Schema::table('user_warnings', fn (Blueprint $t) => $t->renameColumn('description', 'details'));
        }
        Schema::table('user_warnings', function (Blueprint $t) {
            if (!Schema::hasColumn('user_warnings', 'report_id')) $t->foreignId('report_id')->nullable()->constrained('reports')->nullOnDelete();
        });

        Schema::table('reports', function (Blueprint $t) {
            if (!Schema::hasColumn('reports', 'action_taken')) $t->string('action_taken', 20)->nullable();   // dismiss | warn | remove | suspend
            $t->index(['reportable_type', 'reportable_id', 'status'], 'reports_target_status_idx');
        });

        Schema::create('announcement_dismissals', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->foreignId('announcement_id')->constrained('system_announcements')->cascadeOnDelete();
            $t->timestamps();
            $t->unique(['user_id', 'announcement_id']);
        });

        Schema::table('activity_logs', fn (Blueprint $t) => $t->index(['action', 'created_at'], 'activity_action_idx'));
    }

    public function down(): void
    {
        Schema::table('activity_logs', fn (Blueprint $t) => $t->dropIndex('activity_action_idx'));
        Schema::dropIfExists('announcement_dismissals');
        Schema::table('reports', function (Blueprint $t) {
            $t->dropIndex('reports_target_status_idx');
            $t->dropColumn('action_taken');
        });
        Schema::table('user_warnings', fn (Blueprint $t) => $t->dropConstrainedForeignId('report_id'));
        Schema::dropIfExists('appeals');
    }
};
