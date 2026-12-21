<?php

namespace App\Console\Commands;

use App\Models\Event;
use App\Models\Job;
use App\Models\PageReview;
use App\Services\FeedAnnouncementService;
use Illuminate\Console\Command;

/** Reprend dans le fil les offres, avis et événements récents publiés avant l'arrivée de cette fonction. */
class FeedAnnoncesRattrapage extends Command
{
    protected $signature = 'feed:annonces-rattrapage {--days=30 : Ancienneté maximale des objets repris}';
    protected $description = 'Ajoute au fil les emplois, avis et événements récents (les annonces Marketplace n\'y vont que boostées) qui n\'y figurent pas encore';

    public function handle(FeedAnnouncementService $service): int
    {
        $since = now()->subDays((int) $this->option('days'));
        $n = 0;
        $sources = [
            Job::query()->open(),
            PageReview::query(),
            Event::query()->where('starts_at', '>=', now()->subDay()),
        ];
        foreach ($sources as $q) {
            $q->where('created_at', '>=', $since)->orderBy('id')->chunkById(200, function ($rows) use ($service, &$n) {
                foreach ($rows as $row) {
                    if (\App\Models\Post::where('attachable_type', $row::class)->where('attachable_id', $row->getKey())->exists()) continue;
                    try { if ($service->publish($row, true)) $n++; } catch (\Throwable $e) { report($e); }
                }
            });
        }
        $this->info("{$n} carte(s) ajoutée(s) au fil.");
        return self::SUCCESS;
    }
}
