<?php
namespace App\Services;

use App\Models\Live;
use App\Models\LiveWatchStat;
use App\Models\MediaWatchStat;
use App\Models\Post;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Temps de visionnage et d'écoute.
 *
 * Le navigateur envoie, toutes les vingt secondes et quand on quitte la page, le temps réellement joué
 * (lecture en cours, onglet visible). Le serveur l'agrège par publication et par jour.
 *
 * Trois garde-fous, parce que ces minutes ouvrent droit à de l'argent :
 *  • le temps de l'auteur sur son propre contenu ne compte jamais ;
 *  • une personne ne peut pas créditer plus de `cap_per_viewer` secondes par jour sur une même publication ;
 *  • le temps des visiteurs sans compte est enregistré (statistiques) mais séparé du temps des membres,
 *    et seul celui des membres sert au programme de rémunération.
 */
class WatchTimeService
{
    /** Au plus ce nombre de secondes par envoi (le navigateur envoie toutes les 20 s). */
    public const MAX_PAR_ENVOI = 900;
    /** Au plus ce nombre de secondes par personne, par publication et par jour (2 heures). */
    public const CAP_PAR_SPECTATEUR = 7200;

    /**
     * Enregistre du temps joué sur une publication. Renvoie le nombre de secondes réellement comptées.
     * @param bool $debut true si la lecture vient de démarrer (compte une lecture de plus)
     */
    public function record(Post $post, ?User $viewer, int $seconds, bool $debut = false, ?string $ip = null, ?string $agent = null): int
    {
        if ($viewer && $viewer->id === $post->user_id) return 0;   // l'auteur ne se rémunère pas lui-même
        $seconds = $this->plafonner('p'.$post->id, $viewer, $seconds, $debut, $ip, $agent);
        if ($seconds === 0 && ! $debut) return 0;

        $ligne = MediaWatchStat::firstOrCreate(
            ['post_id' => $post->id, 'day' => now()->toDateString()],
            ['owner_id' => $post->user_id, 'kind' => $post->type === 'audio' ? 'audio' : 'video', 'seconds' => 0, 'member_seconds' => 0, 'plays' => 0]
        );
        $this->ajouter(MediaWatchStat::whereKey($ligne->id), $viewer, $seconds, $debut);
        return $seconds;
    }

    /** Même chose pour la rediffusion d'un live. */
    public function recordLive(Live $live, ?User $viewer, int $seconds, bool $debut = false, ?string $ip = null, ?string $agent = null): int
    {
        if ($viewer && $viewer->id === $live->user_id) return 0;
        $seconds = $this->plafonner('l'.$live->id, $viewer, $seconds, $debut, $ip, $agent);
        if ($seconds === 0 && ! $debut) return 0;

        $ligne = LiveWatchStat::firstOrCreate(
            ['live_id' => $live->id, 'day' => now()->toDateString()],
            ['owner_id' => $live->user_id, 'seconds' => 0, 'member_seconds' => 0, 'plays' => 0]
        );
        $this->ajouter(LiveWatchStat::whereKey($ligne->id), $viewer, $seconds, $debut);
        return $seconds;
    }

    /** Ramène le temps annoncé dans les limites : par envoi, puis par personne, contenu et jour. */
    private function plafonner(string $contenu, ?User $viewer, int $seconds, bool $debut, ?string $ip, ?string $agent): int
    {
        $seconds = max(0, min($seconds, self::MAX_PAR_ENVOI));
        if ($seconds === 0) return 0;
        $cle = 'wt:'.$contenu.':'.($viewer ? 'u'.$viewer->id : 'g'.sha1(($ip ?? '').'|'.($agent ?? ''))).':'.now()->toDateString();
        $deja = (int) Cache::get($cle, 0);
        $seconds = min($seconds, max(0, self::CAP_PAR_SPECTATEUR - $deja));
        if ($seconds > 0) Cache::put($cle, $deja + $seconds, now()->endOfDay()->addHour());
        return $seconds;
    }

    private function ajouter($ligne, ?User $viewer, int $seconds, bool $debut): void
    {
        $maj = ['seconds' => DB::raw('seconds + '.$seconds)];
        if ($viewer) $maj['member_seconds'] = DB::raw('member_seconds + '.$seconds);
        if ($debut)  $maj['plays'] = DB::raw('plays + 1');
        $ligne->update($maj + ['updated_at' => now()]);
    }

    /** Temps d'une publication : secondes, lectures, moyenne par lecture. */
    public function forPost(int $postId): array
    {
        $r = MediaWatchStat::where('post_id', $postId)
            ->selectRaw('COALESCE(SUM(seconds),0) s, COALESCE(SUM(member_seconds),0) m, COALESCE(SUM(plays),0) p')->first();
        $s = (int) ($r->s ?? 0); $p = (int) ($r->p ?? 0);
        return [
            'seconds'        => $s,
            'minutes'        => (int) round($s / 60),
            'member_seconds' => (int) ($r->m ?? 0),
            'plays'          => $p,
            'avg_seconds'    => $p > 0 ? (int) round($s / $p) : 0,
        ];
    }

    /**
     * Totaux d'un créateur, tous ses contenus confondus (anciens compris) : vidéos, reels et rediffusions de lives
     * d'un côté, audios de l'autre. Les vues existent depuis le début ; les durées et lectures, depuis leur mesure.
     */
    public function totals(int $userId): array
    {
        $rows = MediaWatchStat::where('owner_id', $userId)
            ->selectRaw('kind, COALESCE(SUM(seconds),0) s, COALESCE(SUM(member_seconds),0) m, COALESCE(SUM(plays),0) p')
            ->groupBy('kind')->get()->keyBy('kind');
        $lives = LiveWatchStat::where('owner_id', $userId)
            ->selectRaw('COALESCE(SUM(seconds),0) s, COALESCE(SUM(member_seconds),0) m, COALESCE(SUM(plays),0) p')->first();

        $video = (int) ($rows['video']->s ?? 0) + (int) $lives->s;
        $audio = (int) ($rows['audio']->s ?? 0);
        $membres = (int) ($rows['video']->m ?? 0) + (int) ($rows['audio']->m ?? 0) + (int) $lives->m;

        // Vues des publications qui contiennent une vidéo (ou un audio). Un ancien reel peut n'avoir été compté
        // que sur sa fiche « reel » : on retient le plus grand des deux compteurs, sans les additionner.
        $vues = function (string $type) use ($userId) {
            $post = '(posts.views_count + posts.guest_views_count)';
            return (int) Post::query()->where('posts.user_id', $userId)
                ->whereHas('media', fn ($m) => $m->where('type', $type))
                ->leftJoin('reels', 'reels.post_id', '=', 'posts.id')
                ->sum(DB::raw("CASE WHEN COALESCE(reels.views_count,0) > {$post} THEN reels.views_count ELSE {$post} END"));
        };
        $videoVues = $vues('video') + (int) Live::where('user_id', $userId)->sum('replay_views');
        $audioVues = $vues('audio');

        return [
            'video_seconds'  => $video,
            'audio_seconds'  => $audio,
            'seconds'        => $video + $audio,
            'video_minutes'  => (int) round($video / 60),
            'audio_minutes'  => (int) round($audio / 60),
            'minutes'        => (int) round(($video + $audio) / 60),
            'member_minutes' => (int) round($membres / 60),
            'video_plays'    => (int) ($rows['video']->p ?? 0) + (int) $lives->p,
            'audio_plays'    => (int) ($rows['audio']->p ?? 0),
            'plays'          => (int) ($rows['video']->p ?? 0) + (int) ($rows['audio']->p ?? 0) + (int) $lives->p,
            'video_views'    => $videoVues,
            'audio_views'    => $audioVues,
            'videos'         => (int) Post::where('user_id', $userId)->whereIn('type', ['video', 'reel'])->count(),
            'audios'         => (int) Post::where('user_id', $userId)->where('type', 'audio')->count(),
            'since'          => $this->since(),
        ];
    }

    /** Date depuis laquelle les durées sont mesurées (première mesure enregistrée). */
    public function since(): ?string
    {
        $jour = Cache::remember('watch:since', 600, fn () => (string) (MediaWatchStat::min('day') ?? ''));
        return $jour !== '' ? \Illuminate\Support\Carbon::parse($jour)->translatedFormat('j F Y') : null;
    }

    /**
     * Pour les cartes de SES publications : durée et lectures de chacune, et ses totaux.
     * Calculé une seule fois par page, même s'il y a cinquante cartes.
     */
    public function pourCartes(int $userId): array
    {
        $attributs = request()->attributes;
        if (! $attributs->has('watch.cartes.'.$userId)) {
            $parPost = MediaWatchStat::where('owner_id', $userId)
                ->selectRaw('post_id, SUM(seconds) s, SUM(plays) p')->groupBy('post_id')->get()
                ->mapWithKeys(fn ($r) => [(int) $r->post_id => ['seconds' => (int) $r->s, 'plays' => (int) $r->p]])->all();
            $attributs->set('watch.cartes.'.$userId, ['posts' => $parPost, 'totaux' => $this->totals($userId)]);
        }
        return $attributs->get('watch.cartes.'.$userId);
    }

    /** Durée et lectures de la rediffusion d'un live. */
    public function forLive(int $liveId): array
    {
        $r = LiveWatchStat::where('live_id', $liveId)->selectRaw('COALESCE(SUM(seconds),0) s, COALESCE(SUM(plays),0) p')->first();
        return ['seconds' => (int) $r->s, 'plays' => (int) $r->p];
    }

    /** « 1 h 05 », « 12 min », « 45 s » : une durée lisible par tout le monde. */
    public static function humain(int $seconds): string
    {
        if ($seconds < 60) return $seconds.' s';
        $m = (int) round($seconds / 60);
        if ($m < 60) return $m.' min';
        return intdiv($m, 60).' h '.str_pad((string) ($m % 60), 2, '0', STR_PAD_LEFT);
    }
}
