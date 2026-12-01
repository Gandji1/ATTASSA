<?php
namespace App\Jobs;

use App\Models\Event;
use App\Models\EventGuest;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class EventReminderJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(public Event $event, public string $reminderType) {}

    public function handle(): void
    {
        $guests = $this->event->guests()
            ->where('status', 'going')
            ->with('user')
            ->get();

        $label = match($this->reminderType) {
            '7days' => "dans 7 jours",
            '1day'  => "demain",
            '1hour' => "dans 1 heure",
            default => "bientôt",
        };

        foreach ($guests as $guest) {
            $guest->user->notify(new \App\Notifications\EventReminder($this->event, $label));
        }
    }
}
