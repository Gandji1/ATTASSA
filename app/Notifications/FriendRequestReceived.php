<?php
namespace App\Notifications;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
class FriendRequestReceived extends Notification implements ShouldQueue {
    use Queueable;
    public function __construct(public User $sender) {}
    public function via($n): array { return ['database','broadcast']; }
    public function toArray($n): array {
        return ['type'=>'friend_request_received','message'=>"{$this->sender->full_name} vous a envoyé une demande d'ami",'sender_id'=>$this->sender->id,'sender_name'=>$this->sender->full_name,'sender_avatar'=>$this->sender->avatar_url,'url'=>"/{$this->sender->username}"];
    }
    public function toBroadcast($n): array { return $this->toArray($n); }
}
