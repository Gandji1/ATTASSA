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
    public function __construct(public Reel $remix, public User $by, public ?int $commentOwnerId = null) {}
    public function via($n): array { return ['database']; }
    public function preferenceKey(): string { return 'shares'; }
    public function toArray($n): array
    {
        $texte = match ($this->remix->remix_type) {
            'duet'   => 'a fait un duo avec votre reel.',
            'stitch' => 'a fait un collage avec votre reel.',
            'sound'  => 'a utilisé le son de votre reel.',
            'reply'  => $this->commentOwnerId !== null && $this->commentOwnerId === ($n->id ?? null)
                ? 'a répondu à votre commentaire par une vidéo.' : 'a répondu par une vidéo à un commentaire sur votre publication.',
            default  => 'a fait un remix de votre reel.',
        };
        return ['type' => 'reel_remixed', 'message' => "{$this->by->full_name} {$texte}", 'sender_id' => $this->by->id,
                'sender_avatar' => $this->by->avatar_url, 'url' => '/reels/' . $this->remix->id];
    }
}
