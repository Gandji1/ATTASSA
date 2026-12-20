<?php

namespace App\Support;

/**
 * Mentions de groupe : @amis, @abonnes, @public… Ce ne sont pas des membres mais des « audiences » :
 *  • amis       → les amis acceptés de l'auteur ;
 *  • abonnes    → les personnes qui suivent l'auteur ;
 *  • public     → tout le monde (« à la une ») : amis + abonnés sont prévenus et la publication est mise en avant.
 * Ces mots sont réservés : aucun membre ne peut prendre un tel pseudo.
 */
class MentionGroups
{
    public const FRIENDS   = 'friends';
    public const FOLLOWERS = 'followers';
    public const PUBLIC    = 'public';

    /** mot saisi → audience */
    public const TOKENS = [
        'amis' => self::FRIENDS, 'friends' => self::FRIENDS,
        'abonnes' => self::FOLLOWERS, 'followers' => self::FOLLOWERS,
        'public' => self::PUBLIC, 'tous' => self::PUBLIC, 'everyone' => self::PUBLIC, 'alaune' => self::PUBLIC,
    ];

    public const RESERVED = ['amis', 'friends', 'abonnes', 'followers', 'public', 'tous', 'everyone', 'alaune', 'all'];

    /** Libellés pour l'interface (autocomplétion, aide). */
    public const LABELS = [
        'amis'     => 'Vos amis',
        'abonnes'  => 'Vos abonnés',
        'public'   => 'Tout le monde (à la une)',
    ];

    public static function audience(string $word): ?string
    {
        return self::TOKENS[strtolower(rtrim($word, '.'))] ?? null;
    }

    public static function isReserved(string $word): bool
    {
        return in_array(strtolower($word), self::RESERVED, true);
    }

    /** @return array<int, string> audiences mentionnées dans un texte (dédoublonnées) */
    public static function in(?string $text): array
    {
        if (! $text) return [];
        preg_match_all('/(?<![\w@])@([A-Za-z0-9._]{3,50})/u', $text, $m);
        $found = [];
        foreach ($m[1] ?? [] as $w) {
            if ($a = self::audience($w)) $found[$a] = $a;
        }
        return array_values($found);
    }
}
