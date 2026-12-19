<?php
namespace App\Events;

use App\Models\Message;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;

/** Message supprimé « pour tout le monde » : il disparaît en direct chez les autres membres. */
class MessageDeleted implements ShouldBroadcast
{
    use Dispatchable;

    public int $conversationId;
    public int $messageId;

    public function __construct(Message $message)
    {
        $this->conversationId = $message->conversation_id;
        $this->messageId      = $message->id;
    }

    public function broadcastAs(): string { return 'MessageDeleted'; }
    public function broadcastOn(): array { return [new PrivateChannel('conversation.'.$this->conversationId)]; }
    public function broadcastWith(): array { return ['message_id' => $this->messageId]; }
}
