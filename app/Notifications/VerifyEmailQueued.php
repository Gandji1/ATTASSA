<?php
namespace App\Notifications;

use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * E-mail de vérification d'adresse, envoyé par la file d'attente : si le
 * fournisseur d'e-mails est lent ou en panne, l'inscription n'échoue pas
 * et l'envoi est retenté.
 */
class VerifyEmailQueued extends VerifyEmail implements ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    /** @return array<int, int> Secondes d'attente avant chaque nouvelle tentative. */
    public function backoff(): array
    {
        return [30, 120, 600];
    }
}
