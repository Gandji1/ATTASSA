<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Pages et groupes : motif et date de suspension (affichés à l'administration, communiqués au propriétaire). */
return new class extends Migration {
    public function up(): void
    {
        foreach (['pages', 'groups'] as $table) {
            Schema::table($table, function (Blueprint $t) {
                $t->string('suspension_reason', 255)->nullable();
                $t->timestamp('suspended_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        foreach (['pages', 'groups'] as $table) {
            Schema::table($table, fn (Blueprint $t) => $t->dropColumn(['suspension_reason', 'suspended_at']));
        }
    }
};
