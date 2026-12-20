<?php
namespace App\Notifications;

use App\Models\GameRoom;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/** Invitation à jouer (course, football) : reçue, acceptée ou déclinée. */
class GameRoomInvited extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param string $event invited | accepted | declined */
    public function __construct(public User $from, public GameRoom $room, public string $event = 'invited') {}

    public function via($n): array { return ['database', 'broadcast']; }

    public function preferenceKey(): string { return 'games'; }

    public function toArray($n): array
    {
        $jeu = $this->room->name();
        $msg = match ($this->event) {
            'accepted' => "{$this->from->full_name} a accepté de jouer : {$jeu}. Rejoignez la partie !",
            'declined' => "{$this->from->full_name} ne peut pas jouer pour l'instant ({$jeu}).",
            default    => "{$this->from->full_name} vous invite à jouer : {$jeu} {$this->room->icon()}",
        };
        return [
            'type' => 'game_room', 'message' => $msg, 'sender_id' => $this->from->id, 'sender_name' => $this->from->full_name,
            'sender_avatar' => $this->from->avatar_url, 'room_id' => $this->room->id, 'url' => route('games.rooms.show', $this->room->id),
        ];
    }

    public function toBroadcast($n): array { return $this->toArray($n); }
}
