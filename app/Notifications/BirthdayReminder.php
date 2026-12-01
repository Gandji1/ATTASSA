<?php
namespace App\Notifications;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

class BirthdayReminder extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public User $birthdayUser) {}

    public function via($n): array { return ['database', 'broadcast']; }

    public function toArray($n): array
    {
        $age = $this->birthdayUser->birth_date?->age;
        return [
            'type'        => 'birthday_reminder',
            'message'     => "🎂 C'est l'anniversaire de {$this->birthdayUser->full_name}" . ($age ? " ({$age} ans)" : '') . " aujourd'hui !",
            'sender_id'   => $this->birthdayUser->id,
            'sender_name' => $this->birthdayUser->full_name,
            'sender_avatar'=> $this->birthdayUser->avatar_url,
            'url'         => "/{$this->birthdayUser->username}",
        ];
    }

    public function toBroadcast($n): array { return $this->toArray($n); }
}
