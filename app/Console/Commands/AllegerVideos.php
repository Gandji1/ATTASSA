<?php

namespace App\Console\Commands;

use App\Jobs\ProcessPostVideoJob;
use App\Models\PostMedia;
use App\Services\VideoProcessor;
use Illuminate\Console\Command;

/**
 * Rattrapage : les vidéos publiées avant la version légère pèsent encore leur poids d'origine.
 * On en envoie quelques-unes à la fois dans la file « media », les plus récentes d'abord (ce sont
 * les plus regardées), sans jamais gêner le traitement des nouvelles publications.
 */
class AllegerVideos extends Command
{
    protected $signature = 'videos:alleger {--lot=3 : nombre de vidéos envoyées à ce passage}';
    protected $description = 'Recode en version légère les vidéos publiées avant ce réglage';

    public function handle(VideoProcessor $ff): int
    {
        if (! $ff->available()) return self::SUCCESS;

        $videos = PostMedia::where('type', 'video')->whereNull('allegee_at')
            ->where('created_at', '<', now()->subMinutes(30))          // les toutes récentes sont déjà dans la file
            ->where('path', 'not like', 'http%')
            ->orderByDesc('id')->limit(max(1, (int) $this->option('lot')))->get();

        foreach ($videos as $media) {
            $media->update(['allegee_at' => now()]);                   // réservée : jamais envoyée deux fois
            ProcessPostVideoJob::dispatch($media);
        }
        $this->info($videos->count().' vidéo(s) envoyée(s) au recodage.');

        return self::SUCCESS;
    }
}
