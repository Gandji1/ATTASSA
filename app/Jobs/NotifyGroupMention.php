<?php

namespace App\Jobs;

use App\Models\Post;
use App\Models\User;
use App\Notifications\Mentioned;
use App\Services\MentionService;
use App\Support\MentionGroups;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;

/** Prévient les amis / abonnés / tout le monde d'un auteur qu'il les a mentionnés dans une publication (@amis, @abonnes, @public). */
class NotifyGroupMention implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public function __construct(public int $postId, public string $audience) {}

    public function handle(MentionService $mentions): void
    {
        $post = Post::with('user')->find($this->postId);
        if (! $post || ! $post->user || $post->postable_type !== User::class) return;
        $author = $post->user;
        $max = (int) config('feed.group_mentions.max_recipients', 2000);

        $ids = collect();
        if (in_array($this->audience, [MentionGroups::FRIENDS, MentionGroups::PUBLIC], true)) {
            $ids = $ids->merge($author->friends()->pluck('users.id'));
        }
        if (in_array($this->audience, [MentionGroups::FOLLOWERS, MentionGroups::PUBLIC], true)) {
            $ids = $ids->merge(DB::table('follows')->where('following_id', $author->id)->pluck('follower_id'));
        }

        // Ceux qui sont déjà mentionnés par leur pseudo ont reçu leur propre alerte ; les bloqués (dans les deux sens) sont écartés
        $exclus = collect($mentions->resolve($post->content, $author))->pluck('id')
            ->merge(DB::table('user_blocks')->where('blocker_id', $author->id)->pluck('blocked_id'))
            ->merge(DB::table('user_blocks')->where('blocked_id', $author->id)->pluck('blocker_id'))
            ->push($author->id)->all();
        $ids = $ids->unique()->reject(fn ($id) => in_array($id, $exclus))->take($max)->values();

        $message = $author->full_name.' '.match ($this->audience) {
            MentionGroups::FRIENDS   => 'a mentionné ses amis dans une publication',
            MentionGroups::FOLLOWERS => 'a mentionné ses abonnés dans une publication',
            default                  => 'a mentionné tout le monde dans une publication',
        };

        foreach ($ids->chunk(200) as $chunk) {
            User::whereIn('id', $chunk)->where('is_active', true)->where('is_banned', false)->get()
                ->each(function (User $u) use ($author, $message, $post) {
                    // Confidentialité personnalisée (listes exclues) : on revérifie
                    if ($post->privacy === 'custom' && ! $post->canBeSeenBy($u)) return;
                    $u->notify(new Mentioned($author, $message, "/posts/{$post->id}"));
                });
        }
    }
}
