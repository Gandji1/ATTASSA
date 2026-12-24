<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Boost : on peut recharger un boost en cours (le budget et la durée s'ajoutent à ce qui reste),
 * et l'annonceur choisit un objectif et le nombre de personnes qu'il veut toucher, comme sur Facebook.
 * Ajouts seulement : aucune colonne existante n'est touchée, l'application installée continue de fonctionner.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('post_boosts', function (Blueprint $table) {
            if (! Schema::hasColumn('post_boosts', 'topups_count')) {
                $table->unsignedSmallInteger('topups_count')->default(0)->after('auto_approved');
            }
            if (! Schema::hasColumn('post_boosts', 'objective')) {
                $table->string('objective', 20)->nullable()->after('audience');
            }
            if (! Schema::hasColumn('post_boosts', 'reach_goal')) {
                $table->unsignedInteger('reach_goal')->nullable()->after('objective');
            }
        });

        Schema::table('posts', function (Blueprint $table) {
            if (! Schema::hasColumn('posts', 'category')) {
                $table->string('category', 30)->nullable()->index()->after('type');
            }
        });
    }

    public function down(): void
    {
        // Rien : on ne retire pas une colonne qui peut déjà porter des données en production.
    }
};
