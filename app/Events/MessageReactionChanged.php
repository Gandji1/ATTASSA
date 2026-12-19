<?php
namespace App\Events;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;

class MessageReactionChanged implements ShouldBroadcast {
    use Dispatchable;
    /** @param array<int,array{user_id:int,emoji:string}> $reactions */
    public function __construct(public int $conversationId, public int $messageId, public array $reactions) {}
    public function broadcastAs(): string { return 'MessageReactionChanged'; }
    public function broadcastOn(): array { return [new PrivateChannel('conversation.'.$this->conversationId)]; }
    public function broadcastWith(): array { return ['message_id' => $this->messageId, 'reactions' => $this->reactions]; }
}
