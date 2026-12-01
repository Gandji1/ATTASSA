<?php
namespace App\Notifications;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

class GameChallenge extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public User $challenger, public string $gameId) {}

    public function via($n): array { return ['database','broadcast']; }

    public function toArray($n): array
    {
        return [
            'type'           => 'game_challenge',
            'message'        => "{$this->challenger->full_name} vous défie à une partie !",
            'sender_id'      => $this->challenger->id,
            'sender_name'    => $this->challenger->full_name,
            'sender_avatar'  => $this->challenger->avatar_url,
            'game_id'        => $this->gameId,
            'url'            => "/games/{$this->gameId}/play",
        ];
    }

    public function toBroadcast($n): array { return $this->toArray($n); }
}
