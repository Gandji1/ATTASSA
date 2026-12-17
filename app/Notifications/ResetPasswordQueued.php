<?php
namespace App\Notifications;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;

/** E-mail de réinitialisation du mot de passe, envoyé par la file d'attente (voir VerifyEmailQueued). */
class ResetPasswordQueued extends ResetPassword implements ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    /** @return array<int, int> */
    public function backoff(): array
    {
        return [30, 120, 600];
    }
}
