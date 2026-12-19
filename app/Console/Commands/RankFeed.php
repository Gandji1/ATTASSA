<?php
namespace App\Console\Commands;

use App\Services\Ranking\EngagementRanker;
use Illuminate\Console\Command;

class RankFeed extends Command
{
    protected $signature = 'feed:rank {--days=30 : fenêtre des publications recalculées}';
    protected $description = 'Recalcule le score d\'engagement des publications récentes (classement du fil)';

    public function handle(EngagementRanker $ranker): int
    {
        $n = $ranker->refreshRecent((int) $this->option('days'));
        $this->info("{$n} publication(s) recalculée(s).");
        return self::SUCCESS;
    }
}
