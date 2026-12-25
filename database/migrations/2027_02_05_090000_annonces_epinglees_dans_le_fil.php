<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Une annonce de la plateforme peut désormais porter des photos et des vidéos, et paraître comme
 * PREMIÈRE PUBLICATION du fil (épinglée par la plateforme) pendant toute la période programmée,
 * au lieu de rester en bandeau. Migration additive : rien n'est modifié ni supprimé.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('system_announcements') && ! Schema::hasColumn('system_announcements', 'pin_in_feed')) {
            Schema::table('system_announcements', function (Blueprint $table) {
                $table->boolean('pin_in_feed')->default(false)->after('is_active');
            });
        }
    }

    /** Rien à défaire : une ancienne version de l'application ignore simplement cette colonne. */
    public function down(): void {}
};
