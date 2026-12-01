<?php
namespace App\Notifications;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
class NewFollower extends Notification implements ShouldQueue {
    use Queueable;
    public function __construct(public User $follower) {}
    public function via($n): array { return ['database','broadcast']; }
    public function toArray($n): array {
        return ['type'=>'new_follower','message'=>"{$this->follower->full_name} a commencé à vous suivre",'sender_id'=>$this->follower->id,'sender_name'=>$this->follower->full_name,'sender_avatar'=>$this->follower->avatar_url,'url'=>"/{$this->follower->username}"];
    }
    public function toBroadcast($n): array { return $this->toArray($n); }
}
