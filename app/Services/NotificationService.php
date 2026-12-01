<?php
namespace App\Services;
use App\Models\User;
use Illuminate\Support\Facades\Notification;

class NotificationService
{
    public function send(User $user, $notification): void
    {
        $user->notify($notification);
    }

    public function sendToMany(iterable $users, $notification): void
    {
        Notification::send($users, $notification);
    }
}
