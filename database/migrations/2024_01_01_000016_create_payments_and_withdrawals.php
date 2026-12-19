<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Paiements réels passant par un prestataire (CinetPay) : une ligne par tentative de recharge.
        Schema::create('payment_transactions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('provider', 20);
            $table->string('purpose', 30)->default('wallet_topup');
            $table->string('reference', 64)->unique();          // identifiant envoyé au prestataire
            $table->decimal('amount', 12, 2);
            $table->string('currency', 5)->default('XOF');
            $table->string('status', 20)->default('pending');   // pending | succeeded | failed
            $table->string('provider_status', 40)->nullable();
            $table->string('provider_method', 40)->nullable();  // ex. OM, MOMO, WAVE, CARD
            $table->text('payment_url')->nullable();
            $table->json('provider_data')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('credited_at')->nullable();       // non nul = portefeuille déjà crédité (idempotence)
            $table->timestamps();
            $table->index(['user_id', 'status']);
        });

        // Demandes de retrait : le montant est débité tout de suite, l'administrateur envoie l'argent puis valide.
        Schema::create('withdrawal_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('payment_method_id')->nullable()->constrained()->nullOnDelete();
            $table->string('reference', 64)->unique();
            $table->decimal('amount', 12, 2);                   // débité du portefeuille
            $table->decimal('fee', 12, 2)->default(0);
            $table->decimal('net_amount', 12, 2);               // à envoyer au membre
            $table->string('currency', 5)->default('XOF');
            $table->json('destination');                        // copie du moyen de paiement au moment de la demande
            $table->string('status', 20)->default('pending');   // pending | paid | rejected
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('payout_reference', 100)->nullable();
            $table->text('rejection_reason')->nullable();
            $table->timestamps();
            $table->index(['status', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('withdrawal_requests');
        Schema::dropIfExists('payment_transactions');
    }
};
