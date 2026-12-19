<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Registre des commissions de la plateforme : à chaque paiement entre membres (cadeau de live, pourboire, étoiles,
 * abonnement de page…), la part retenue par Attasa est inscrite ici dans la même transaction que le débit.
 * Sans ce registre, la commission disparaissait du portefeuille de l'acheteur sans laisser de trace comptable.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('platform_revenues', function (Blueprint $table) {
            $table->id();
            $table->string('source', 40);                        // cadeau_live, pourboire, etoiles, abonnement_page…
            $table->string('reference', 60)->nullable();         // référence commune au débit et au crédit du portefeuille
            $table->foreignId('payer_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('payee_id')->nullable()->constrained('users')->nullOnDelete();
            $table->decimal('gross', 14, 2);                     // montant débité chez l'acheteur
            $table->decimal('payee_amount', 14, 2);              // part créditée au bénéficiaire
            $table->decimal('commission', 14, 2);                // part gardée par la plateforme
            $table->string('currency', 3)->default('XOF');
            $table->timestamps();
            $table->index(['source', 'created_at']);
            $table->index('created_at');
            $table->index('reference');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('platform_revenues');
    }
};
