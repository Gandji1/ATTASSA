<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Marketplace : une annonce n'arrive plus d'office dans le fil (seulement quand elle est boostée) et chaque annonce
 * a sa propre discussion acheteur ↔ vendeur (comme sur Facebook Marketplace).
 */
return new class extends Migration {
    public function up(): void
    {
        Schema::table('post_boosts', function (Blueprint $t) {
            $t->unsignedBigInteger('listing_id')->nullable()->after('post_id')->index();
        });
        Schema::table('conversations', function (Blueprint $t) {
            $t->unsignedBigInteger('listing_id')->nullable()->after('created_by')->index();
        });

        // Un boost déjà posé sur la carte d'une annonce garde son lien avec l'annonce.
        $cartes = DB::table('posts')->where('type', 'listing')->where('attachable_type', 'App\\Models\\MarketplaceListing')->get(['id', 'attachable_id']);
        foreach ($cartes as $c) {
            DB::table('post_boosts')->where('post_id', $c->id)->update(['listing_id' => $c->attachable_id]);
        }

        // Le fil est désencombré : les cartes d'annonces sans boost en cours sont retirées (les annonces restent sur Marketplace).
        DB::table('posts')->where('type', 'listing')->where('attachable_type', 'App\\Models\\MarketplaceListing')->whereNull('deleted_at')
            ->whereNotIn('id', DB::table('post_boosts')->whereIn('status', ['active', 'paused', 'pending_review'])->select('post_id'))
            ->update(['deleted_at' => now()]);
    }

    public function down(): void
    {
        Schema::table('conversations', fn (Blueprint $t) => $t->dropColumn('listing_id'));
        Schema::table('post_boosts', fn (Blueprint $t) => $t->dropColumn('listing_id'));
    }
};
