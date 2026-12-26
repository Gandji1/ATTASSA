<?php
namespace App\Events;
use App\Models\Call;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/** Appel entrant : envoyé sur le canal privé de chaque personne appelée (jamais l'appelant). */
class CallStarted implements ShouldBroadcastNow {
    use Dispatchable, SerializesModels;
    public function __construct(public Call $call, public array $recipientIds) {}
    public function broadcastOn(): array { return array_map(fn ($id) => new PrivateChannel('user.'.$id), $this->recipientIds); }
    public function broadcastAs(): string { return 'CallStarted'; }
    public function broadcastWith(): array {
        $i = $this->call->initiator;
        return ['call' => [
            'id' => $this->call->id, 'type' => $this->call->type, 'conversation_id' => $this->call->conversation_id,
            'duo' => $this->call->conversation?->type === 'private',
            'initiator' => ['id' => $i->id, 'name' => $i->full_name, 'avatar' => $i->avatar_url],
        ]];
    }
}
