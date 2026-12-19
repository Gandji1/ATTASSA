<?php
namespace App\Notifications;

use App\Models\GameChallenge as Challenge;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

class GameChallenge extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param string $event  challenged | accepted | declined */
    public function __construct(public User $from, public Challenge $challenge, public string $event = 'challenged') {}

    public function via($n): array { return ['database', 'broadcast']; }

    public function toArray($n): array
    {
        $msg = match ($this->event) {
            'accepted' => "{$this->from->full_name} a accepté votre défi d'échecs !",
            'declined' => "{$this->from->full_name} a décliné votre défi d'échecs.",
            default    => "{$this->from->full_name} vous défie aux échecs ({$this->challenge->label()}) !",
        };
        return [
            'type'          => 'game_challenge',
            'message'       => $msg,
            'sender_id'     => $this->from->id,
            'sender_name'   => $this->from->full_name,
            'sender_avatar' => $this->from->avatar_url,
            'challenge_id'  => $this->challenge->id,
            'url'           => route('games.challenges.show', $this->challenge->id),
        ];
    }

    public function toBroadcast($n): array { return $this->toArray($n); }
}
