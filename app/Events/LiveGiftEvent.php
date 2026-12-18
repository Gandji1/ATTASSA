<?php
namespace App\Events;
use App\Models\Live;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/** Un cadeau vient d'être offert : `payload` est identique à celui renvoyé à l'expéditeur. */
class LiveGiftEvent implements ShouldBroadcast {
    use Dispatchable, SerializesModels;
    public function __construct(public Live $live, public array $payload) {}
    public function broadcastOn(): array { return [new PrivateChannel('live.'.$this->live->id)]; }
    public function broadcastAs(): string { return 'LiveGift'; }
    public function broadcastWith(): array { return $this->payload; }
}
