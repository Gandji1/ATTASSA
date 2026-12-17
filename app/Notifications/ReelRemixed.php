<?php
namespace App\Notifications;

use App\Models\Reel;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

class ReelRemixed extends Notification implements ShouldQueue
{
    use Queueable;
    public function __construct(public Reel $remix, public User $by) {}
    public function via($n): array { return ['database']; }
    public function preferenceKey(): string { return 'shares'; }
    public function toArray($n): array
    {
        return ['type' => 'reel_remixed', 'message' => "{$this->by->full_name} a fait un remix de votre reel.", 'sender_id' => $this->by->id,
                'sender_avatar' => $this->by->avatar_url, 'url' => '/reels/' . $this->remix->id];
    }
}
