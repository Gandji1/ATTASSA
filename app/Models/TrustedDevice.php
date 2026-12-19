<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** Appareil dispensé de 2FA : seule l'empreinte SHA-256 du jeton est stockée (le jeton en clair vit dans le cookie). */
class TrustedDevice extends Model
{
    public const COOKIE = 'trusted_device';
    public const DAYS   = 30;

    protected $fillable = ['user_id', 'device_token', 'device_name', 'ip_address', 'user_agent', 'last_used_at', 'expires_at'];
    protected $casts    = ['last_used_at' => 'datetime', 'expires_at' => 'datetime'];

    public function user() { return $this->belongsTo(User::class); }

    public static function hashOf(string $plain): string { return hash('sha256', $plain); }

    /** Crée un appareil de confiance pour $user et retourne le jeton en clair à poser dans le cookie. */
    public static function issue(User $user, string $userAgent, ?string $ip): string
    {
        // Un utilisateur garde au plus 10 appareils de confiance : les plus anciens sont retirés
        $keep = $user->trustedDevices()->orderByDesc('last_used_at')->orderByDesc('id')->limit(9)->pluck('id');
        $user->trustedDevices()->whereNotIn('id', $keep)->delete();

        $plain = Str::random(64);
        $user->trustedDevices()->create([
            'device_token' => static::hashOf($plain),
            'device_name'  => Str::limit(static::describeAgent($userAgent), 120, ''),
            'user_agent'   => Str::limit($userAgent, 250, ''),
            'ip_address'   => $ip,
            'last_used_at' => now(),
            'expires_at'   => now()->addDays(static::DAYS),
        ]);
        return $plain;
    }

    /** L'appareil présentant ce jeton est-il encore de confiance pour $user ? (met à jour l'usage). */
    public static function recognises(User $user, ?string $plain): bool
    {
        if (! $plain || strlen($plain) !== 64) return false;
        $device = $user->trustedDevices()->where('device_token', static::hashOf($plain))->first();
        if (! $device) return false;
        if ($device->expires_at && $device->expires_at->isPast()) {
            $device->delete();
            return false;
        }
        $device->forceFill(['last_used_at' => now()])->save();
        return true;
    }

    public static function describeAgent(string $ua): string
    {
        $os = match (true) {
            str_contains($ua, 'Windows') => 'Windows', str_contains($ua, 'Android') => 'Android',
            str_contains($ua, 'iPhone'), str_contains($ua, 'iPad') => 'iOS', str_contains($ua, 'Mac OS') => 'macOS',
            str_contains($ua, 'Linux') => 'Linux', default => 'Appareil inconnu',
        };
        $browser = match (true) {
            str_contains($ua, 'Edg/') => 'Edge', str_contains($ua, 'OPR/'), str_contains($ua, 'Opera') => 'Opera',
            str_contains($ua, 'Firefox') => 'Firefox', str_contains($ua, 'Chrome') => 'Chrome',
            str_contains($ua, 'Safari') => 'Safari', default => 'Navigateur',
        };
        return "$browser · $os";
    }
}
