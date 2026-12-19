<?php
namespace App\Events;
use App\Models\Live;
use App\Models\User;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class LiveReactionEvent implements ShouldBroadcast {
    use Dispatchable, SerializesModels;
    public function __construct(public Live $live, public User $user, public string $type, public int $count = 1) {}
    public function broadcastOn(): array { return [new PrivateChannel('live.'.$this->live->id)]; }
    public function broadcastAs(): string { return 'LiveReaction'; }
    public function broadcastWith(): array { return ['type' => $this->type, 'user_id' => $this->user->id, 'count' => $this->count]; }
}
