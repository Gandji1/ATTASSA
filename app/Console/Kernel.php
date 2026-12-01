<?php
namespace App\Console;

use App\Jobs\BirthdayReminderJob;
use App\Jobs\ProcessExpiredStoriesJob;
use App\Jobs\ProcessEphemeralMessagesJob;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    protected function schedule(Schedule $schedule): void
    {
        // Stories expirées → archive (chaque heure)
        $schedule->job(new ProcessExpiredStoriesJob)->hourly();

        // Messages éphémères expirés (toutes les 5 min)
        $schedule->job(new ProcessEphemeralMessagesJob)->everyFiveMinutes();

        // Rappels d'anniversaires (chaque jour à 8h)
        $schedule->job(new BirthdayReminderJob)->dailyAt('08:00');

        // Rappels d'événements (J-7 et J-1)
        $schedule->command('events:send-reminders --days=7')->dailyAt('09:00');
        $schedule->command('events:send-reminders --days=1')->dailyAt('09:00');

        // Nettoyage cache (hebdomadaire)
        $schedule->command('cache:prune-stale-tags')->weekly();

        // Horizon heartbeat
        $schedule->command('horizon:snapshot')->everyFiveMinutes();
    }

    protected function commands(): void
    {
        $this->load(__DIR__.'/Commands');
        require base_path('routes/console.php');
    }
}
