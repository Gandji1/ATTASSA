<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * users.theme était un enum ('orange','blue') : tout autre thème (sombre, vert, violet…)
 * était refusé par la base, donc jamais mémorisé — le serveur renvoyait « orange » au
 * rechargement. La colonne devient un simple texte ; la liste des thèmes valides vit
 * dans config/themes.php.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'theme')) {
            return;
        }

        match (DB::getDriverName()) {
            'pgsql' => $this->pgsql(),
            'mysql', 'mariadb' => DB::statement("ALTER TABLE users MODIFY theme VARCHAR(40) NOT NULL DEFAULT 'orange'"),
            default => null, // SQLite : l'enum n'y est qu'un varchar sans contrainte bloquante en test
        };
    }

    private function pgsql(): void
    {
        DB::statement('ALTER TABLE users DROP CONSTRAINT IF EXISTS users_theme_check');
        DB::statement('ALTER TABLE users ALTER COLUMN theme TYPE VARCHAR(40)');
        DB::statement("ALTER TABLE users ALTER COLUMN theme SET DEFAULT 'orange'");
    }

    public function down(): void
    {
        // Volontairement vide : rétrécir la colonne perdrait les thèmes déjà choisis.
    }
};
