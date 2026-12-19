<?php
namespace App\Policies;

use App\Models\Event;
use App\Models\Page;
use App\Models\User;

class EventPolicy
{
    private function staff(User $u): bool { return $u->hasRole(['super-admin', 'admin', 'moderator']); }

    /** Équipe d'une page organisatrice : peut gérer l'événement comme un co-organisateur. */
    private function pageEditor(User $u, Event $event): bool
    {
        return $event->eventable_type === Page::class && ($page = $event->eventable) && $page->userCan($u->id, 'publish');
    }

    public function view(User $user, Event $event): bool
    {
        if ($user->id === $event->user_id || $this->staff($user)) return true;
        $organizer = $event->organizer;
        if (! $organizer || $user->isBlockedWith($organizer)) return false;
        if ($event->coOrganizers()->where('user_id', $user->id)->exists() || $this->pageEditor($user, $event)) return true;
        return match ($event->privacy) {
            'public'  => true,
            'friends' => $user->isFriendWith($organizer) || $event->guests()->where('user_id', $user->id)->exists(),
            default   => $event->guests()->where('user_id', $user->id)->exists(),
        };
    }

    /** Modifier, annuler, inviter : organisateur, co-organisateurs, équipe de la page. */
    public function update(User $user, Event $event): bool
    {
        return $user->id === $event->user_id || $event->coOrganizers()->where('user_id', $user->id)->exists() || $this->pageEditor($user, $event);
    }

    /** Gérer les co-organisateurs : l'organisateur (ou l'équipe de la page) seulement. */
    public function manage(User $user, Event $event): bool
    {
        return $user->id === $event->user_id || $this->pageEditor($user, $event);
    }

    public function delete(User $user, Event $event): bool
    {
        return $user->id === $event->user_id || $this->pageEditor($user, $event) || $user->hasRole(['super-admin', 'admin']);
    }
}
