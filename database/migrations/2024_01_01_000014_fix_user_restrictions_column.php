<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Le modèle UserRestriction, le contrôleur et la sauvegarde SQL utilisent
 * « restricted_id » ; la migration d'origine créait « restricted_user_id ».
 * Les routes /users/{id}/restrict échouaient donc sur toute base migrée.
 */
return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasColumn('user_restrictions', 'restricted_user_id')
            && !Schema::hasColumn('user_restrictions', 'restricted_id')) {
            Schema::table('user_restrictions', function (Blueprint $table) {
                $table->renameColumn('restricted_user_id', 'restricted_id');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('user_restrictions', 'restricted_id')) {
            Schema::table('user_restrictions', function (Blueprint $table) {
                $table->renameColumn('restricted_id', 'restricted_user_id');
            });
        }
    }
};
