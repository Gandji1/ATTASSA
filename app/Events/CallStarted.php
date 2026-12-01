<?php
namespace App\Events;
use App\Models\Call;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class CallStarted implements ShouldBroadcast {
    use Dispatchable, SerializesModels;
    public function __construct(public Call $call) {}
    public function broadcastOn(): array {
        return $this->call->conversation->participants->map(fn($u)=>new PrivateChannel('user.'.$u->id))->toArray();
    }
    public function broadcastWith(): array { return ['call' => $this->call->load('initiator')]; }
}
