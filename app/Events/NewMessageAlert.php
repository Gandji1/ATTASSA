<?php

namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Alerte « nouveau message » envoyée au canal personnel du destinataire : elle arrive quelle que soit la page ouverte
 * (le canal de la conversation, lui, n'est écouté que par la conversation affichée). Sert à la pastille, au toast
 * et à la notification du système quand l'onglet est en arrière-plan.
 */
class NewMessageAlert implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets;

    /** @param array{conversation_id:int,message_id:int,title:string,body:string,avatar:?string,url:string} $alert */
    public function __construct(public int $userId, public array $alert) {}

    public function broadcastAs(): string { return 'NewMessageAlert'; }
    public function broadcastOn(): array { return [new PrivateChannel('user.'.$this->userId)]; }
    public function broadcastWith(): array { return ['alert' => $this->alert]; }
}
