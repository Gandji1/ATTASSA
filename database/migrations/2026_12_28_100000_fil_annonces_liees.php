<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Les annonces Marketplace, offres d'emploi, avis de page et événements apparaissent dans le fil :
 * une publication « liée » (type listing|job|review|event) pointe vers l'objet d'origine.
 * La colonne `type` était une énumération : on l'élargit en simple texte pour accepter ces types.
 */
return new class extends Migration
{
    public function up(): void
    {
        match (DB::getDriverName()) {
            'pgsql' => $this->pgsql(),
            'mysql', 'mariadb' => DB::statement("ALTER TABLE posts MODIFY type VARCHAR(20) NOT NULL DEFAULT 'text'"),
            default => null,
        };

        Schema::table('posts', function (Blueprint $table) {
            $table->string('attachable_type', 60)->nullable()->after('shared_post_id');
            $table->unsignedBigInteger('attachable_id')->nullable()->after('attachable_type');
            $table->index(['attachable_type', 'attachable_id'], 'posts_attachable_idx');
        });
    }

    private function pgsql(): void
    {
        DB::statement('ALTER TABLE posts DROP CONSTRAINT IF EXISTS posts_type_check');
        DB::statement('ALTER TABLE posts ALTER COLUMN type TYPE VARCHAR(20)');
    }

    public function down(): void
    {
        Schema::table('posts', function (Blueprint $table) {
            $table->dropIndex('posts_attachable_idx');
            $table->dropColumn(['attachable_type', 'attachable_id']);
        });
    }
};
