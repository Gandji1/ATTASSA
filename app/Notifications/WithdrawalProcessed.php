<?php
namespace App\Notifications;

use App\Models\WithdrawalRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

class WithdrawalProcessed extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public WithdrawalRequest $withdrawal) {}

    public function via($n): array { return ['database']; }

    public function toArray($n): array
    {
        $montant = number_format((float) $this->withdrawal->net_amount, 0, ',', ' ').' XOF';
        $message = $this->withdrawal->status === 'paid'
            ? "✅ Votre retrait de {$montant} a été envoyé."
            : "❌ Votre retrait de {$montant} a été refusé et remboursé : {$this->withdrawal->rejection_reason}";

        return ['type' => 'withdrawal_processed', 'message' => $message, 'withdrawal_id' => $this->withdrawal->id, 'url' => '/wallet'];
    }
}
