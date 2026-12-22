<?php

namespace App\Services\Payments;

/** Pays d'un numéro de téléphone international (zone UEMOA/CEMAC prise en charge par les prestataires). */
final class PhoneCountry
{
    /** indicatif → pays (ISO 3166-1 alpha-2) */
    public const DIAL = [
        '229' => 'BJ', '228' => 'TG', '225' => 'CI', '221' => 'SN', '223' => 'ML', '226' => 'BF',
        '227' => 'NE', '224' => 'GN', '237' => 'CM', '241' => 'GA', '242' => 'CG', '243' => 'CD',
    ];

    public const NAMES = [
        'BJ' => 'Bénin', 'TG' => 'Togo', 'CI' => "Côte d'Ivoire", 'SN' => 'Sénégal', 'ML' => 'Mali', 'BF' => 'Burkina Faso',
        'NE' => 'Niger', 'GN' => 'Guinée', 'CM' => 'Cameroun', 'GA' => 'Gabon', 'CG' => 'Congo', 'CD' => 'RD Congo',
    ];

    /** « +2290197441542 » → ['iso' => 'BJ', 'dial' => '229', 'local' => '0197441542'] ; null si le pays n'est pas pris en charge. */
    public static function split(?string $phone): ?array
    {
        $digits = preg_replace('/\D+/', '', (string) $phone);
        if ($digits === '' || strlen($digits) < 8) return null;
        foreach (array_keys(self::DIAL) as $dial) {
            if (str_starts_with($digits, $dial) && strlen($digits) - strlen($dial) >= 8) {
                return ['iso' => self::DIAL[$dial], 'dial' => $dial, 'local' => substr($digits, strlen($dial))];
            }
        }

        return null;
    }

    public static function iso(?string $phone): ?string
    {
        return self::split($phone)['iso'] ?? null;
    }
}
