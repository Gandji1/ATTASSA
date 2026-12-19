<?php
namespace App\Console\Commands;

use App\Models\Event;
use App\Services\EventTicketService;
use Illuminate\Console\Command;

class SettleEventTickets extends Command
{
    protected $signature = 'events:settle-tickets';
    protected $description = 'Reverse aux organisateurs les billets payés des événements commencés (commission déduite)';

    public function handle(EventTicketService $service): int
    {
        $total = 0;
        Event::withTrashed()->where('is_cancelled', false)->where('starts_at', '<=', now())
            ->whereIn('id', fn ($q) => $q->select('event_id')->from('event_guests')->where('ticket_paid', true)->whereNull('ticket_settled_at')->whereNull('ticket_refunded_at'))
            ->with('organizer')->chunkById(100, function ($events) use ($service, &$total) {
                foreach ($events as $e) {
                    try { $total += $service->settle($e); } catch (\Throwable $ex) { report($ex); }
                }
            });
        $this->info("$total billet(s) reversé(s) aux organisateurs.");
        return self::SUCCESS;
    }
}
