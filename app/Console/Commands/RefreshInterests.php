<?php

namespace App\Console\Commands;

use App\Services\Ads\InterestClassifier;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Devine les centres d'intérêt des membres d'après ce qu'ils ont regardé ces 30 derniers jours :
 * publication vue = 1 point, aimée / commentée / enregistrée = 3 points, pour chaque intérêt reconnu dans son texte.
 * Seuls les membres qui ont accepté la publicité personnalisée sont analysés ; les autres n'ont aucune ligne.
 */
class RefreshInterests extends Command
{
    protected $signature = 'interests:refresh {--days=30}';
    protected $description = 'Recalcule les centres d\'intérêt déduits de l\'activité des membres (publicité personnalisée acceptée)';

    public function handle(): int
    {
        $since = now()->subDays((int) $this->option('days'));
        $min = (int) config('targeting.inferred_min_score');
        $users = 0;

        // Les membres qui ont retiré leur consentement perdent leurs intérêts déduits
        DB::table('user_interests')->whereIn('user_id', fn ($q) => $q->select('id')->from('users')->where(fn ($w) => $w->whereNull('ad_personalization')->orWhere('ad_personalization', false)))->delete();

        DB::table('users')->where('ad_personalization', true)->where('is_active', true)->orderBy('id')->select('id')->chunkById(300, function ($chunk) use ($since, &$users) {
            $ids = $chunk->pluck('id')->all();
            $weights = [];   // user_id => [post_id => poids]
            $add = function ($rows, int $w) use (&$weights) { foreach ($rows as $r) $weights[$r->user_id][$r->post_id] = max($weights[$r->user_id][$r->post_id] ?? 0, $w); };
            $add(DB::table('post_impressions')->whereIn('user_id', $ids)->where('day', '>=', $since->toDateString())->get(['user_id', 'post_id']), 1);
            $add(DB::table('reactions')->whereIn('user_id', $ids)->where('reactable_type', 'App\\Models\\Post')->where('created_at', '>=', $since)->get(['user_id', 'reactable_id as post_id']), 3);
            $add(DB::table('comments')->whereIn('user_id', $ids)->where('created_at', '>=', $since)->get(['user_id', 'post_id']), 3);
            $add(DB::table('saved_posts')->whereIn('user_id', $ids)->where('created_at', '>=', $since)->get(['user_id', 'post_id']), 3);

            $postIds = collect($weights)->flatMap(fn ($p) => array_keys($p))->unique()->values();
            $topics = [];   // post_id => [interêts]
            foreach ($postIds->chunk(500) as $part) {
                foreach (DB::table('posts')->whereIn('id', $part)->get(['id', 'content']) as $p) $topics[$p->id] = InterestClassifier::classify($p->content);
            }

            foreach ($ids as $uid) {
                $score = [];
                foreach ($weights[$uid] ?? [] as $pid => $w) foreach ($topics[$pid] ?? [] as $k) $score[$k] = ($score[$k] ?? 0) + $w;
                DB::table('user_interests')->where('user_id', $uid)->delete();
                if ($score) {
                    DB::table('user_interests')->insert(collect($score)->map(fn ($s, $k) => ['user_id' => $uid, 'interest' => $k, 'score' => $s, 'updated_at' => now()])->values()->all());
                    $users++;
                }
                Cache::forget('audience-profile:'.$uid);
            }
        });
        $this->info("Centres d'intérêt recalculés pour {$users} membre(s).");
        return self::SUCCESS;
    }
}
