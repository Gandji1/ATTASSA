<?php
namespace App\Events;
use App\Models\Message;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class MessageSent implements ShouldBroadcast {
    use Dispatchable, SerializesModels;
    public function __construct(public Message $message) {}
    public function broadcastAs(): string { return 'MessageSent'; }
    public function broadcastOn(): array { return [new PrivateChannel('conversation.'.$this->message->conversation_id)]; }
    public function broadcastWith(): array {
        // La citation accompagne le message ; jamais les accusés ni les favoris, propres à chacun
        return ['message' => $this->message->load('sender', 'replyTo.sender')->withoutRelations()
            ->setRelation('sender', $this->message->sender)->setRelation('replyTo', $this->message->replyTo)];
    }
}
