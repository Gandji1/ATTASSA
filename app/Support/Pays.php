<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Pays des membres : choisi à l'inscription, il donne aussi l'indicatif ajouté au numéro tapé sans « + ».
 * Les noms viennent de l'extension intl (dans la langue de l'interface).
 */
final class Pays
{
    /** ISO 3166-1 alpha-2 => indicatif téléphonique */
    public const INDICATIFS = [
        'DZ' => '213', 'AO' => '244', 'BJ' => '229', 'BW' => '267', 'BF' => '226', 'BI' => '257', 'CM' => '237', 'CV' => '238',
        'CF' => '236', 'TD' => '235', 'KM' => '269', 'CG' => '242', 'CD' => '243', 'CI' => '225', 'DJ' => '253', 'EG' => '20',
        'GQ' => '240', 'ER' => '291', 'SZ' => '268', 'ET' => '251', 'GA' => '241', 'GM' => '220', 'GH' => '233', 'GN' => '224',
        'GW' => '245', 'KE' => '254', 'LS' => '266', 'LR' => '231', 'LY' => '218', 'MG' => '261', 'MW' => '265', 'ML' => '223',
        'MR' => '222', 'MU' => '230', 'MA' => '212', 'MZ' => '258', 'NA' => '264', 'NE' => '227', 'NG' => '234', 'RW' => '250',
        'ST' => '239', 'SN' => '221', 'SC' => '248', 'SL' => '232', 'SO' => '252', 'ZA' => '27', 'SS' => '211', 'SD' => '249',
        'TZ' => '255', 'TG' => '228', 'TN' => '216', 'UG' => '256', 'ZM' => '260', 'ZW' => '263', 'RE' => '262', 'YT' => '262',
        'AL' => '355', 'AD' => '376', 'AT' => '43', 'BY' => '375', 'BE' => '32', 'BA' => '387', 'BG' => '359', 'HR' => '385',
        'CY' => '357', 'CZ' => '420', 'DK' => '45', 'EE' => '372', 'FI' => '358', 'FR' => '33', 'DE' => '49', 'GR' => '30',
        'HU' => '36', 'IS' => '354', 'IE' => '353', 'IT' => '39', 'LV' => '371', 'LI' => '423', 'LT' => '370', 'LU' => '352',
        'MT' => '356', 'MD' => '373', 'MC' => '377', 'ME' => '382', 'NL' => '31', 'MK' => '389', 'NO' => '47', 'PL' => '48',
        'PT' => '351', 'RO' => '40', 'RU' => '7', 'SM' => '378', 'RS' => '381', 'SK' => '421', 'SI' => '386', 'ES' => '34',
        'SE' => '46', 'CH' => '41', 'UA' => '380', 'GB' => '44', 'AG' => '1', 'AR' => '54', 'BS' => '1', 'BB' => '1',
        'BZ' => '501', 'BO' => '591', 'BR' => '55', 'CA' => '1', 'CL' => '56', 'CO' => '57', 'CR' => '506', 'CU' => '53',
        'DM' => '1', 'DO' => '1', 'EC' => '593', 'SV' => '503', 'GD' => '1', 'GT' => '502', 'GY' => '592', 'HT' => '509',
        'HN' => '504', 'JM' => '1', 'MX' => '52', 'NI' => '505', 'PA' => '507', 'PY' => '595', 'PE' => '51', 'KN' => '1',
        'LC' => '1', 'VC' => '1', 'SR' => '597', 'TT' => '1', 'US' => '1', 'UY' => '598', 'VE' => '58', 'GF' => '594',
        'GP' => '590', 'MQ' => '596', 'AF' => '93', 'AM' => '374', 'AZ' => '994', 'BH' => '973', 'BD' => '880', 'BT' => '975',
        'BN' => '673', 'KH' => '855', 'CN' => '86', 'GE' => '995', 'IN' => '91', 'ID' => '62', 'IR' => '98', 'IQ' => '964',
        'IL' => '972', 'JP' => '81', 'JO' => '962', 'KZ' => '7', 'KW' => '965', 'KG' => '996', 'LA' => '856', 'LB' => '961',
        'MY' => '60', 'MV' => '960', 'MN' => '976', 'MM' => '95', 'NP' => '977', 'KP' => '850', 'OM' => '968', 'PK' => '92',
        'PS' => '970', 'PH' => '63', 'QA' => '974', 'SA' => '966', 'SG' => '65', 'KR' => '82', 'LK' => '94', 'SY' => '963',
        'TW' => '886', 'TJ' => '992', 'TH' => '66', 'TL' => '670', 'TR' => '90', 'TM' => '993', 'AE' => '971', 'UZ' => '998',
        'VN' => '84', 'YE' => '967', 'HK' => '852', 'AU' => '61', 'NZ' => '64', 'FJ' => '679', 'PG' => '675', 'NC' => '687',
        'PF' => '689', 'VU' => '678', 'WS' => '685', 'SB' => '677', 'TO' => '676',
    ];

    /** Proposés en tête de liste */
    private const EN_TETE = ['BJ', 'TG', 'CI', 'SN', 'BF', 'ML', 'NE', 'GN', 'CM', 'GA', 'CG', 'CD', 'NG', 'GH'];

    /** Indicatifs des pays où le « 0 » initial d'un numéro national ne se compose pas depuis l'étranger. */
    private const SANS_ZERO = ['33', '44', '32', '41', '49', '31', '43', '353', '46', '234', '233', '254', '256', '255', '250', '27', '20', '213', '212', '243', '251', '260', '263', '90', '971', '966'];

    public static function existe(?string $iso): bool
    {
        return isset(self::INDICATIFS[(string) $iso]);
    }

    public static function indicatif(?string $iso): ?string
    {
        return self::INDICATIFS[(string) $iso] ?? null;
    }

    public static function zeroRetire(string $indicatif): bool
    {
        return in_array($indicatif, self::SANS_ZERO, true);
    }

    public static function nom(?string $iso, ?string $locale = null): ?string
    {
        if (! self::existe($iso)) return null;
        if (! class_exists(\Locale::class)) return $iso;

        return \Locale::getDisplayRegion('-'.$iso, $locale ?: app()->getLocale()) ?: $iso;
    }

    /** @return array<string,string> iso => nom : les pays d'Afrique de l'Ouest et centrale d'abord, puis le reste par ordre alphabétique */
    public static function liste(?string $locale = null): array
    {
        $locale = $locale ?: app()->getLocale();
        $autres = [];
        foreach (array_keys(self::INDICATIFS) as $iso) {
            if (! in_array($iso, self::EN_TETE, true)) $autres[$iso] = self::nom($iso, $locale);
        }
        uasort($autres, fn ($a, $b) => strcmp(Str::ascii($a), Str::ascii($b)));
        $tete = [];
        foreach (self::EN_TETE as $iso) $tete[$iso] = self::nom($iso, $locale);

        return $tete + $autres;
    }

    /** Pays d'un numéro international ; null si l'indicatif est partagé entre plusieurs pays (+1, +7) ou inconnu. */
    public static function depuisTelephone(?string $phone): ?string
    {
        if (! str_starts_with((string) $phone, '+')) return null;
        $chiffres = preg_replace('/\D+/', '', (string) $phone);
        $choix = null; $longueur = 0;
        foreach (self::INDICATIFS as $iso => $ind) {
            if (in_array($ind, ['1', '7'], true)) continue;
            if (strlen($ind) > $longueur && str_starts_with($chiffres, $ind)) { $choix = $iso; $longueur = strlen($ind); }
        }

        return $choix;
    }

    /**
     * Formes possibles d'un numéro tapé SANS indicatif, pour tous les pays : sert à retrouver à la connexion
     * le compte d'un membre qui n'est pas du pays par défaut.
     *
     * @return list<string>
     */
    public static function variantes(?string $saisie): array
    {
        $saisie = trim((string) $saisie);
        if (str_starts_with($saisie, '+') || str_starts_with($saisie, '00') || ! preg_match('/^[0-9\s().\-]{8,}$/', $saisie)) return [];
        $formes = [];
        foreach (array_unique(array_values(self::INDICATIFS)) as $ind) {
            if ($n = Phone::normalize($saisie, $ind)) $formes[$n] = true;
        }

        return array_map('strval', array_keys($formes));
    }
}
