<?php
namespace App\Notifications;

use App\Models\Post;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/** Nouvelle publication avec un hashtag que le membre suit. */
class HashtagPostPublished extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Post $post, public User $author, public string $hashtag) {}

    public function via($n): array { return ['database', 'broadcast']; }

    public function toArray($n): array
    {
        return [
            'type' => 'hashtag_post', 'post_id' => $this->post->id, 'hashtag' => $this->hashtag, 'sender_id' => $this->author->id,
            'sender_name' => $this->author->full_name, 'sender_avatar' => $this->author->avatar_url,
            'message' => "Nouveau sur #{$this->hashtag} : {$this->author->full_name} a publié",
            'url' => "/posts/{$this->post->id}",
        ];
    }

    public function toBroadcast($n): array { return $this->toArray($n); }
}
