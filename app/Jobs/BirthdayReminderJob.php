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
        // Trouver tous les utilisateurs qui ont leur anniversaire aujourd'hui
        $birthdayUsers = User::whereNotNull('birth_date')
            ->whereMonth('birth_date', now()->month)
            ->whereDay('birth_date', now()->day)
            ->where('is_active', true)
            ->get();

        foreach ($birthdayUsers as $birthdayUser) {
            // Notifier leurs amis
            $friends = $birthdayUser->friends()->get();
            foreach ($friends as $friend) {
                // Ne pas envoyer si le paramètre est désactivé
                $friend->notify(new \App\Notifications\BirthdayReminder($birthdayUser));
            }
        }
    }
}
