<?php
namespace App\Policies;
use App\Models\Post;
use App\Models\User;

class PostPolicy
{
    private function staff(User $user): bool { return $user->hasRole(['super-admin', 'admin', 'moderator']); }

    /** Règle de visibilité unique : voir Post::scopeVisibleTo. */
    public function view(User $user, Post $post): bool
    {
        return $post->canBeSeenBy($user);
    }

    public function create(User $user): bool { return true; }

    public function update(User $user, Post $post): bool
    {
        if ($user->id === $post->user_id) {
            // Un auteur retiré de l'équipe de la page ne modifie plus ses anciennes publications
            return $post->postable_type !== \App\Models\Page::class
                || \App\Models\Page::find($post->postable_id)?->userCan($user->id, 'publish') === true;
        }
        // Les éditeurs et administrateurs d'une page peuvent corriger les publications de la page
        return $post->postable_type === \App\Models\Page::class
            && \App\Models\Page::find($post->postable_id)?->userCan($user->id, 'edit') === true;
    }

    public function delete(User $user, Post $post): bool
    {
        if ($user->id === $post->user_id || $this->staff($user)) return true;
        // L'administrateur d'une page ou d'un groupe peut retirer les publications qui y sont faites
        if ($post->postable_type === \App\Models\Group::class) {
            return \App\Models\GroupMember::where('group_id', $post->postable_id)->where('user_id', $user->id)
                ->whereIn('role', ['admin', 'moderator'])->exists();
        }
        if ($post->postable_type === \App\Models\Page::class) {
            return \App\Models\Page::find($post->postable_id)?->userCan($user->id, 'moderate') === true
                || \App\Models\Page::find($post->postable_id)?->userCan($user->id, 'edit') === true;
        }
        return false;
    }

    public function react(User $user, Post $post): bool
    {
        return $this->view($user, $post) && ! $post->reactions_disabled;
    }

    public function comment(User $user, Post $post): bool
    {
        return $this->view($user, $post) && ! $post->comments_disabled;
    }

    public function share(User $user, Post $post): bool
    {
        // On ne repartage que ce qui est public, ou ses propres publications
        return $this->view($user, $post) && ($post->privacy === 'public' || $post->user_id === $user->id)
            && $post->postable_type === User::class;
    }
}
