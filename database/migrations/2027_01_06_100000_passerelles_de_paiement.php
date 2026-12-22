<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Passerelles de paiement (FedaPay, CinetPay, KKiaPay, PayDunya…) gérées depuis l'administration :
 * une ligne par prestataire, identifiants chiffrés. Les paiements et retraits gardent la trace du prestataire utilisé.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_providers', function (Blueprint $table) {
            $table->id();
            $table->string('key', 20)->unique();                 // fedapay | cinetpay | kkiapay | paydunya
            $table->boolean('enabled')->default(false);
            $table->string('mode', 10)->default('live');         // sandbox | live
            $table->text('credentials')->nullable();             // JSON chiffré (clés API, secrets de webhook)
            $table->json('countries')->nullable();               // pays couverts (ISO2) ; vide = couverture par défaut du prestataire
            $table->boolean('topup_enabled')->default(true);     // recharges du portefeuille
            $table->boolean('payout_enabled')->default(true);    // retraits automatiques
            $table->unsignedSmallInteger('priority')->default(100); // plus petit = essayé en premier
            $table->timestamp('last_test_at')->nullable();
            $table->boolean('last_test_ok')->nullable();
            $table->string('last_test_message', 300)->nullable();
            $table->timestamps();
        });

        Schema::table('payment_transactions', function (Blueprint $table) {
            $table->string('provider_ref', 100)->nullable();     // identifiant de la transaction chez le prestataire
            $table->index(['provider', 'provider_ref']);
        });

        Schema::table('withdrawal_requests', function (Blueprint $table) {
            $table->string('payout_provider', 20)->nullable();   // prestataire qui a reçu l'ordre d'envoi
        });
    }

    public function down(): void
    {
        Schema::table('withdrawal_requests', fn (Blueprint $t) => $t->dropColumn('payout_provider'));
        Schema::table('payment_transactions', function (Blueprint $t) {
            $t->dropIndex(['provider', 'provider_ref']);
            $t->dropColumn('provider_ref');
        });
        Schema::dropIfExists('payment_providers');
    }
};
