<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('events', function (Blueprint $table) {
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason', 300)->nullable();
            $table->index(['user_id', 'starts_at']);
        });

        // Billets payés via le portefeuille : séquestre jusqu'au début de l'événement (remboursable avant)
        Schema::table('event_guests', function (Blueprint $table) {
            $table->decimal('ticket_amount', 10, 2)->nullable();
            $table->timestamp('ticket_settled_at')->nullable();
            $table->timestamp('ticket_refunded_at')->nullable();
            $table->index('user_id');
        });
    }

    public function down(): void
    {
        Schema::table('event_guests', function (Blueprint $t) {
            $t->dropIndex(['user_id']);
            $t->dropColumn(['ticket_amount', 'ticket_settled_at', 'ticket_refunded_at']);
        });
        Schema::table('events', function (Blueprint $t) {
            $t->dropIndex(['user_id', 'starts_at']);
            $t->dropColumn(['cancelled_at', 'cancel_reason']);
        });
    }
};
