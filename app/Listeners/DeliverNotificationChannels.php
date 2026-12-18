<?php

namespace App\Listeners;

use App\Jobs\SendPushNotificationJob;
use App\Mail\NotificationMail;
use App\Models\User;
use App\Services\PushService;
use App\Support\NotificationChannels;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;

/**
 * Après l'enregistrement d'une notification dans l'application (canal « database »), la transmet par e-mail et/ou push
 * selon les choix du membre (voir NotificationChannels). Un seul endroit pour toutes les classes de notification :
 * elles fournissent déjà un message et un lien dans toArray().
 */
class DeliverNotificationChannels
{
    /** Au plus un e-mail de chaque type par membre dans cette durée (minutes) : 50 commentaires ne font pas 50 e-mails. */
    public const EMAIL_WINDOW_MINUTES = 10;

    public function handle(NotificationSent $event): void
    {
        if ($event->channel !== 'database' || ! $event->notifiable instanceof User) return;

        $user = $event->notifiable;
        $n    = $event->notification;
        $key  = NotificationChannels::keyFor($n);
        $data = method_exists($n, 'toArray') ? (array) $n->toArray($user) : [];
        $texte = trim((string) ($data['message'] ?? ''));
        if ($texte === '') return;
        $lien = $this->absolute((string) ($data['url'] ?? '/notifications'));

        $dejaParMail = in_array('mail', (array) $n->via($user), true);
        if (! $dejaParMail && $key !== null && NotificationChannels::wants($user, NotificationChannels::EMAIL, $key)
            && $user->email && $user->email_verified_at
            && Cache::add("notif-mail:{$user->id}:{$key}", 1, now()->addMinutes(self::EMAIL_WINDOW_MINUTES))) {
            Mail::to($user->email)->queue(new NotificationMail($texte, $lien, NotificationChannels::unsubscribeUrl($user, $key), $key));
        }

        if (PushService::configured() && NotificationChannels::wants($user, NotificationChannels::PUSH, $key)) {
            SendPushNotificationJob::dispatch($user->id, [
                'title' => config('app.name'), 'body' => $texte, 'url' => $lien, 'tag' => $data['type'] ?? $key,
            ]);
        }
    }

    private function absolute(string $url): string
    {
        return str_starts_with($url, 'http') ? $url : url($url);
    }
}
