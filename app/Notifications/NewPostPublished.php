<?php
namespace App\Notifications;

use App\Models\Post;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/** Un ami ou un compte suivi vient de publier. */
class NewPostPublished extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Post $post, public User $author) {}

    public function via($n): array { return ['database', 'broadcast']; }

    public function toArray($n): array
    {
        return [
            'type' => 'new_post', 'post_id' => $this->post->id, 'sender_id' => $this->author->id,
            'sender_name' => $this->author->full_name, 'sender_avatar' => $this->author->avatar_url,
            'message' => $this->author->full_name.' '.self::verb($this->post),
            'url' => "/posts/{$this->post->id}",
        ];
    }

    public function toBroadcast($n): array { return $this->toArray($n); }

    public static function verb(Post $post): string
    {
        $txt = trim(preg_replace('/\s+/u', ' ', (string) $post->content));
        $extrait = $txt !== '' ? ' : « '.mb_strimwidth($txt, 0, 70, '…').' »' : '';
        return match ($post->type) {
            'video' => 'a publié une vidéo'.$extrait,
            'image', 'photo' => 'a publié une photo'.$extrait,
            default => 'a publié'.($extrait ?: ' une nouvelle publication'),
        };
    }
}
