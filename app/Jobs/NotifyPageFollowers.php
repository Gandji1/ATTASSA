<?php
namespace App\Jobs;

use App\Models\Post;
use App\Models\User;
use App\Notifications\PagePostPublished;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** Prévient les abonnés d'une page (notifications activées) qui peuvent voir la publication, par paquets. */
class NotifyPageFollowers implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(public int $postId) {}

    public function handle(): void
    {
        $post = Post::with('postable')->find($this->postId);
        $page = $post?->postable;
        if (! $post || ! $page instanceof \App\Models\Page || $page->is_banned || ! $page->is_published) return;

        $page->followers()->where('notifications_on', true)->where('user_id', '!=', $post->user_id)
            ->orderBy('id')->chunkById(500, function ($followers) use ($post, $page) {
                $users = User::whereIn('id', $followers->pluck('user_id'))->where('is_active', true)->get();
                foreach ($users as $user) {
                    if ($post->canBeSeenBy($user)) {
                        $user->notify(new PagePostPublished($page, $post));
                    }
                }
            });
    }
}
