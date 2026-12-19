<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Compte bancaire de réception d'un retrait (IBAN / RIB). La valeur est chiffrée par l'application
 * (cast « encrypted ») : la colonne contient donc un texte plus long que le numéro lui-même.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('payment_methods', 'account_number')) {
            Schema::table('payment_methods', function (Blueprint $table) {
                $table->text('account_number')->nullable()->after('phone');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('payment_methods', 'account_number')) {
            Schema::table('payment_methods', fn (Blueprint $table) => $table->dropColumn('account_number'));
        }
    }
};
