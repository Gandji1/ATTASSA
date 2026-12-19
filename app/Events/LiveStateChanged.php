<?php
namespace App\Events;
use App\Models\Live;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/** Fin du live, début, invité accepté/retiré : les pages ouvertes se mettent à jour. */
class LiveStateChanged implements ShouldBroadcast {
    use Dispatchable, SerializesModels;
    public function __construct(public Live $live, public string $change, public ?int $userId = null) {}
    public function broadcastOn(): array { return [new PrivateChannel('live.'.$this->live->id)]; }
    public function broadcastAs(): string { return 'LiveState'; }
    public function broadcastWith(): array {
        $u = $this->userId ? \App\Models\User::find($this->userId) : null;
        return ['change' => $this->change, 'status' => $this->live->status, 'user_id' => $this->userId, 'user_name' => $u?->full_name];
    }
}
