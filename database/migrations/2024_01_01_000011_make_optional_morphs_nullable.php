<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Certaines relations polymorphes sont facultatives :
 *  - une transaction de portefeuille (recharge, envoi) n'est pas toujours
 *    rattachée à un objet (campagne, badge de live...) ;
 *  - un pourboire peut être envoyé à un membre sans cibler une publication.
 * MySQL non strict acceptait silencieusement l'absence de valeur ;
 * PostgreSQL (et MySQL strict) la refusent : les colonnes doivent être nullables.
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('wallet_transactions', function (Blueprint $table) {
            $table->string('transactionable_type')->nullable()->change();
            $table->unsignedBigInteger('transactionable_id')->nullable()->change();
        });

        Schema::table('tips', function (Blueprint $table) {
            $table->string('tippable_type')->nullable()->change();
            $table->unsignedBigInteger('tippable_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        // Retour en arrière volontairement sans effet : rendre les colonnes
        // obligatoires échouerait sur les transactions déjà enregistrées.
    }
};
