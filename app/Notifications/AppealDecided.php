<?php
namespace App\Notifications;
use App\Models\Appeal;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class AppealDecided extends Notification implements ShouldQueue
{
    use Queueable;
    public function __construct(public Appeal $appeal) {}
    public function via($n): array { return ['mail', 'database']; }
    private function texte(): string
    {
        return $this->appeal->status === 'accepted'
            ? 'Votre recours a été accepté : la sanction est levée.'
            : 'Votre recours a été examiné et refusé.';
    }
    public function toMail($n): MailMessage
    {
        $m = (new MailMessage)->subject('Réponse à votre recours')->line($this->texte());
        if ($this->appeal->admin_response) $m->line('Message de la modération : '.$this->appeal->admin_response);
        return $m->action($this->appeal->status === 'accepted' ? 'Se connecter' : 'Voir mes recours', $this->appeal->status === 'accepted' ? route('auth.login') : route('appeals.index'));
    }
    public function toArray($n): array
    {
        return ['type' => 'appeal_decided', 'message' => $this->texte().($this->appeal->admin_response ? ' '.$this->appeal->admin_response : ''), 'appeal_id' => $this->appeal->id, 'url' => route('appeals.index')];
    }
}
