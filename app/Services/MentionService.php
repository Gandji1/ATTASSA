<?php

namespace App\Services;

use App\Models\Comment;
use App\Models\Post;
use App\Models\User;
use App\Notifications\Mentioned;
use App\Support\MentionGroups;
use Illuminate\Support\Facades\Cache;

/** Détecte les @pseudo dans un texte et prévient les personnes concernées (si elles peuvent voir la publication). */
class MentionService
{
    /** @return array<int, User> */
    public function resolve(?string $text, User $author, int $max = 10): array
    {
        if (! $text) return [];
        preg_match_all('/(?<![\w@])@([A-Za-z0-9._]{3,50})/u', $text, $m);
        $names = collect($m[1] ?? [])->map(fn ($n) => rtrim($n, '.'))->reject(fn ($n) => MentionGroups::isReserved($n))->unique()->take($max)->values();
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
        $this->notifyGroups($post, $author);
        return $ids;
    }

    /**
     * Mentions de groupe (@amis, @abonnes, @public) d'une publication : prévient l'audience en tâche de fond.
     * Garde-fous : audience compatible avec la confidentialité de la publication (on ne prévient jamais quelqu'un qui
     * ne peut pas la voir), une seule alerte par publication et par audience, quota quotidien par auteur.
     * @return array<int, string> audiences réellement déclenchées
     */
    public function notifyGroups(Post $post, User $author): array
    {
        if ($post->postable_type !== User::class) return [];
        $audiences = MentionGroups::in($post->content);
        if (! $audiences) return [];

        // « Public » (à la une) contient déjà les amis et les abonnés
        if (in_array(MentionGroups::PUBLIC, $audiences, true)) $audiences = [MentionGroups::PUBLIC];

        $allowed = match ($post->privacy) {
            'public'          => [MentionGroups::PUBLIC, MentionGroups::FRIENDS, MentionGroups::FOLLOWERS],
            'friends', 'custom' => [MentionGroups::FRIENDS],
            default           => [],
        };
        $audiences = array_values(array_filter($audiences, fn ($a) => in_array($a, $allowed, true)));

        $todo = [];
        foreach ($audiences as $a) {
            if (Cache::add("mention-groupe:{$post->id}:{$a}", 1, now()->addDays(30))) $todo[] = $a;
        }
        if (! $todo) return [];

        $cle = "mention-groupe-jour:{$author->id}:".now()->format('Ymd');
        Cache::add($cle, 0, now()->addDay());
        if (Cache::increment($cle) > (int) config('feed.group_mentions.per_day', 5)) {
            foreach ($todo as $a) Cache::forget("mention-groupe:{$post->id}:{$a}");
            return [];
        }

        foreach ($todo as $a) {
            \App\Jobs\NotifyGroupMention::dispatch($post->id, $a);
        }
        if (in_array(MentionGroups::PUBLIC, $todo, true)) {
            Post::whereKey($post->id)->update(['featured_until' => now()->addHours((int) config('feed.group_mentions.featured_hours', 24))]);
            \App\Services\Ranking\EngagementRanker::touch($post->id);
        }
        return $todo;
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
