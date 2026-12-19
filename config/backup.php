<?php

return [
    // Sauvegarde nocturne de la base (db:backup). Actif par défaut en production.
    'enabled' => filter_var(env('BACKUP_ENABLED', env('APP_ENV') === 'production'), FILTER_VALIDATE_BOOLEAN),
    'keep'    => (int) env('BACKUP_KEEP', 14),
    // Neon : hôte DIRECT (sans « -pooler »), utilisé par pg_dump et par les migrations.
    'db_host' => env('DB_MIGRATION_HOST'),
];
