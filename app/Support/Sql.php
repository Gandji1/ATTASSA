<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * Petits écarts de dialecte entre PostgreSQL (la base de production, Neon) et
 * MySQL/MariaDB (installation locale type XAMPP).
 *
 * Le reste du code passe par Eloquent, qui s'en charge ; seules les quelques
 * requêtes écrites à la main pour le classement du fil ont besoin de ceci.
 */
class Sql
{
    /** Le moteur en service est-il PostgreSQL ? */
    public static function isPostgres(?string $connection = null): bool
    {
        return DB::connection($connection)->getDriverName() === 'pgsql';
    }

    /**
     * Âge en heures, en nombre décimal, d'une colonne de date.
     * PostgreSQL ne connaît pas TIMESTAMPDIFF, MySQL ne connaît pas EXTRACT(EPOCH …).
     */
    public static function ageHours(string $expression, ?string $connection = null): string
    {
        return self::isPostgres($connection)
            ? "(EXTRACT(EPOCH FROM (NOW() - {$expression})) / 3600.0)"
            : "(TIMESTAMPDIFF(SECOND, {$expression}, NOW()) / 3600.0)";
    }

    /**
     * Compte des lignes qui remplissent une condition.
     * Remplace « COUNT(*) FILTER (WHERE …) », propre à PostgreSQL.
     */
    public static function countIf(string $condition): string
    {
        return "SUM(CASE WHEN {$condition} THEN 1 ELSE 0 END)";
    }

    /**
     * Force un calcul en virgule flottante : « x * 1.0 » est compris partout,
     * contrairement à la conversion « x::float » de PostgreSQL.
     */
    public static function asFloat(string $expression): string
    {
        return "({$expression} * 1.0)";
    }
}
