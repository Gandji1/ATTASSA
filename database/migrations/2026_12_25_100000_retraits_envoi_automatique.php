<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Retraits Mobile Money envoyés automatiquement : statut « processing », dernière erreur d'envoi, date de la tentative. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('withdrawal_requests', function (Blueprint $table) {
            $table->text('payout_error')->nullable();
            $table->timestamp('payout_attempted_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('withdrawal_requests', function (Blueprint $table) {
            $table->dropColumn(['payout_error', 'payout_attempted_at']);
        });
    }
};
