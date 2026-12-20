<?php

namespace App\Support;

/**
 * Texte de publication → HTML sûr : tout est échappé d'abord, puis seuls les #hashtags, @mentions
 * et liens http(s) sont transformés en balises <a> fabriquées ici (jamais issues de la saisie).
 */
class RichText
{
    public static function html(?string $text): string
    {
        if ($text === null || $text === '') return '';
        $html = e($text);

        // Liens http(s) — avant hashtags/mentions pour ne pas casser les « # » d'une URL
        $html = preg_replace_callback('~(?<![\w"=/])(https?://[^\s<]+[^\s<.,;:!?)\]\'"])~iu', function ($m) {
            $url = $m[1];
            return '<a href="'.$url.'" target="_blank" rel="nofollow noopener noreferrer ugc" class="text-primary hover:underline break-all">'.$url.'</a>';
        }, $html);

        // On ne touche pas à l'intérieur des balises <a> déjà posées
        $parts = preg_split('~(<a\b.*?</a>)~isu', $html, -1, PREG_SPLIT_DELIM_CAPTURE);
        foreach ($parts as $i => $part) {
            if ($i % 2 === 1) continue;
            $part = preg_replace_callback('/(?<![\w&])#([\p{L}\p{N}_]{1,60})/u', fn ($m) =>
                '<a href="'.url('/hashtag/'.mb_strtolower($m[1])).'" class="text-primary hover:underline">#'.$m[1].'</a>', $part);
            $part = preg_replace_callback('/(?<![\w@])@([A-Za-z0-9._]{3,50})/u', function ($m) {
                $name = rtrim($m[1], '.');
                $dots = substr($m[1], strlen($name));
                if (MentionGroups::audience($name)) {
                    return '<span class="mention-group" title="Mention de groupe">@'.$name.'</span>'.$dots;
                }
                return '<a href="'.url('/'.$name).'" class="text-primary font-medium hover:underline">@'.$name.'</a>'.$dots;
            }, $part);
            $parts[$i] = $part;
        }

        return nl2br(implode('', $parts), false);
    }
}
