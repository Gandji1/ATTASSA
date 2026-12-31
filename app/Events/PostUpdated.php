<?php
namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * « Les compteurs de cette publication ont bougé » : les navigateurs qui l'affichent se mettent à jour aussitôt.
 * Les totaux ne voyagent que pour une publication PUBLIQUE ; pour les autres, seul le numéro part et chaque navigateur
 * demande ce qu'il a le droit de voir (/posts/compteurs), où les règles de confidentialité s'appliquent.
 */
class PostUpdated implements ShouldBroadcastNow
{
    use Dispatchable;

    /** @param array{r:int,c:int,s:int}|null $totaux */
    public function __construct(public int $id, public ?array $totaux = null) {}

    public function broadcastOn(): array { return [new PrivateChannel('feed')]; }
    public function broadcastAs(): string { return 'PostUpdated'; }
    public function broadcastWith(): array { return ['id' => $this->id] + ($this->totaux ?? []); }
}
