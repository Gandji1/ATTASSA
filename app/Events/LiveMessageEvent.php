<?php
namespace App\Events;
use App\Models\Live;
use App\Models\LiveMessage;
use Illuminate\Broadcasting\Channel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class LiveMessageEvent implements ShouldBroadcast {
    use Dispatchable, SerializesModels;
    public function __construct(public Live $live, public LiveMessage $message) {}
    public function broadcastOn(): array { return [new Channel('live.'.$this->live->id)]; }
    public function broadcastAs(): string { return 'LiveMessage'; }
    public function broadcastWith(): array { return ['message' => $this->message]; }
}
