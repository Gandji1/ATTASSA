<?php
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * PostgreSQL uniquement : index trigramme pour accélérer les recherches
 * ILIKE '%mot%' (utilisateurs, pages, groupes, hashtags, publications).
 * Sans effet sur MySQL. L'extension pg_trgm est disponible sur Neon.
 */
return new class extends Migration {
    private array $indexes = [
        'users_first_name_trgm'  => ['users', 'first_name'],
        'users_last_name_trgm'   => ['users', 'last_name'],
        'users_username_trgm'    => ['users', 'username'],
        'pages_name_trgm'        => ['pages', 'name'],
        'groups_name_trgm'       => ['groups', 'name'],
        'hashtags_name_trgm'     => ['hashtags', 'name'],
        'posts_content_trgm'     => ['posts', 'content'],
    ];

    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') return;
        DB::statement('CREATE EXTENSION IF NOT EXISTS pg_trgm');
        foreach ($this->indexes as $name => [$table, $column]) {
            DB::statement("CREATE INDEX IF NOT EXISTS {$name} ON {$table} USING gin ({$column} gin_trgm_ops)");
        }
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') return;
        foreach (array_keys($this->indexes) as $name) {
            DB::statement("DROP INDEX IF EXISTS {$name}");
        }
    }
};
