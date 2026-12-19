<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Paiement sécurisé Attasa Pay : l'argent de l'acheteur reste en séquestre jusqu'à la confirmation de remise. */
return new class extends Migration {
    public function up(): void
    {
        Schema::create('marketplace_orders', function (Blueprint $t) {
            $t->id();
            $t->string('reference', 40)->unique();
            $t->foreignId('listing_id')->constrained('marketplace_listings')->cascadeOnDelete();
            $t->foreignId('buyer_id')->constrained('users')->cascadeOnDelete();
            $t->foreignId('seller_id')->constrained('users')->cascadeOnDelete();
            $t->decimal('amount', 14, 2);          // payé par l'acheteur
            $t->decimal('commission', 14, 2)->default(0);
            $t->decimal('seller_amount', 14, 2);   // reversé au vendeur à la libération
            $t->string('currency', 8)->default('XOF');
            $t->string('status', 16)->default('paid')->index(); // paid | delivered | disputed | released | refunded
            $t->string('closed_reason', 24)->nullable();        // buyer_confirmed | auto_release | admin_release | buyer_cancelled | seller_cancelled | undelivered | admin_refund
            $t->timestamp('paid_at')->nullable();
            $t->timestamp('delivered_at')->nullable();
            $t->timestamp('release_at')->nullable()->index();   // libération automatique (après remise déclarée)
            $t->timestamp('deliver_by')->nullable()->index();   // au-delà : remboursement automatique si rien n'a été remis
            $t->timestamp('released_at')->nullable();
            $t->timestamp('refunded_at')->nullable();
            $t->timestamp('seller_reminded_at')->nullable();
            $t->timestamp('disputed_at')->nullable();
            $t->text('dispute_reason')->nullable();
            $t->text('seller_reply')->nullable();
            $t->foreignId('resolved_by')->nullable()->constrained('users')->nullOnDelete();
            $t->text('admin_note')->nullable();
            $t->timestamps();
            $t->index(['listing_id', 'status']);
            $t->index(['buyer_id', 'status']);
            $t->index(['seller_id', 'status']);
        });
    }

    public function down(): void { Schema::dropIfExists('marketplace_orders'); }
};
