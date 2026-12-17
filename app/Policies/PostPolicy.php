<?php
namespace App\Policies;
use App\Models\Post;
use App\Models\User;

class PostPolicy
{
    public function view(User $user, Post $post): bool
    {
        // Publication de groupe : lisible par les membres, ou par tous si le groupe est public.
        if ($post->postable_type === \App\Models\Group::class) {
            $group = \App\Models\Group::find($post->postable_id);
            if (!$group) return false;
            if ($group->privacy === 'public') return !$user->hasBlockedUser($post->user) && !$post->user->hasBlockedUser($user);
            return $group->isMember($user->id) || $post->user_id === $user->id && $group->isMember($user->id);
        }
        if ($post->privacy === 'public') return true;
        if ($post->user_id === $user->id) return true;
        if ($user->hasBlockedUser($post->user) || $post->user->hasBlockedUser($user)) return false;
        if ($post->privacy === 'friends') return $user->isFriendWith($post->user);
        if ($post->privacy === 'only_me') return $post->user_id === $user->id;
        return false;
    }

    public function create(User $user): bool { return true; }

    public function update(User $user, Post $post): bool
    {
        return $user->id === $post->user_id;
    }

    public function delete(User $user, Post $post): bool
    {
        return $user->id === $post->user_id || $user->hasRole(['super-admin','admin']);
    }

    public function react(User $user, Post $post): bool
    {
        return $this->view($user, $post) && !$post->reactions_disabled;
    }

    public function comment(User $user, Post $post): bool
    {
        return $this->view($user, $post) && !$post->comments_disabled;
    }
}
