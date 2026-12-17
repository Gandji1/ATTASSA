<?php
namespace App\Events;
use App\Models\Live;
use App\Models\LiveMessage;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class LiveMessageEvent implements ShouldBroadcast {
    use Dispatchable, SerializesModels;
    public function __construct(public Live $live, public LiveMessage $message) {}
    public function broadcastOn(): array { return [new PrivateChannel('live.'.$this->live->id)]; }
    public function broadcastAs(): string { return 'LiveMessage'; }
    public function broadcastWith(): array { return ['message' => static::payload($this->message)]; }

    /** Données publiques d'un message (jamais le modèle utilisateur complet). */
    public static function payload(LiveMessage $m): array
    {
        $m->loadMissing('user');
        return [
            'id' => $m->id, 'content' => $m->content, 'created_at' => $m->created_at?->toIso8601String(),
            'user' => ['id' => $m->user->id, 'first_name' => $m->user->first_name, 'name' => $m->user->full_name, 'avatar' => $m->user->avatar_url],
        ];
    }
}
