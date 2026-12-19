<?php
namespace App\Policies;
use App\Models\Comment;
use App\Models\User;

class CommentPolicy
{
    public function update(User $user, Comment $comment): bool
    {
        return $user->id === $comment->user_id;
    }

    /** L'auteur du commentaire, le propriétaire de la publication et les modérateurs. */
    public function delete(User $user, Comment $comment): bool
    {
        return $user->id === $comment->user_id
            || $user->id === $comment->post?->user_id
            || $user->hasRole(['super-admin', 'admin', 'moderator']);
    }
}
