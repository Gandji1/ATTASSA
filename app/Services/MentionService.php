<?php

namespace App\Services;

use App\Models\Comment;
use App\Models\Post;
use App\Models\User;
use App\Notifications\Mentioned;

/** Détecte les @pseudo dans un texte et prévient les personnes concernées (si elles peuvent voir la publication). */
class MentionService
{
    /** @return array<int, User> */
    public function resolve(?string $text, User $author, int $max = 10): array
    {
        if (! $text) return [];
        preg_match_all('/(?<![\w@])@([A-Za-z0-9._]{3,50})/u', $text, $m);
        $names = collect($m[1] ?? [])->map(fn ($n) => rtrim($n, '.'))->unique()->take($max)->values();
        if ($names->isEmpty()) return [];

        return User::whereIn('username', $names)->where('is_active', true)->where('id', '!=', $author->id)->get()
            ->reject(fn (User $u) => $u->isBlockedWith($author))->values()->all();
    }

    public function notifyPost(Post $post, User $author, array $alreadyMentioned = []): array
    {
        $ids = [];
        foreach ($this->resolve($post->content, $author) as $user) {
            if (in_array($user->id, $alreadyMentioned, true) || ! $post->canBeSeenBy($user)) continue;
            $user->notify(new Mentioned($author, "{$author->full_name} vous a mentionné dans une publication", "/posts/{$post->id}"));
            $ids[] = $user->id;
        }
        return $ids;
    }

    public function notifyComment(Comment $comment, Post $post, User $author, array $skip = []): array
    {
        $ids = [];
        foreach ($this->resolve($comment->content, $author) as $user) {
            if (in_array($user->id, $skip, true) || ! $post->canBeSeenBy($user)) continue;
            $user->notify(new Mentioned($author, "{$author->full_name} vous a mentionné dans un commentaire", "/posts/{$post->id}#comment-{$comment->id}"));
            $ids[] = $user->id;
        }
        return $ids;
    }
}
