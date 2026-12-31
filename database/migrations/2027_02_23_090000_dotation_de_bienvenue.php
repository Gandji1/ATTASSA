<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Dotation de bienvenue : une somme offerte à l'inscription, dépensable en cadeaux et services Attasa mais non retirable
 * tant que son détenteur n'a pas atteint les seuils créateur. Le solde du portefeuille reste le total ; « dotation_balance »
 * en isole la part offerte, et « dotation_amount » la garde sur chaque mouvement (un remboursement la remet à sa place).
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('wallets', function (Blueprint $t) {
            $t->decimal('dotation_balance', 12, 2)->default(0);
        });
        Schema::table('wallet_transactions', function (Blueprint $t) {
            $t->decimal('dotation_amount', 12, 2)->default(0);
        });
        Schema::create('welcome_bonuses', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $t->decimal('amount', 12, 2);
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('welcome_bonuses');
        Schema::table('wallet_transactions', fn (Blueprint $t) => $t->dropColumn('dotation_amount'));
        Schema::table('wallets', fn (Blueprint $t) => $t->dropColumn('dotation_balance'));
    }
};
