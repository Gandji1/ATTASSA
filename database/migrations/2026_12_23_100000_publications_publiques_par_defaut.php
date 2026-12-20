<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Une publication est publique d'abord (comme sur TikTok) ; le membre peut ensuite la réserver à ses amis.
 * Le réglage « visibilité par défaut » passe donc à « public » pour les nouveaux comptes, et pour les comptes
 * qui avaient encore la valeur d'origine (« amis »).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE users ALTER COLUMN privacy_posts_default SET DEFAULT 'public'");
        DB::table('users')->where('privacy_posts_default', 'friends')->update(['privacy_posts_default' => 'public']);
    }

    public function down(): void
    {
        DB::statement("ALTER TABLE users ALTER COLUMN privacy_posts_default SET DEFAULT 'friends'");
    }
};
