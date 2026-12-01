<?php
namespace App\Notifications;

use App\Models\Event;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

class EventReminder extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Event $event, public string $label) {}

    public function via($n): array { return ['database', 'broadcast']; }

    public function toArray($n): array
    {
        return [
            'type'      => 'event_reminder',
            'message'   => "Rappel : \"{$this->event->title}\" commence {$this->label}",
            'event_id'  => $this->event->id,
            'url'       => "/events/{$this->event->slug}",
        ];
    }

    public function toBroadcast($n): array { return $this->toArray($n); }
}
