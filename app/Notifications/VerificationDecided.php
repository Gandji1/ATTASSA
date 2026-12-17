<?php
namespace App\Notifications;

use App\Models\VerificationRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

class VerificationDecided extends Notification implements ShouldQueue
{
    use Queueable;
    public function __construct(public VerificationRequest $request) {}
    public function via($n): array { return ['database']; }
    public function toArray($n): array
    {
        $ok = $this->request->status === 'approved';
        return ['type' => 'verification', 'url' => '/verification',
            'message' => $ok ? 'Félicitations ! Votre compte est maintenant vérifié ✔️'
                             : 'Votre demande de vérification a été refusée.'.($this->request->admin_note ? ' Motif : '.$this->request->admin_note : '')];
    }
}
