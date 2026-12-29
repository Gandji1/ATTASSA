<?php
namespace App\Notifications;

use App\Models\Live;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

class LiveReplayReady extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Live $live) {}

    public function via($n): array { return ['database', 'broadcast']; }

    public function toArray($n): array
    {
        return [
            'type' => 'live_replay_ready',
            'message' => $this->live->replay_public
                ? 'La rediffusion de votre live « '.($this->live->title ?: 'Live #'.$this->live->id).' » est en ligne'
                : 'L\'enregistrement de votre live « '.($this->live->title ?: 'Live #'.$this->live->id).' » est prêt : rediffusez-le, gardez-le ou supprimez-le',
            'live_id' => $this->live->id,
            'url' => '/live/'.$this->live->id.'/rediffusion',
        ];
    }

    public function toBroadcast($n): array { return $this->toArray($n); }
}
