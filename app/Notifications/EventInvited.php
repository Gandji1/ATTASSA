<?php
namespace App\Notifications;
use App\Models\Event;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
class EventInvited extends Notification implements ShouldQueue {
    use Queueable;
    public function __construct(public Event $event, public User $inviter) {}
    public function via($n): array { return ['database','broadcast']; }
    public function toArray($n): array {
        return ['type'=>'event_invited','message'=>"{$this->inviter->full_name} vous a invité à \"{$this->event->title}\"",'event_id'=>$this->event->id,'sender_id'=>$this->inviter->id,'sender_avatar'=>$this->inviter->avatar_url,'url'=>"/events/{$this->event->slug}"];
    }
    public function toBroadcast($n): array { return $this->toArray($n); }
}
