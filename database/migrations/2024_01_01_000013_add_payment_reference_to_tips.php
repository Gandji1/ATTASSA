<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** TipController enregistre la référence du paiement ; la colonne manquait. */
return new class extends Migration {
    public function up(): void
    {
        if (!Schema::hasColumn('tips', 'payment_reference')) {
            Schema::table('tips', function (Blueprint $table) {
                $table->string('payment_reference', 40)->nullable()->after('message');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('tips', 'payment_reference')) {
            Schema::table('tips', fn (Blueprint $t) => $t->dropColumn('payment_reference'));
        }
    }
};
