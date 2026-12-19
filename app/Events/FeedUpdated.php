<?php
namespace App\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * « Quelque chose de nouveau est paru » (publication, annonce Marketplace). Le message ne contient AUCUN contenu : seulement
 * le type, l'identifiant et l'auteur. Chaque navigateur demande ensuite au serveur ce qu'il a le droit de voir
 * (/feed/fresh, /marketplace/fresh), donc la confidentialité reste appliquée par les règles habituelles.
 */
class FeedUpdated implements ShouldBroadcast
{
    use Dispatchable, InteractsWithSockets;

    /** @param string $kind post|listing   @param string|null $scope group:ID | page:ID | user:ID */
    public function __construct(public string $kind, public int $id, public int $authorId, public ?string $scope = null) {}

    public function broadcastOn(): array { return [new PrivateChannel('feed')]; }
    public function broadcastAs(): string { return 'FeedUpdated'; }
    public function broadcastWith(): array { return ['kind' => $this->kind, 'id' => $this->id, 'author_id' => $this->authorId, 'scope' => $this->scope]; }
}
