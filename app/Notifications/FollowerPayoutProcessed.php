<?php
namespace App\Notifications;

use App\Models\FollowerPayoutRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

/** Prévient le créateur de la décision prise sur ses gains d'abonnés. */
class FollowerPayoutProcessed extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public FollowerPayoutRequest $demande) {}

    public function via($n): array { return ['database', 'broadcast']; }

    public function toArray($n): array
    {
        $montant = number_format((float) $this->demande->amount, 0, ',', ' ');
        return [
            'type'          => 'gains_abonnes',
            'message'       => $this->demande->status === 'approved'
                ? "Vos gains d'abonnés sont validés : $montant XOF ont été ajoutés à votre portefeuille."
                : "Votre demande de gains d'abonnés ($montant XOF) a été refusée : ".$this->demande->reason,
            'sender_id'     => $n->id,
            'sender_name'   => $n->full_name,
            'sender_avatar' => $n->avatar_url,
            'url'           => '/creator',
        ];
    }

    public function toBroadcast($n): array { return $this->toArray($n); }
}
