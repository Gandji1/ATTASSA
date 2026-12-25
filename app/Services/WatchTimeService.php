<?php
namespace App\Services;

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
     * Enregistre du temps joué. Renvoie le nombre de secondes réellement comptées.
     * @param bool $debut true si la lecture vient de démarrer (compte une lecture de plus)
     */
    public function record(Post $post, ?User $viewer, int $seconds, bool $debut = false, ?string $ip = null, ?string $agent = null): int
    {
        $seconds = max(0, min($seconds, self::MAX_PAR_ENVOI));
        if ($seconds === 0 && ! $debut) return 0;
        if ($viewer && $viewer->id === $post->user_id) return 0;   // l'auteur ne se rémunère pas lui-même

        $cle = 'wt:'.$post->id.':'.($viewer ? 'u'.$viewer->id : 'g'.sha1(($ip ?? '').'|'.($agent ?? ''))).':'.now()->toDateString();
        $deja = (int) Cache::get($cle, 0);
        $place = max(0, self::CAP_PAR_SPECTATEUR - $deja);
        $seconds = min($seconds, $place);
        if ($seconds > 0) Cache::put($cle, $deja + $seconds, now()->endOfDay()->addHour());
        if ($seconds === 0 && ! $debut) return 0;

        $kind = $post->type === 'audio' ? 'audio' : 'video';
        $ligne = MediaWatchStat::firstOrCreate(
            ['post_id' => $post->id, 'day' => now()->toDateString()],
            ['owner_id' => $post->user_id, 'kind' => $kind, 'seconds' => 0, 'member_seconds' => 0, 'plays' => 0]
        );
        $maj = ['seconds' => DB::raw('seconds + '.$seconds)];
        if ($viewer) $maj['member_seconds'] = DB::raw('member_seconds + '.$seconds);
        if ($debut)  $maj['plays'] = DB::raw('plays + 1');
        MediaWatchStat::whereKey($ligne->id)->update($maj + ['updated_at' => now()]);

        return $seconds;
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

    /** Totaux d'un créateur : vidéos, audios, minutes au total (et minutes qui comptent pour la rémunération). */
    public function totals(int $userId): array
    {
        $rows = MediaWatchStat::where('owner_id', $userId)
            ->selectRaw('kind, COALESCE(SUM(seconds),0) s, COALESCE(SUM(member_seconds),0) m, COALESCE(SUM(plays),0) p')
            ->groupBy('kind')->get()->keyBy('kind');
        $video = (int) ($rows['video']->s ?? 0);
        $audio = (int) ($rows['audio']->s ?? 0);
        $membres = (int) ($rows['video']->m ?? 0) + (int) ($rows['audio']->m ?? 0);

        return [
            'video_seconds'  => $video,
            'audio_seconds'  => $audio,
            'seconds'        => $video + $audio,
            'video_minutes'  => (int) round($video / 60),
            'audio_minutes'  => (int) round($audio / 60),
            'minutes'        => (int) round(($video + $audio) / 60),
            'member_minutes' => (int) round($membres / 60),
            'plays'          => (int) ($rows['video']->p ?? 0) + (int) ($rows['audio']->p ?? 0),
            'videos'         => (int) Post::where('user_id', $userId)->whereIn('type', ['video', 'reel'])->count(),
            'audios'         => (int) Post::where('user_id', $userId)->where('type', 'audio')->count(),
        ];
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
