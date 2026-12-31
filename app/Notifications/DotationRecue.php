<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

class DotationRecue extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $amount) {}

    public function via($n): array { return ['database']; }

    public function preferenceKey(): string { return 'payments'; }

    public function toArray($n): array
    {
        return [
            'type'    => 'money_received',
            'message' => '🎁 Bienvenue ! Attasa vous offre '.number_format($this->amount, 0, ',', ' ').' XOF pour vos cadeaux, stickers et boosts.',
            'amount'  => $this->amount,
            'url'     => '/wallet',
        ];
    }
}
