<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Part réellement créditée au bénéficiaire pour chaque cadeau (le taux peut changer : on garde ce qui a été versé). */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('live_badges', function (Blueprint $table) {
            $table->decimal('creator_amount', 14, 2)->nullable()->after('amount');
        });
        // Cadeaux déjà envoyés : part versée = montant × part historique (80 % par défaut)
        DB::table('live_badges')->whereNull('creator_amount')->update(['creator_amount' => DB::raw('ROUND(amount * 0.80, 2)')]);
    }

    public function down(): void
    {
        Schema::table('live_badges', fn (Blueprint $table) => $table->dropColumn('creator_amount'));
    }
};
