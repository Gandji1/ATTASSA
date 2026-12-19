<?php
namespace App\Services;

use App\Models\Setting;
use Illuminate\Validation\ValidationException;

/**
 * Filtre de mots interdits, réglé par l'administration (Paramètres → Modération) :
 *  - « mask »   : les mots interdits sont remplacés par des astérisques et le texte est publié ;
 *  - « reject » : le texte est refusé (erreur 422) avec un message clair ;
 *  - « off »    : aucun filtrage.
 * La détection porte sur des MOTS ENTIERS, sans tenir compte de la casse : « classe » n'est pas touché par « ass ».
 * Un mot écrit avec des chiffres ou des symboles à la place des lettres (« c0nnard ») n'est pas reconnu : ce filtre
 * complète la modération par signalement, il ne la remplace pas.
 */
class WordFilterService
{
    public const MODE_MASK = 'mask';
    public const MODE_REJECT = 'reject';
    public const MODE_OFF = 'off';
    public const MAX_WORDS = 500;

    public function mode(): string
    {
        $mode = (string) Setting::get('word_filter_mode', self::MODE_MASK);
        return in_array($mode, [self::MODE_MASK, self::MODE_REJECT, self::MODE_OFF], true) ? $mode : self::MODE_MASK;
    }

    /** Liste active (minuscules, sans doublon). */
    public function words(): array
    {
        $raw = Setting::get('banned_words', []);
        $list = is_array($raw) ? $raw : preg_split('/[\r\n,;]+/', (string) $raw);
        return self::normalise($list ?? []);
    }

    /** Nettoie une liste saisie : espaces, casse, doublons, mots vides et trop longs écartés. */
    public static function normalise(iterable $list): array
    {
        $out = [];
        foreach ($list as $w) {
            $w = mb_strtolower(trim((string) $w));
            if ($w !== '' && mb_strlen($w) <= 60) $out[$w] = true;
        }
        return array_slice(array_keys($out), 0, self::MAX_WORDS);
    }

    private function pattern(): ?string
    {
        $words = $this->words();
        if (! $words) return null;
        // Les plus longs d'abord, pour qu'une expression « mot mot » passe avant « mot ».
        usort($words, fn ($a, $b) => mb_strlen($b) <=> mb_strlen($a));
        return '/(?<![\p{L}\p{N}])(?:'.implode('|', array_map(fn ($w) => preg_quote($w, '/'), $words)).')(?![\p{L}\p{N}])/iu';
    }

    /** Mots interdits présents dans le texte. */
    public function matches(?string $text): array
    {
        if ($text === null || $text === '' || ! ($p = $this->pattern())) return [];
        preg_match_all($p, $text, $m);
        return array_values(array_unique(array_map('mb_strtolower', $m[0])));
    }

    public function contains(?string $text): bool
    {
        return $this->matches($text) !== [];
    }

    public function mask(?string $text): ?string
    {
        if ($text === null || $text === '' || ! ($p = $this->pattern())) return $text;
        return preg_replace_callback($p, fn ($m) => str_repeat('*', mb_strlen($m[0])), $text);
    }

    /**
     * Applique le mode choisi à un texte saisi par un membre et renvoie le texte à enregistrer.
     * En mode « reject », lève une erreur de validation sur le champ $field.
     */
    public function apply(?string $text, string $field = 'content'): ?string
    {
        if ($text === null || $text === '') return $text;
        return match ($this->mode()) {
            self::MODE_OFF    => $text,
            self::MODE_REJECT => $this->contains($text)
                ? throw ValidationException::withMessages([$field => 'Votre texte contient des termes interdits par les règles de la communauté. Reformulez-le pour le publier.'])
                : $text,
            default           => $this->mask($text),
        };
    }
}
