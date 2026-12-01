<?php
namespace App\Notifications;
use App\Models\Live;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
class LiveInvited extends Notification implements ShouldQueue {
    use Queueable;
    public function __construct(public Live $live, public User $inviter) {}
    public function via($n): array { return ['database','broadcast']; }
    public function toArray($n): array {
        return ['type'=>'live_invited','message'=>"{$this->inviter->full_name} vous invite à son live",'live_id'=>$this->live->id,'sender_id'=>$this->inviter->id,'sender_avatar'=>$this->inviter->avatar_url,'url'=>"/live/{$this->live->id}"];
    }
    public function toBroadcast($n): array { return $this->toArray($n); }
}
