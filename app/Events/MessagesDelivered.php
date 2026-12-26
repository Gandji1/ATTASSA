<?php
namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;

/** Des messages sont arrivés sur l'appareil d'un destinataire : la double coche apparaît chez l'expéditeur. */
class MessagesDelivered implements ShouldBroadcast
{
    use Dispatchable;

    public function __construct(public int $conversationId, public int $userId, public array $messageIds, public string $deliveredAt) {}
    public function broadcastAs(): string { return 'MessagesDelivered'; }
    public function broadcastOn(): array { return [new PrivateChannel('conversation.'.$this->conversationId)]; }
    public function broadcastWith(): array { return ['user_id' => $this->userId, 'message_ids' => $this->messageIds, 'delivered_at' => $this->deliveredAt]; }
}
