<?php
namespace App\Notifications;
use App\Models\Post;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
class PostReacted extends Notification implements ShouldQueue {
    use Queueable;
    public function __construct(public Post $post, public User $sender, public string $reactionType) {}
    public function via($n): array { return ['database','broadcast']; }
    public function toArray($n): array {
        $emoji = match($this->reactionType){'love'=>'❤️','haha'=>'😂','wow'=>'😮','sad'=>'😢','angry'=>'😡','pray'=>'🙏',default=>'👍'};
        return ['type'=>'post_reacted','message'=>"{$this->sender->full_name} a réagi {$emoji} à votre publication",'post_id'=>$this->post->id,'sender_id'=>$this->sender->id,'sender_name'=>$this->sender->full_name,'sender_avatar'=>$this->sender->avatar_url,'url'=>"/posts/{$this->post->id}"];
    }
    public function toBroadcast($n): array { return $this->toArray($n); }
}
