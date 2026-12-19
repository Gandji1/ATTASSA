<?php
namespace App\Console\Commands;

use App\Services\Ads\AdService;
use Illuminate\Console\Command;

class SettleAds extends Command
{
    protected $signature = 'ads:settle';
    protected $description = 'Clôture les campagnes et boosts terminés ou épuisés et rembourse le budget non dépensé';

    public function handle(AdService $ads): int
    {
        $this->info($ads->settleFinished().' campagne(s)/boost(s) clôturé(s).');
        return self::SUCCESS;
    }
}
