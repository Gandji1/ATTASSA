<?php
namespace App\Notifications;

use App\Models\Event;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/** Changement notable d'un événement auquel on participe : modifié, annulé (avec remboursement), rétabli, co-organisation. */
class EventChanged extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Event $event, public string $kind, public ?float $refunded = null) {}

    public function via($n): array { return ['database']; }
    public function preferenceKey(): string { return 'events'; }

    public function toArray($n): array
    {
        $t = $this->event->title;
        $msg = match ($this->kind) {
            'cancelled' => "L'événement « {$t} » est annulé." . ($this->refunded ? ' Votre billet (' . number_format($this->refunded, 0, ',', ' ') . ' XOF) a été remboursé.' : ''),
            'restored'  => "L'événement « {$t} » est rétabli.",
            'co_organizer' => "Vous êtes co-organisateur de « {$t} ».",
            default     => "L'événement « {$t} » a été modifié (date ou lieu) : vérifiez les détails.",
        };
        return ['type' => 'event_' . $this->kind, 'message' => $msg, 'event_id' => $this->event->id, 'url' => "/events/{$this->event->slug}"];
    }
}
