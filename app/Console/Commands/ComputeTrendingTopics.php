<?php
namespace App\Console\Commands;

use App\Models\Post;
use App\Models\TrendingTopic;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ComputeTrendingTopics extends Command
{
    protected $signature = 'hashtags:trending {--hours=24 : fenêtre d\'observation} {--limit=20}';
    protected $description = 'Calcule les hashtags tendance (publications publiques récentes) et met à jour la table des tendances';

    public function handle(): int
    {
        $since = now()->subHours(max(1, (int) $this->option('hours')));
        $rows = DB::table('hashtaggables as h')
            ->join('hashtags', 'hashtags.id', '=', 'h.hashtag_id')
            ->join('posts', 'posts.id', '=', 'h.hashtaggable_id')
            ->where('h.hashtaggable_type', (new Post)->getMorphClass())
            ->where('posts.privacy', 'public')
            ->whereNull('posts.deleted_at')
            ->where('posts.created_at', '>=', $since)
            ->where(fn ($q) => $q->whereNull('posts.published_at')->orWhere('posts.published_at', '<=', now()))
            ->groupBy('hashtags.name')
            ->select('hashtags.name', DB::raw('count(distinct posts.id) as total'))
            ->orderByDesc('total')->orderBy('hashtags.name')
            ->limit(max(1, (int) $this->option('limit')))
            ->get();

        DB::transaction(function () use ($rows) {
            $names = $rows->pluck('name')->all();
            TrendingTopic::where('type', 'hashtag')->whereNotIn('topic', $names)->delete();
            foreach ($rows as $r) {
                $t = TrendingTopic::firstOrNew(['topic' => $r->name, 'type' => 'hashtag']);
                $t->count = $r->total;
                if (! $t->exists || $r->total >= $t->count) $t->peaked_at = now();
                $t->save();
            }
        });

        $this->info($rows->count().' tendance(s) calculée(s).');
        return self::SUCCESS;
    }
}
