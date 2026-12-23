<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Les statistiques ne comptaient que les membres connectés : une publication vue par des gens
 * sans compte affichait zéro. On garde désormais aussi leurs affichages, repérés par une
 * empreinte d'appareil (adresse + navigateur, jamais l'adresse elle-même), une ligne par jour.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('post_impressions', 'visitor')) {
            return;
        }

        Schema::table('post_impressions', function (Blueprint $table) {
            $table->string('visitor', 64)->nullable()->after('user_id');
        });

        // user_id devient facultatif (un visiteur n'en a pas)
        match (DB::connection()->getDriverName()) {
            'pgsql'  => DB::statement('ALTER TABLE post_impressions ALTER COLUMN user_id DROP NOT NULL'),
            'mysql', 'mariadb' => DB::statement('ALTER TABLE post_impressions MODIFY user_id BIGINT UNSIGNED NULL'),
            default  => null,   // sqlite : la colonne accepte déjà NULL après recréation de table
        };

        Schema::table('post_impressions', function (Blueprint $table) {
            $table->unique(['post_id', 'visitor', 'day'], 'post_impressions_visiteur_jour');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('post_impressions', 'visitor')) {
            return;
        }
        Schema::table('post_impressions', function (Blueprint $table) {
            $table->dropUnique('post_impressions_visiteur_jour');
            $table->dropColumn('visitor');
        });
    }
};
