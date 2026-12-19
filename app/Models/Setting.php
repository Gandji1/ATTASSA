<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class Setting extends Model
{
    protected $fillable = ['key','value','type','group','label'];

    /** Toute écriture (admin, seeder, Setting::set) invalide le cache de la clé : un réglage modifié s'applique aussitôt. */
    protected static function booted(): void
    {
        static::saved(fn (self $s) => static::forgetCache($s->key));
        static::deleted(fn (self $s) => static::forgetCache($s->key));
    }

    public static function cacheKey(string $key): string { return "setting_{$key}"; }

    /**
     * Le cache n'est qu'une commodité : s'il est indisponible (Redis arrêté,
     * migration lancée avant le service), écrire un réglage doit quand même
     * fonctionner. Sans cette protection, une migration échouait et toute page
     * lisant un réglage renvoyait une erreur 500 dès que Redis clignait.
     */
    protected static function forgetCache(string $key): void
    {
        try {
            Cache::forget(static::cacheKey($key));
        } catch (\Throwable $e) {
            report($e);
        }
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        $lire = fn () => ($s = static::where('key', $key)->first(['value', 'type']))
            ? ['value' => $s->value, 'type' => $s->type]
            : ['missing' => true];

        try {
            // On met en cache la valeur brute (ou « absent »), pour ne pas interroger la base à chaque requête
            $row = Cache::remember(static::cacheKey($key), 3600, $lire);
        } catch (\Throwable $e) {
            report($e);
            $row = $lire(); // cache indisponible : lecture directe en base
        }
        if (isset($row['missing'])) return $default;
        $value = $row['value'];
        return match ($row['type']) {
            'boolean'       => filter_var($value, FILTER_VALIDATE_BOOLEAN),
            'integer'       => (int) $value,
            'json', 'array' => json_decode((string) $value, true),
            default         => $value,
        };
    }

    /** Interrupteur booléen : « 1 », « true », « on » → vrai ; absent → $default. */
    public static function enabled(string $key, bool $default = true): bool
    {
        return (bool) static::get($key, $default);
    }

    public static function set(string $key, mixed $value): void
    {
        if (is_array($value) || is_object($value)) $value = json_encode($value);
        static::updateOrCreate(['key' => $key], ['value' => $value]);
    }
}
