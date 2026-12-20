<?php

namespace App\Notifications;

use App\Models\Group;
use App\Models\Page;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/** Décision de l'administration sur une page ou un groupe du membre : suspension (avec motif), rétablissement, badge vérifié. */
class SpaceModerated extends Notification implements ShouldQueue
{
    use Queueable;

    /** @param 'suspended'|'restored'|'verified'|'unverified' $event */
    public function __construct(public Page|Group $space, public string $event, public ?string $reason = null) {}

    public function via($n): array { return ['database', 'broadcast']; }

    public function toArray($n): array
    {
        $isPage = $this->space instanceof Page;
        $nom = ($isPage ? 'Votre page' : 'Votre groupe')." « {$this->space->name} »";
        $msg = match ($this->event) {
            'suspended'  => "{$nom} a été suspendu".($isPage ? 'e' : '').' par l\'équipe de modération'.($this->reason ? ' : '.$this->reason : '.').' Pour la contester, répondez via le support.',
            'restored'   => "{$nom} est de nouveau en ligne.",
            'verified'   => "Bonne nouvelle : {$nom} a reçu le badge vérifié.",
            'unverified' => "Le badge vérifié de {$nom} a été retiré".($this->reason ? ' : '.$this->reason : '.'),
            default      => "Mise à jour de {$nom}.",
        };
        return ['type' => 'space_'.$this->event, 'message' => $msg, ($isPage ? 'page_id' : 'group_id') => $this->space->id,
            'url' => $isPage ? route('pages.show', $this->space) : route('groups.show', $this->space)];
    }

    public function toBroadcast($n): array { return $this->toArray($n); }
}
