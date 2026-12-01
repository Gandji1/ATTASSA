<?php
namespace App\Console\Commands;

use App\Jobs\EventReminderJob;
use App\Models\Event;
use Illuminate\Console\Command;

class SendEventReminders extends Command
{
    protected $signature   = 'events:send-reminders {--days=1 : Days before event}';
    protected $description = 'Send event reminders to going guests';

    public function handle(): int
    {
        $days = (int) $this->option('days');
        $targetDate = now()->addDays($days)->startOfDay();
        $endDate    = $targetDate->copy()->endOfDay();

        $events = Event::where('starts_at', '>=', $targetDate)
            ->where('starts_at', '<=', $endDate)
            ->where('is_cancelled', false)
            ->get();

        $this->info("Sending reminders for {$events->count()} events ({$days} day(s) before)...");

        foreach ($events as $event) {
            EventReminderJob::dispatch($event, $days === 7 ? '7days' : '1day');
        }

        $this->info('Done!');
        return Command::SUCCESS;
    }
}
