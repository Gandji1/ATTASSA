<?php

namespace App\Services;

use App\Models\Post;
use App\Models\User;

/**
 * Contenu réservé aux adultes.
 *
 * Règle de la plateforme : un tel contenu n'est JAMAIS montré publiquement. Il n'apparaît ni dans le fil des
 * autres, ni dans la découverte, ni dans les hashtags, ni dans la recherche, ni pour un visiteur sans compte.
 * Il n'est visible que :
 *   • pour son auteur ;
 *   • pour les membres majeurs qui ont activé ce centre d'intérêt dans leurs paramètres ;
 *   • par lien direct, après un avertissement que la personne doit accepter.
 *
 * Le marquage vient de trois endroits : l'auteur le déclare à la publication, le système le reconnaît aux mots
 * employés, ou un modérateur le marque. Le doute profite toujours à la restriction.
 */
class ContenuAdulte
{
    /** Mots sans ambiguïté : leur seule présence suffit à restreindre la diffusion. */
    private const MOTS = [
        'porno', 'pornographie', 'pornographique', 'xxx', 'sexe', 'sexuel', 'sexuelle', 'sexuellement',
        'érotique', 'erotique', 'érotisme', 'erotisme', 'nudité', 'nudite', 'nue', 'nues', 'nu intégral',
        'seins nus', 'fesses nues', 'orgasme', 'masturbation', 'fellation', 'sodomie', 'penetration',
        'pénétration', 'préliminaires', 'position sexuelle', 'kamasutra', 'hentai', 'nsfw', 'onlyfans',
        'escort', 'escorte', 'prostitution', 'prostituée', 'prostituee', 'call girl', 'michetonneuse',
        'sextape', 'sex tape', 'sexcam', 'camgirl', 'nudes', 'photo nue', 'vidéo intime', 'video intime',
        'contenu intime', 'coup d\'un soir', 'plan cul', 'partie de jambes en l\'air',
    ];

    /** Expressions à deux mots : on exige les deux, pour ne pas restreindre un texte innocent. */
    private const PAIRES = [
        ['adulte', ['film', 'vidéo', 'video', 'contenu', 'site', 'chaîne', 'chaine', 'réservé', 'reserve']],
        ['intime', ['vidéo', 'video', 'photo', 'image', 'moment', 'scène', 'scene', 'contenu']],
        ['chaud',  ['vidéo', 'video', 'photo', 'contenu', 'scène', 'scene']],
    ];

    /** Le texte relève-t-il du contenu réservé aux adultes ? */
    public function detecte(?string $texte): bool
    {
        $t = ' '.mb_strtolower(strtr((string) $texte, ['’' => "'"])).' ';
        if (trim($t) === '') {
            return false;
        }

        foreach (self::MOTS as $mot) {
            // Limites de mot, pour que « sexe » n'attrape pas « sexennat » et que « nue » n'attrape pas « nuage »
            if (preg_match('/(?<![\pL\pN])'.preg_quote($mot, '/').'(?![\pL\pN])/u', $t)) {
                return true;
            }
        }

        foreach (self::PAIRES as [$pivot, $compagnons]) {
            if (! preg_match('/(?<![\pL\pN])'.preg_quote($pivot, '/').'[a-zéè]*(?![\pL\pN])/u', $t)) {
                continue;
            }
            foreach ($compagnons as $c) {
                if (mb_strpos($t, $c) !== false) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Marquage au moment de la publication ou de la modification.
     * $declare : la case « contenu réservé aux adultes » cochée par l'auteur.
     */
    public function marquer(Post $post, bool $declare = false): Post
    {
        if ($post->is_sensitive && $post->sensitive_source === 'moderation') {
            return $post;                       // décision d'un modérateur : l'auteur ne la défait pas
        }

        $source = $declare ? 'declare' : ($this->detecte($post->content) ? 'detecte' : null);
        $post->forceFill(['is_sensitive' => (bool) $source, 'sensitive_source' => $source])->save();

        if ($post->relationLoaded('reel') || $post->reel()->exists()) {
            $post->reel()->update(['is_sensitive' => (bool) $source]);
        }

        return $post;
    }

    /** Ce membre a-t-il demandé à voir ce type de contenu (majorité confirmée comprise) ? */
    public function accepte(?User $user): bool
    {
        return (bool) $user?->adult_opt_in && $user->adult_confirmed_at !== null;
    }
}
