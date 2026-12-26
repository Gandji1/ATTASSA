<?php
namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;

/** Un message a changé : texte modifié, vote d'un sondage, aperçu de lien, vocal écouté, vue unique ouverte. */
class MessageUpdated implements ShouldBroadcast
{
    use Dispatchable;

    public function __construct(public int $conversationId, public int $messageId, public array $patch) {}
    public function broadcastAs(): string { return 'MessageUpdated'; }
    public function broadcastOn(): array { return [new PrivateChannel('conversation.'.$this->conversationId)]; }
    public function broadcastWith(): array { return ['message_id' => $this->messageId, 'patch' => $this->patch]; }
}
