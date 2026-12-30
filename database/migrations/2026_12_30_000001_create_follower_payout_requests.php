<?php

use App\Models\Setting;
use App\Services\FinanceRates;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Rémunération par abonné sur demande : les gains restent « virtuels » (hors portefeuille) jusqu'à ce que le créateur,
 * les deux seuils atteints, les demande et que l'administration les valide.
 * Applique aussi la décision du propriétaire : 2 XOF par abonné, à partir de 1000 abonnés et 4000 minutes éligibles
 * (toujours modifiable dans Administration → Finances).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('follower_payout_requests')) {
            Schema::create('follower_payout_requests', function (Blueprint $table) {
                $table->id();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->unsignedBigInteger('followers');         // abonnés payés par cette demande
                $table->unsignedBigInteger('followers_total');   // abonnés couverts une fois la demande validée
                $table->unsignedBigInteger('minutes');           // visionnage éligible au moment de la demande
                $table->decimal('rate', 10, 2);
                $table->decimal('amount', 12, 2);
                $table->string('status', 10)->default('pending'); // pending | approved | rejected
                $table->string('reason', 500)->nullable();
                $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('reviewed_at')->nullable();
                $table->timestamps();
                $table->index(['status', 'created_at']);
                $table->index(['user_id', 'status']);
            });
        }

        if (Schema::hasTable('settings')) {
            $row = Setting::firstOrNew(['key' => FinanceRates::KEY]);
            $saved = json_decode((string) $row->value, true) ?: [];
            $values = array_replace($saved, ['creator_rate_follower' => 2, 'creator_follower_min' => 1000, 'creator_watch_minutes' => 4000]);
            $row->fill(['value' => json_encode($values), 'type' => 'json', 'group' => 'finance', 'label' => 'Taux de commission et retraits'])->save();
        }
    }

    public function down(): void
    {
        // Additive : on ne supprime pas des demandes d'argent.
    }
};
