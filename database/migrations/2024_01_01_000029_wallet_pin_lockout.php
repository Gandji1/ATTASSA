<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Verrouillage du code PIN du portefeuille après des essais ratés : un PIN de 4 chiffres
 * ne résiste pas à un essai en masse sans compteur durable en base.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('wallets', function (Blueprint $table) {
            if (! Schema::hasColumn('wallets', 'pin_attempts')) {
                $table->unsignedSmallInteger('pin_attempts')->default(0);
            }
            if (! Schema::hasColumn('wallets', 'pin_locked_until')) {
                $table->timestamp('pin_locked_until')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('wallets', function (Blueprint $table) {
            foreach (['pin_attempts', 'pin_locked_until'] as $col) {
                if (Schema::hasColumn('wallets', $col)) $table->dropColumn($col);
            }
        });
    }
};
