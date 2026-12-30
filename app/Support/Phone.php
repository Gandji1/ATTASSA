<?php

namespace App\Support;

/**
 * Numéros de téléphone : identifiant de connexion des membres.
 *
 * Forme canonique enregistrée en base : « + » suivi de 8 à 15 chiffres (indicatif pays compris), sans espace.
 * Un numéro saisi sans indicatif (« 01 97 44 15 42 ») reçoit l'indicatif par défaut du site (config app.phone_country_code,
 * 229 = Bénin) ; un numéro commençant par « + » ou « 00 » est pris tel quel.
 */
class Phone
{
    /** Forme canonique, ou null si la saisie ne ressemble pas à un numéro. $indicatif : celui du pays du membre. */
    public static function normalize(?string $raw, ?string $indicatif = null): ?string
    {
        $raw = trim((string) $raw);
        if ($raw === '') return null;
        if (preg_match('/[^0-9+\s().\-]/', $raw)) return null;

        $plus   = str_starts_with($raw, '+');
        $digits = preg_replace('/\D+/', '', $raw);
        if ($digits === '') return null;

        if (! $plus && str_starts_with($digits, '00')) {
            $plus   = true;
            $digits = substr($digits, 2);
        }

        if (! $plus) {
            $cc = $indicatif ?: (string) config('app.phone_country_code', '229');
            // Déjà écrit avec l'indicatif mais sans « + » (ex. 2290197441542)
            if ($cc !== '' && str_starts_with($digits, $cc) && strlen($digits) >= strlen($cc) + 8) {
                // laissé tel quel
            } else {
                $digits = $cc.(Pays::zeroRetire($cc) ? ltrim($digits, '0') : $digits);
            }
        }

        $len = strlen($digits);
        if ($len < 8 || $len > 15) return null;

        return '+'.$digits;
    }

    /**
     * Valeurs sous lesquelles un numéro peut être enregistré (forme canonique d'abord, puis la saisie brute :
     * les comptes plus anciens peuvent avoir un autre format). Sert aux recherches.
     *
     * @return list<string>
     */
    public static function candidates(?string $raw): array
    {
        $raw = trim((string) $raw);
        if ($raw === '') return [];
        $out = [];
        if ($n = self::normalize($raw)) $out[] = $n;
        $out[] = $raw;
        $out[] = preg_replace('/[\s().\-]+/', '', $raw);
        return array_values(array_unique(array_filter($out)));
    }
}
