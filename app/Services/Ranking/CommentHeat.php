<?php
namespace App\Services\Ranking;

use Illuminate\Support\Str;

/**
 * « Chaleur » d'un commentaire, de 0 (neutre/bienveillant) à 1 (très vif) : critique dure, accusation, moquerie,
 * majuscules, points d'exclamation. Ce n'est pas une censure (le filtre de mots interdits s'en charge) : un commentaire
 * qui fait réagir est une information pour le classement, et il peut être mis en avant sous la publication.
 */
class CommentHeat
{
    /** Termes de désaccord ou de critique (comparés sans accents ni majuscules). */
    private const TERMS = [
        'nul', 'nulle', 'nuls', 'mauvais', 'mauvaise', 'pourri', 'horrible', 'ridicule', 'honte', 'honteux', 'degoutant', 'minable',
        'arnaque', 'arnaqueur', 'escroc', 'escroquerie', 'mensonge', 'menteur', 'menteuse', 'faux', 'fake', 'bidon', 'hypocrite',
        'n\'importe quoi', 'nimporte quoi', 'ca suffit', 'stop', 'dehors', 'jamais', 'pire', 'decu', 'deception', 'scandale', 'scandaleux',
        'inacceptable', 'abus', 'incompetent', 'corrompu', 'voleur', 'bete', 'idiot', 'stupide', 'debile', 'imbecile', 'tais-toi', 'ferme-la',
        'pas d\'accord', 'je ne suis pas d\'accord', 'faux', 'trompe', 'on vous a menti', 'a eviter', 'ne l\'achetez pas', 'boycott',
        'terrible', 'trash', 'bad', 'worst', 'scam', 'fraud', 'lie', 'liar', 'shame', 'stupid', 'trash', 'garbage', 'hate',
    ];

    /** Termes forts : une seule occurrence suffit à rendre le commentaire « vif ». */
    private const STRONG = ['honte', 'honteux', 'arnaque', 'arnaqueur', 'escroc', 'escroquerie', 'mensonge', 'menteur', 'menteuse', 'mentez', 'menti',
        'voleur', 'corrompu', 'scandale', 'scandaleux', 'degoutant', 'idiot', 'imbecile', 'debile', 'stupide', 'tais-toi', 'ferme-la', 'scam', 'fraud', 'liar'];

    public static function score(?string $text): float
    {
        $text = trim((string) $text);
        if ($text === '') return 0.0;
        $plain = Str::lower(Str::ascii($text));
        $hits = 0;
        foreach (self::TERMS as $t) {
            $needle = Str::lower(Str::ascii($t));
            if (preg_match('/(?<![a-z])'.preg_quote($needle, '/').'(?![a-z])/u', $plain)) $hits += in_array($needle, self::STRONG, true) ? 1.5 : 1;
        }
        $heat = min(0.8, 0.35 * $hits);
        if (preg_match('/[!?]{2,}/', $text)) $heat += 0.15;
        $letters = preg_replace('/[^A-Za-z]/', '', Str::ascii($text));
        if (strlen($letters) >= 8 && strlen(preg_replace('/[^A-Z]/', '', $letters)) / strlen($letters) > 0.6) $heat += 0.2;
        return round(min(1.0, $heat), 3);
    }
}
