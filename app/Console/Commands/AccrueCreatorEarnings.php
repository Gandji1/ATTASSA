<?php
namespace App\Console\Commands;

use App\Services\CreatorEarningsService;
use Illuminate\Console\Command;

class AccrueCreatorEarnings extends Command
{
    protected $signature = 'creator:accrue';
    protected $description = 'Verse sur les portefeuilles les gains des créateurs (vues Reels et Watch)';

    public function handle(CreatorEarningsService $service): int
    {
        $activated = $service->activateEligible();
        $total = $service->accrueAll();
        $this->info("$activated programme(s) activé(s) ; ".number_format($total, 2, ',', ' ').' XOF versés.');
        return self::SUCCESS;
    }
}
