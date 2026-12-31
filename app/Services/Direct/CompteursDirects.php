<?php
namespace App\Services\Direct;

use App\Events\PostUpdated;
use App\Jobs\SignalerPublication;
use App\Models\Post;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Compteurs d'une publication (j'aime, commentaires, partages) en direct.
 * Au premier geste, l'annonce part juste après la réponse (instantané, sans ralentir celui qui a cliqué) ;
 * pendant une rafale, une seule annonce par seconde, et une dernière pour les totaux définitifs.
 */
class CompteursDirects
{
    private array $enAttente = [];

    public function signaler(int $postId): void
    {
        if (config('broadcasting.default') === 'null' || isset($this->enAttente[$postId])) return;
        $this->enAttente[$postId] = true;

        dispatch(function () use ($postId) {
            unset($this->enAttente[$postId]);
            try {
                if (Cache::add('direct:post:'.$postId, 1, 1)) {
                    $this->diffuser($postId);
                } elseif (Cache::add('direct:post:'.$postId.':suite', 1, 2)) {
                    SignalerPublication::dispatch($postId)->delay(now()->addSecond());
                }
            } catch (\Throwable $e) {
                report($e);     // le direct est un confort : il ne fait jamais échouer le geste
            }
        })->afterResponse();
    }

    public function diffuser(int $postId): void
    {
        try {
            if (! Post::whereKey($postId)->exists()) return;
            $public = Post::publicToAll()->whereKey($postId)->exists();
            PostUpdated::dispatch($postId, $public ? $this->totaux([$postId])[$postId] ?? null : null);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** @return array<int,array{r:int,c:int,s:int}> */
    public function totaux(array $ids): array
    {
        if (! $ids) return [];
        $j = DB::table('reactions')->where('reactable_type', Post::class)->whereIn('reactable_id', $ids)
            ->groupBy('reactable_id')->selectRaw('reactable_id as id, count(*) as n')->pluck('n', 'id');
        $c = DB::table('comments')->whereNull('deleted_at')->whereIn('post_id', $ids)
            ->groupBy('post_id')->selectRaw('post_id as id, count(*) as n')->pluck('n', 'id');
        $s = DB::table('posts')->whereIn('id', $ids)->pluck('shares_count', 'id');

        $out = [];
        foreach ($s as $id => $partages) {
            $out[(int) $id] = ['r' => (int) ($j[$id] ?? 0), 'c' => (int) ($c[$id] ?? 0), 's' => (int) $partages];
        }

        return $out;
    }
}
