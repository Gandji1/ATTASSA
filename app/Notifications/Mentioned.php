<?php
namespace App\Notifications;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

class Mentioned extends Notification implements ShouldQueue {
    use Queueable;
    public function __construct(public User $sender, public string $message, public string $url) {}
    public function via($n): array { return ['database','broadcast']; }
    public function toArray($n): array {
        return ['type'=>'mention','message'=>$this->message,'sender_id'=>$this->sender->id,'sender_name'=>$this->sender->full_name,'sender_avatar'=>$this->sender->avatar_url,'url'=>$this->url];
    }
    public function toBroadcast($n): array { return $this->toArray($n); }
}
