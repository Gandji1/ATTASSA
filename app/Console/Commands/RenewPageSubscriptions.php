<?php
namespace App\Console\Commands;

use App\Models\PageSubscription;
use App\Services\PageSubscriptionService;
use Illuminate\Console\Command;

class RenewPageSubscriptions extends Command
{
    protected $signature = 'pages:renew-subscriptions';
    protected $description = 'Renouvelle les abonnements de pages arrivant à échéance (24 h) et clôt ceux qui ne peuvent pas l\'être';

    public function handle(PageSubscriptionService $service): int
    {
        $renewed = $ended = 0;
        PageSubscription::where('status', 'active')
            ->where('expires_at', '<=', now()->addDay())
            ->with(['user', 'page'])
            ->orderBy('id')
            ->chunkById(200, function ($subs) use ($service, &$renewed, &$ended) {
                foreach ($subs as $sub) {
                    try {
                        if ($service->renewOrExpire($sub)) $renewed++;
                        elseif ($sub->fresh()->status !== 'active') $ended++;
                    } catch (\Throwable $e) {
                        report($e); // un abonnement en erreur ne bloque pas les autres
                    }
                }
            });
        $this->info("$renewed abonnement(s) renouvelé(s), $ended terminé(s).");
        return self::SUCCESS;
    }
}
