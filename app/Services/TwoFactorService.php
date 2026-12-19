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
     * Vérifie un code TOTP ou un code de secours.
     * $consume = true : le code est « brûlé » (un code de secours disparaît ; un pas TOTP déjà accepté
     * ne peut pas être rejoué). Pour la simple confirmation d'activation, on passe false.
     */
    public function verify(User $user, string $code, bool $consume = true): bool
    {
        $code = trim($code);

        // Code de secours (insensible à la casse, avec ou sans tiret)
        $recoveryCodes = $user->two_factor_recovery_codes ?? [];
        $normalized    = strtoupper(str_replace([' ', '-'], '', $code));
        if (strlen($normalized) === 8) {
            foreach ($recoveryCodes as $stored) {
                if (hash_equals(strtoupper(str_replace('-', '', $stored)), $normalized)) {
                    if ($consume) {
                        $user->forceFill(['two_factor_recovery_codes' => array_values(array_diff($recoveryCodes, [$stored]))])->save();
                    }
                    return true;
                }
            }
        }

        // TOTP (RFC 6238), fenêtre ±1 pas de 30 s
        if (! $user->two_factor_secret || ! preg_match('/^\d{6}$/', $code)) return false;
        try {
            $secret = decrypt($user->two_factor_secret);
        } catch (\Exception $e) {
            return false;
        }

        $step = (int) floor(time() / 30);
        foreach ([-1, 0, 1] as $offset) {
            $candidate = $step + $offset;
            if (hash_equals($this->computeTotp($secret, $candidate), $code)) {
                // Anti-rejeu : un pas déjà utilisé (ou plus ancien) n'est plus accepté
                if ($consume) {
                    if ($user->two_factor_last_step !== null && $candidate <= (int) $user->two_factor_last_step) return false;
                    $user->forceFill(['two_factor_last_step' => $candidate])->save();
                }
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

    /** QR code (SVG, en data-URI) de l'URI otpauth:// à scanner avec l'application d'authentification. */
    public function qrDataUri(string $otpauthUri): string
    {
        $renderer = new \BaconQrCode\Renderer\ImageRenderer(
            new \BaconQrCode\Renderer\RendererStyle\RendererStyle(220, 2),
            new \BaconQrCode\Renderer\Image\SvgImageBackEnd()
        );
        $svg = (new \BaconQrCode\Writer($renderer))->writeString($otpauthUri);
        return 'data:image/svg+xml;base64,'.base64_encode($svg);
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
