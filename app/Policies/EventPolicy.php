<?php
namespace App\Policies;
use App\Models\Event;
use App\Models\User;

class EventPolicy
{
    public function view(User $user, Event $event): bool
    {
        if ($event->privacy === 'public') return true;
        if ($event->user_id === $user->id) return true;
        if ($event->privacy === 'friends') return $user->isFriendWith($event->organizer);
        if ($event->privacy === 'private') {
            return $event->guests()->where('user_id', $user->id)->exists()
                || $event->coOrganizers()->where('user_id', $user->id)->exists();
        }
        return false;
    }

    public function update(User $user, Event $event): bool
    {
        return $user->id === $event->user_id
            || $event->coOrganizers()->where('user_id', $user->id)->exists();
    }

    public function delete(User $user, Event $event): bool
    {
        return $user->id === $event->user_id || $user->hasRole(['super-admin','admin']);
    }
}
