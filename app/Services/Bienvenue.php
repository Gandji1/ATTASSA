<?php

namespace App\Services;

use App\Models\Setting;
use App\Models\User;

/** Message de bienvenue envoyé automatiquement à chaque nouvel inscrit, dans sa messagerie. */
class Bienvenue
{
    public const TEXTE = "Bonjour {prenom}, bienvenue sur Attasa ! 🎉\n\n"
        ."Nous sommes heureux de vous accueillir. Voici nos invitations :\n"
        ."• Ajoutez votre photo et complétez votre profil\n"
        ."• Retrouvez vos amis et abonnez-vous aux créateurs qui vous plaisent\n"
        ."• Publiez votre première photo ou vidéo\n"
        ."• Lancez un live quand vous voulez\n"
        ."• Invitez vos proches à vous rejoindre : {lien}\n\n"
        ."Chaque semaine, le meilleur membre est mis à l'honneur en tête du fil. Et si c'était vous ?\n\n"
        ."L'équipe Attasa";

    public function __construct(private MessageEquipe $messages) {}

    /** Ne doit jamais empêcher une inscription : toute erreur est seulement signalée. */
    public function envoyer(User $membre): void
    {
        try {
            if (! Setting::enabled('welcome_message_enabled', true)) return;
            if (! $equipe = $this->messages->compte()) return;

            $modele = trim((string) Setting::get('welcome_message', '')) ?: __(self::TEXTE);
            $this->messages->envoyer($equipe, $membre, strtr($modele, ['{prenom}' => $membre->first_name, '{lien}' => route('installer')]));
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
