<?php
namespace App\Services;

use App\Models\User;
use Illuminate\Support\Str;

class TwoFactorService
{
    /**
     * Génère un secret TOTP (Base32, 16 chars)
     */
    public function generateSecret(): string
    {
        $chars = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $secret = '';
        for ($i = 0; $i < 16; $i++) {
            $secret .= $chars[random_int(0, 31)];
        }
        return $secret;
    }

    /**
     * Vérifie un code TOTP ou code de récupération
     */
    public function verify(User $user, string $code): bool
    {
        // Code de récupération
        $recoveryCodes = $user->two_factor_recovery_codes ?? [];
        if (in_array($code, $recoveryCodes)) {
            $user->update([
                'two_factor_recovery_codes' => array_values(array_diff($recoveryCodes, [$code]))
            ]);
            return true;
        }

        // TOTP simple (time-based, fenêtre ±1)
        if (!$user->two_factor_secret) return false;

        try {
            $secret = decrypt($user->two_factor_secret);
        } catch (\Exception $e) {
            return false;
        }

        $timestamp = (int) floor(time() / 30);
        foreach ([-1, 0, 1] as $offset) {
            if ($this->computeTotp($secret, $timestamp + $offset) === $code) {
                return true;
            }
        }
        return false;
    }

    /**
     * URL QR code pour Google Authenticator
     */
    public function getQrUrl(User $user, string $secret): string
    {
        $issuer  = rawurlencode(config('app.name', 'Attasa Book'));
        $account = rawurlencode($user->email ?? $user->phone ?? 'user');
        return "otpauth://totp/{$issuer}:{$account}?secret={$secret}&issuer={$issuer}&algorithm=SHA1&digits=6&period=30";
    }

    /**
     * Génère des codes de récupération
     */
    public function generateRecoveryCodes(int $count = 8): array
    {
        return array_map(
            fn() => strtoupper(Str::random(4)).'-'.strtoupper(Str::random(4)),
            range(1, $count)
        );
    }

    /**
     * Calcul TOTP RFC 6238
     */
    private function computeTotp(string $secret, int $timestamp): string
    {
        $base32  = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';
        $secret  = strtoupper($secret);
        $binary  = '';
        $buf     = 0; $bufLen = 0;
        foreach (str_split($secret) as $c) {
            $pos = strpos($base32, $c);
            if ($pos === false) continue;
            $buf = ($buf << 5) | $pos;
            $bufLen += 5;
            if ($bufLen >= 8) { $binary .= chr(($buf >> ($bufLen - 8)) & 0xFF); $bufLen -= 8; }
        }
        $time = pack('N*', 0) . pack('N*', $timestamp);
        $hash = hash_hmac('sha1', $time, $binary, true);
        $offset = ord($hash[19]) & 0xF;
        $code = ((ord($hash[$offset]) & 0x7F) << 24)
              | ((ord($hash[$offset+1]) & 0xFF) << 16)
              | ((ord($hash[$offset+2]) & 0xFF) << 8)
              | (ord($hash[$offset+3]) & 0xFF);
        return str_pad((string)($code % 1000000), 6, '0', STR_PAD_LEFT);
    }
}
