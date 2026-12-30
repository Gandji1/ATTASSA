<?php
namespace App\Notifications;

use App\Models\Distinction;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/** Prévient le membre que le système vient de le mettre à l'honneur. */
class MeilleurDeLaSemaine extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public Distinction $distinction) {}

    public function via($n): array { return ['database', 'broadcast']; }

    public function toArray($n): array
    {
        return [
            'type'          => 'meilleur_membre',
            'message'       => '🏆 Vous êtes le meilleur membre de la semaine ! Votre profil est mis à l\'honneur en tête du fil.',
            'sender_id'     => $n->id,
            'sender_name'   => $n->full_name,
            'sender_avatar' => $n->avatar_url,
            'url'           => '/',
        ];
    }

    public function toBroadcast($n): array { return $this->toArray($n); }
}
