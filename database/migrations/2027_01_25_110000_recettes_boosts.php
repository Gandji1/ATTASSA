<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Les dépenses de boost et de publicité n'entraient pas dans les recettes de la plateforme :
 * l'administration ne voyait donc rien des frais de boostage. On note, sur chaque boost et chaque
 * campagne, ce qui a déjà été inscrit en recette, pour n'inscrire que la différence à chaque passage.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('post_boosts', 'revenue_booked')) {
            Schema::table('post_boosts', function (Blueprint $table) {
                $table->decimal('revenue_booked', 14, 4)->default(0)->after('spent');
            });
        }
        if (! Schema::hasColumn('ad_campaigns', 'revenue_booked')) {
            Schema::table('ad_campaigns', function (Blueprint $table) {
                $table->decimal('revenue_booked', 14, 4)->default(0)->after('total_spent');
            });
        }

        // Mise à l'heure de la mention « Sponsorisé » : vraie pour les publications dont un boost tourne
        $actifs = DB::table('post_boosts')->where('status', 'active')->pluck('post_id')->unique()->values();
        DB::table('posts')->where('is_sponsored', true)->whereNotIn('id', $actifs->all() ?: [0])->update(['is_sponsored' => false]);
        if ($actifs->isNotEmpty()) {
            DB::table('posts')->whereIn('id', $actifs)->update(['is_sponsored' => true]);
            $annonces = DB::table('post_boosts')->where('status', 'active')->whereNotNull('listing_id')->pluck('listing_id')->unique();
            if ($annonces->isNotEmpty()) {
                DB::table('marketplace_listings')->whereIn('id', $annonces)->update(['is_sponsored' => true]);
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('post_boosts', 'revenue_booked')) {
            Schema::table('post_boosts', fn (Blueprint $t) => $t->dropColumn('revenue_booked'));
        }
        if (Schema::hasColumn('ad_campaigns', 'revenue_booked')) {
            Schema::table('ad_campaigns', fn (Blueprint $t) => $t->dropColumn('revenue_booked'));
        }
    }
};
