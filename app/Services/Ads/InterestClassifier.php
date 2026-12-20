<?php

namespace App\Services\Ads;

use Illuminate\Support\Str;

/** Devine les centres d'intérêt d'un texte (publication) d'après la liste de mots-clés de config/targeting.php. */
class InterestClassifier
{
    /** @return list<string> au plus 3 intérêts, du plus au moins présent */
    public static function classify(?string $text): array
    {
        $t = ' '.Str::lower(trim((string) $text)).' ';
        if (trim($t) === '') return [];
        $hits = [];
        foreach ((array) config('targeting.interests') as $key => [$label, $words]) {
            $n = 0;
            foreach ($words as $w) {
                if (str_contains($t, $w)) $n++;
            }
            if ($n > 0) $hits[$key] = $n;
        }
        arsort($hits);
        return array_slice(array_keys($hits), 0, 3);
    }
}
