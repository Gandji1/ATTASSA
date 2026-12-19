<?php
namespace App\Notifications;

use App\Models\Story;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

class StoryReplied extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public User $from, public Story $story, public string $text) {}

    public function via($notifiable): array { return ['database']; }

    public function toArray($notifiable): array
    {
        return [
            'type'    => 'story_reply',
            'message' => "{$this->from->full_name} a répondu à votre story.",
            'url'     => route('stories.viewers', $this->story->id),
            'user_id' => $this->from->id,
        ];
    }
}
