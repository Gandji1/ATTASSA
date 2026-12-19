<?php
namespace App\Events;
use App\Models\Call;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/** Changement d'état d'un appel (décroché, refusé, raccroché, manqué). */
class CallStatusChanged implements ShouldBroadcast {
    use Dispatchable, SerializesModels;
    public function __construct(public Call $call, public array $recipientIds) {}
    public function broadcastOn(): array { return array_map(fn ($id) => new PrivateChannel('user.'.$id), $this->recipientIds); }
    public function broadcastAs(): string { return 'CallStatusChanged'; }
    public function broadcastWith(): array { return ['call_id' => $this->call->id, 'status' => $this->call->status]; }
}
