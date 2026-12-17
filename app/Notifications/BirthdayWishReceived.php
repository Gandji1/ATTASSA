<?php
namespace App\Notifications;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class BirthdayWishReceived extends Notification
{
    use Queueable;

    public function __construct(public User $from, public int $conversationId) {}

    public function via($n): array { return ['database', 'broadcast']; }

    public function toArray($n): array
    {
        return [
            'type'          => 'birthday_wish',
            'message'       => "🎂 {$this->from->full_name} vous souhaite un joyeux anniversaire !",
            'sender_id'     => $this->from->id,
            'sender_name'   => $this->from->full_name,
            'sender_avatar' => $this->from->avatar_url,
            'url'           => route('messages.show', $this->conversationId),
        ];
    }

    public function toBroadcast($n): array { return $this->toArray($n); }
}
