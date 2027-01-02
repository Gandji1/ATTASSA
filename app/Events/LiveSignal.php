<?php
namespace App\Events;
use App\Models\Live;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Signal générique du live : audience, message épinglé, modération, réglages, duel, lien diffusé, arrivée d'un spectateur.
 * `type` : viewers | joined | pinned | message_deleted | muted | unmuted | kicked | moderator | settings | battle | goal | lien
 */
class LiveSignal implements ShouldBroadcast {
    use Dispatchable, SerializesModels;
    public function __construct(public Live $live, public string $type, public array $data = []) {}
    public function broadcastOn(): array { return [new PrivateChannel('live.'.$this->live->id)]; }
    public function broadcastAs(): string { return 'LiveSignal'; }
    public function broadcastWith(): array { return ['type' => $this->type, 'data' => $this->data]; }
}
