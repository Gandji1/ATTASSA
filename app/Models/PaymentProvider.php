<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Réglages d'un prestataire de paiement. Les identifiants sont chiffrés en base (clé APP_KEY) et ne sont jamais
 * renvoyés à l'écran : seule une version masquée est affichée dans l'administration.
 * Sans ligne en base, CinetPay reste utilisable avec les variables d'environnement historiques (CINETPAY_*).
 */
class PaymentProvider extends Model
{
    protected $fillable = ['key', 'enabled', 'mode', 'credentials', 'countries', 'topup_enabled', 'payout_enabled', 'priority',
        'last_test_at', 'last_test_ok', 'last_test_message'];

    protected $hidden = ['credentials'];

    protected $casts = [
        'enabled' => 'boolean', 'topup_enabled' => 'boolean', 'payout_enabled' => 'boolean', 'last_test_ok' => 'boolean',
        'credentials' => 'encrypted:array', 'countries' => 'array', 'last_test_at' => 'datetime',
    ];

    /** Durée (secondes) pendant laquelle une lecture est gardée en mémoire : une lecture SQL par requête, et un travailleur de file d'attente voit un changement de l'administration en quelques secondes. */
    private const MEMO_TTL = 5;

    /** @var array<string, array{0: int, 1: ?self}> */
    private static array $memo = [];

    protected static function booted(): void
    {
        static::saved(fn () => self::flush());
        static::deleted(fn () => self::flush());
    }

    public static function flush(): void
    {
        self::$memo = [];
    }

    public static function row(string $key): ?self
    {
        $m = self::$memo[$key] ?? null;
        if (! $m || time() - $m[0] > self::MEMO_TTL) {
            $m = self::$memo[$key] = [time(), static::where('key', $key)->first()];
        }

        return $m[1];
    }

    /** Valeur d'un identifiant : base de données d'abord, sinon (CinetPay seulement) variables d'environnement. */
    public static function credential(string $key, string $field): ?string
    {
        $row = self::row($key);
        $v = $row ? ($row->credentials[$field] ?? null) : null;
        if (filled($v)) return (string) $v;

        return self::legacyValue($key, $field);
    }

    /** Valeur des variables d'environnement historiques (CinetPay seulement), ou null. */
    public static function legacyValue(string $key, string $field): ?string
    {
        $path = self::legacyPath($key, $field);

        return $path ? (config($path) ?: null) : null;
    }

    /** sandbox | live */
    public static function modeOf(string $key): string
    {
        return self::row($key)?->mode === 'sandbox' ? 'sandbox' : 'live';
    }

    /** Correspondance identifiant → variable de configuration historique (CinetPay avant l'administration des passerelles). */
    private static function legacyPath(string $key, string $field): ?string
    {
        return match ([$key, $field]) {
            ['cinetpay', 'api_key']           => 'services.cinetpay.api_key',
            ['cinetpay', 'site_id']           => 'services.cinetpay.site_id',
            ['cinetpay', 'secret_key']        => 'services.cinetpay.secret_key',
            ['cinetpay', 'transfer_password'] => 'services.cinetpay.transfer.password',
            default => null,
        };
    }
}
