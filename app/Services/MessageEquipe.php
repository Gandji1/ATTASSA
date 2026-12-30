<?php

namespace App\Services;

use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;

/**
 * Message envoyé à un membre au nom de la plateforme (bienvenue, diffusion) : il arrive dans sa messagerie,
 * depuis le compte administrateur principal. Tant que le membre n'a pas répondu, la discussion reste hors de la
 * liste de l'administrateur, pour ne pas la remplir de milliers de conversations.
 */
class MessageEquipe
{
    /** Compte au nom duquel la plateforme écrit : le premier super-administrateur actif. */
    public function compte(): ?User
    {
        return User::query()->whereHas('roles', fn ($r) => $r->where('name', 'super-admin'))
            ->where('is_active', true)->where('is_banned', false)->orderBy('id')->first();
    }

    public function envoyer(User $equipe, User $membre, string $texte): ?Message
    {
        if ($equipe->id === $membre->id || $membre->isBlockedWith($equipe)) return null;

        $conversation = Conversation::privateBetween($equipe, $membre);
        $aRepondu = $conversation->messages()->where('sender_id', $membre->id)->exists();
        $message = $conversation->messages()->create(['sender_id' => $equipe->id, 'type' => 'text', 'content' => $texte, 'sent_at' => now()]);

        $conversation->participants()->updateExistingPivot($equipe->id, $aRepondu
            ? ['last_read_at' => now()]
            : ['last_read_at' => now(), 'cleared_upto' => $message->id, 'hidden_at' => now()]);

        return $message;
    }
}
