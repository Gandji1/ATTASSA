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
        static::saved(fn (self $s) => Cache::forget(static::cacheKey($s->key)));
        static::deleted(fn (self $s) => Cache::forget(static::cacheKey($s->key)));
    }

    public static function cacheKey(string $key): string { return "setting_{$key}"; }

    public static function get(string $key, mixed $default = null): mixed
    {
        // On met en cache la valeur brute (ou « absent »), pour ne pas interroger la base à chaque requête
        $row = Cache::remember(static::cacheKey($key), 3600, function () use ($key) {
            $s = static::where('key', $key)->first(['value', 'type']);
            return $s ? ['value' => $s->value, 'type' => $s->type] : ['missing' => true];
        });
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
