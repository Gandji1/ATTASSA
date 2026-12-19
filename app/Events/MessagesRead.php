<?php
namespace App\Events;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;

/** Diffusé quand un participant lit des messages : l'expéditeur voit passer ses « vu » en direct. */
class MessagesRead implements ShouldBroadcast {
    use Dispatchable;
    public function __construct(public int $conversationId, public int $userId, public array $messageIds, public string $readAt) {}
    public function broadcastAs(): string { return 'MessagesRead'; }
    public function broadcastOn(): array { return [new PrivateChannel('conversation.'.$this->conversationId)]; }
    public function broadcastWith(): array { return ['user_id' => $this->userId, 'message_ids' => $this->messageIds, 'read_at' => $this->readAt]; }
}
