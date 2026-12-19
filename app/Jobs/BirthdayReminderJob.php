<?php
namespace App\Jobs;

use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class BirthdayReminderJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function handle(): void
    {
        // Tous les membres actifs dont c'est l'anniversaire aujourd'hui
        User::birthdayOn(now())->where('is_active', true)->where('is_banned', false)
            ->each(function (User $birthdayUser) {
                // Notifier leurs amis (un blocage dans un sens ou l'autre coupe le rappel)
                foreach ($birthdayUser->friends()->get() as $friend) {
                    if ($friend->isBlockedWith($birthdayUser)) continue;
                    $friend->notify(new \App\Notifications\BirthdayReminder($birthdayUser));
                }
            });
    }
}
