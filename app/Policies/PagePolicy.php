<?php
namespace App\Policies;

use App\Models\Page;
use App\Models\User;

class PagePolicy
{
    private function staff(User $u): bool { return $u->hasRole(['super-admin', 'admin', 'moderator']); }

    public function view(?User $u, Page $page): bool
    {
        if (! $page->is_published || $page->is_banned) {
            return $u && ($page->userRole($u->id) !== null || $u->hasRole(['super-admin', 'admin', 'moderator']));
        }
        return true;
    }

    public function edit(User $u, Page $page): bool      { return $page->userCan($u->id, 'edit'); }
    public function publish(User $u, Page $page): bool   { return ! $page->is_banned && $page->userCan($u->id, 'publish'); }
    public function moderate(User $u, Page $page): bool  { return $page->userCan($u->id, 'moderate') || $this->staff($u); }
    public function insights(User $u, Page $page): bool  { return $page->userCan($u->id, 'insights'); }
    public function manageTeam(User $u, Page $page): bool { return $page->userCan($u->id, 'team'); }
    public function seeSubscribers(User $u, Page $page): bool { return $page->userCan($u->id, 'subscribers'); }
    public function delete(User $u, Page $page): bool    { return $page->user_id === $u->id || $u->hasRole(['super-admin', 'admin']); }
}
