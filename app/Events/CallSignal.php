<?php
namespace App\Events;
use App\Models\Call;
use App\Models\User;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class CallSignal implements ShouldBroadcast {
    use Dispatchable, SerializesModels;
    public function __construct(public Call $call, public User $sender, public array $signal) {}
    public function broadcastOn(): array { return [new PrivateChannel('call.'.$this->call->id)]; }
    public function broadcastWith(): array { return ['signal'=>$this->signal,'sender_id'=>$this->sender->id]; }
}
