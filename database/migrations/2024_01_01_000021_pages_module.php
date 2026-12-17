<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        // Prix mensuel de l'abonnement payant (la migration « add_missing_columns » ne l'ajoute que si `rating` manque)
        if (! Schema::hasColumn('pages', 'subscription_price')) {
            Schema::table('pages', fn (Blueprint $t) => $t->decimal('subscription_price', 10, 2)->nullable());
        }

        // Abonnements payants : renouvellement automatique, annulation (l'accès dure jusqu'à l'échéance)
        Schema::table('page_subscriptions', function (Blueprint $table) {
            $table->boolean('auto_renew')->default(true);
            $table->unsignedInteger('renewed_count')->default(0);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->index(['status', 'expires_at']);
        });

        // Publications réservées aux abonnés payants d'une page
        Schema::table('posts', function (Blueprint $table) {
            $table->boolean('subscribers_only')->default(false);
        });

        Schema::table('page_reviews', function (Blueprint $table) {
            $table->index(['page_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::table('page_reviews', fn (Blueprint $t) => $t->dropIndex(['page_id', 'created_at']));
        Schema::table('posts', fn (Blueprint $t) => $t->dropColumn('subscribers_only'));
        Schema::table('page_subscriptions', function (Blueprint $t) {
            $t->dropIndex(['status', 'expires_at']);
            $t->dropColumn(['auto_renew', 'renewed_count', 'starts_at', 'cancelled_at']);
        });
    }
};
