<?php
namespace App\Notifications;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;

/** Suspension ou bannissement : envoyé par e-mail (le membre ne peut plus ouvrir l'application) avec le lien de recours. */
class UserBanned extends Notification implements ShouldQueue
{
    use Queueable;
    public function __construct(public string $reason, public ?Carbon $until = null) {}
    public function via($n): array { return ['mail', 'database']; }
    private function duree(): string { return $this->until ? "jusqu'au {$this->until->format('d/m/Y H:i')}" : 'définitivement'; }
    public function toMail($n): MailMessage
    {
        return (new MailMessage)->subject('Votre compte a été suspendu')
            ->line("Votre compte a été suspendu {$this->duree()}.")->line("Motif : {$this->reason}")
            ->line('Si vous pensez qu\'il s\'agit d\'une erreur, vous pouvez déposer un recours.')
            ->action('Faire un recours', route('appeals.guest'));
    }
    public function toArray($n): array { return ['type' => 'user_banned', 'message' => "Votre compte a été suspendu {$this->duree()}. Motif : {$this->reason}", 'url' => route('appeals.index')]; }
}
