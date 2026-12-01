<?php
namespace App\Notifications;
use App\Models\Post;
use App\Models\User;
use App\Models\Comment;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
class PostCommented extends Notification implements ShouldQueue {
    use Queueable;
    public function __construct(public Post $post, public User $sender, public Comment $comment) {}
    public function via($n): array { return ['database','broadcast']; }
    public function toArray($n): array {
        return ['type'=>'post_commented','message'=>"{$this->sender->full_name} a commenté votre publication",'post_id'=>$this->post->id,'comment_id'=>$this->comment->id,'sender_id'=>$this->sender->id,'sender_name'=>$this->sender->full_name,'sender_avatar'=>$this->sender->avatar_url,'url'=>"/posts/{$this->post->id}"];
    }
    public function toBroadcast($n): array { return $this->toArray($n); }
}
