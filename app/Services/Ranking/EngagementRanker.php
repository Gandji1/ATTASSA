<?php
namespace App\Services\Ranking;

use App\Models\Post;
use App\Support\Sql;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Classement par engagement.
 *
 *  • Score d'une publication (`posts.hot_score`, recalculé après chaque interaction puis toutes les 5 minutes) :
 *      (j'aime + 3×commentaires + 5×partages + 3×enregistrements + ln(1+vues) + vitesse des 3 dernières heures)
 *      × (1 + 0,8×controverse + 0,5×surprise)
 *    – controverse : part de commentaires « vifs » et de réactions négatives, pondérée par le volume ;
 *    – surprise : part de réactions « wow » / « grr » / « haha », pondérée par le volume. Ce qui étonne remonte.
 *  • Rang dans le fil, au moment de la lecture : (score + 1) / (âge en heures + 2)^1,5 — le temps fait redescendre,
 *    les interactions font remonter ; ×1,6 pour mes proches ; ma publication toute fraîche est mise en tête.
 */
class EngagementRanker
{
    public const GRAVITY = 1.5;
    public const CIRCLE_BOOST = 1.6;
    /** Score minimum pour qu'une publication publique d'un inconnu soit proposée dans mon fil (découverte). */
    public const DISCOVERY_MIN = 8;

    /** Recalcule le score d'un lot de publications en une seule requête. */
    public function refresh(array $postIds): int
    {
        $ids = array_values(array_unique(array_map('intval', $postIds)));
        if (! $ids) return 0;
        $in = implode(',', $ids);
        $postType = Post::class;

        // Écrit pour PostgreSQL (production) comme pour MySQL/MariaDB (poste local) :
        // pas de « COUNT(*) FILTER », pas de « ::float », pas d'« INTERVAL '3 hours' ».
        $recent = now()->subHours(3)->toDateTimeString();
        $vif    = Sql::countIf('created_at > ?');
        $negs   = Sql::countIf("type IN ('angry','sad')");
        $surp   = Sql::countIf("type IN ('wow','angry','haha')");
        $chauds = Sql::countIf('heat >= 0.5');
        $attente = Sql::countIf("status = 'pending'");
        $traites = Sql::countIf("status = 'resolved'");

        $calcul = "
            SELECT x.id,
                   (x.eng + x.vel) * (1 + 0.8 * x.ctr + 0.5 * x.sur) * x.pen AS hot, x.ctr, x.sur
            FROM (
                SELECT p.id,
                    COALESCE(r.n,0) + 3*COALESCE(c.n,0) + 5*COALESCE(p.shares_count,0) + 3*COALESCE(sv.n,0) + LN(1 + COALESCE(p.views_count,0)) AS eng,
                    2*COALESCE(r.n3,0) + 4*COALESCE(c.n3,0) AS vel,
                    -- Les COALESCE autour de chaque division sont indispensables : sans commentaire
                    -- ni réaction, « / NULLIF(n,0) » vaut NULL. PostgreSQL ignore alors le NULL dans
                    -- LEAST et renvoyait 1,0, c'est-à-dire la controverse et la surprise MAXIMALES pour
                    -- une publication que personne n'a touchée ; MySQL, lui, refusait d'écrire NULL.
                    LEAST(1.0, COALESCE(0.7 * (".Sql::asFloat('COALESCE(c.hot,0)')." / NULLIF(c.n,0)) * LEAST(1.0, COALESCE(c.n,0) / 6.0), 0)
                             + COALESCE(0.3 * (".Sql::asFloat('COALESCE(r.neg,0)')." / NULLIF(r.n,0)) * LEAST(1.0, COALESCE(r.n,0) / 8.0), 0)) AS ctr,
                    LEAST(1.0, COALESCE((".Sql::asFloat('COALESCE(r.surp,0)')." / NULLIF(r.n,0)) * LEAST(1.0, COALESCE(r.n,0) / 8.0), 0)) AS sur,
                    -- publications signalées et pas encore examinées : on ne les pousse pas (×0,3) ; classées « résolues » : ×0,1
                    CASE WHEN COALESCE(rp.pend,0) > 0 THEN 0.3 WHEN COALESCE(rp.done,0) > 0 THEN 0.1 ELSE 1.0 END AS pen
                FROM posts p
                LEFT JOIN (SELECT reactable_id AS id, COUNT(*) AS n, {$vif} AS n3, {$negs} AS neg, {$surp} AS surp
                           FROM reactions WHERE reactable_type = ? AND reactable_id IN ($in) GROUP BY reactable_id) r ON r.id = p.id
                LEFT JOIN (SELECT post_id AS id, COUNT(*) AS n, {$vif} AS n3, {$chauds} AS hot
                           FROM comments WHERE deleted_at IS NULL AND post_id IN ($in) GROUP BY post_id) c ON c.id = p.id
                LEFT JOIN (SELECT post_id AS id, COUNT(*) AS n FROM saved_posts WHERE post_id IN ($in) GROUP BY post_id) sv ON sv.id = p.id
                LEFT JOIN (SELECT reportable_id AS id, {$attente} AS pend, {$traites} AS done
                           FROM reports WHERE reportable_type = ? AND reportable_id IN ($in) GROUP BY reportable_id) rp ON rp.id = p.id
                WHERE p.id IN ($in)
            ) x";

        // Les deux moteurs écrivent la mise à jour jointe différemment.
        $sql = Sql::isPostgres()
            ? "UPDATE posts SET hot_score = s.hot, controversy = s.ctr, surprise = s.sur, ranked_at = NOW() FROM ({$calcul}) s WHERE posts.id = s.id"
            : "UPDATE posts JOIN ({$calcul}) s ON s.id = posts.id SET posts.hot_score = s.hot, posts.controversy = s.ctr, posts.surprise = s.sur, posts.ranked_at = NOW()";

        // L'ordre des paramètres suit celui des « ? » : réactions (date, type), commentaires (date), signalements (type).
        return DB::affectingStatement($sql, [$recent, $postType, $recent, $postType]);
    }

    /** Toutes les publications récentes (30 jours) : tâche planifiée. */
    public function refreshRecent(int $days = 30): int
    {
        $n = 0;
        Post::query()->where('created_at', '>=', now()->subDays($days))->select('id')->orderBy('id')
            ->chunkById(500, function ($chunk) use (&$n) { $n += $this->refresh($chunk->pluck('id')->all()); });
        return $n;
    }

    /**
     * À appeler après une réaction, un commentaire ou un partage : le score est recalculé APRÈS l'envoi de la réponse
     * (le membre n'attend pas), au plus une fois toutes les 20 secondes par publication.
     */
    public static function touch(int $postId): void
    {
        if (! Cache::add("rank:touch:{$postId}", 1, 20)) return;
        dispatch(fn () => app(self::class)->refresh([$postId]))->afterResponse();
    }

    /**
     * Expression SQL du rang (à utiliser en ORDER BY … DESC).
     * @param int[] $circleIds mes proches (amis, abonnements) : leurs publications comptent ×1,6
     */
    public static function rankSql(int $meId, array $circleIds): string
    {
        $circle = $circleIds ? implode(',', array_map('intval', $circleIds)) : '0';
        $age = 'GREATEST('.Sql::ageHours('COALESCE(posts.published_at, posts.created_at)').', 0)';
        $g = self::GRAVITY; $b = self::CIRCLE_BOOST; $me = (int) $meId;
        return "((posts.hot_score + 1) / POWER($age + 2, $g))"
            ." * (CASE WHEN posts.user_id = $me OR posts.user_id IN ($circle) OR posts.postable_type <> 'App\\Models\\User' THEN $b ELSE 1 END)"
            ." * (CASE WHEN posts.user_id = $me AND $age < 1 THEN 100 ELSE 1 END)"
            // Mise à la une (mention @public / @tous) : coup de projecteur tant que featured_until n'est pas dépassé
            ." * (CASE WHEN posts.featured_until IS NOT NULL AND posts.featured_until > '".now()->toDateTimeString()."' THEN ".(float) config('feed.group_mentions.featured_boost', 5)." ELSE 1 END)";
    }
}
