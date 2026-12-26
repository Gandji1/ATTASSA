<?php
namespace App\Services\Ranking;

use App\Models\Post;
use App\Support\Sql;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Classement par engagement.
 *
 *  • Score d'une publication (`posts.hot_score`, recalculé après chaque interaction puis toutes les 5 minutes). Les gestes
 *    de l'auteur sur sa propre publication ne comptent pas :
 *      réactions (j'aime 1, cœur 2, rire et « waouh » 2,5, autres 1,5) + 4 par personne qui commente (+1 par commentaire
 *      de plus, plafonné) + 2 par personne qui écrit un rire ou un étonnement (mdr, 😂, incroyable…) + 6×partages
 *      + 4×enregistrements + ln(1+vues) + élan des 6 dernières heures, le tout × (1 + 0,8×controverse + 0,5×surprise).
 *  • Ordre du fil, au moment de la lecture (voir orderSql) : deux files entrelacées, les TENDANCES (virales) et les
 *    NOUVEAUTÉS. Position 1 : la plus virale, 2 : la plus neuve, 3 : la deuxième virale, etc. Ainsi une publication
 *    neuve s'affiche toujours tout de suite et une publication virale ne reste jamais enterrée.
 */
class EngagementRanker
{
    public const CIRCLE_BOOST = 1.6;
    /** Réactions et commentaires « récents » : ils donnent de l'élan pendant ce nombre d'heures. */
    public const MOMENTUM_HOURS = 6;
    /** Rires et étonnements écrits en commentaire (comparés en minuscules). */
    private const BUZZ = ['mdr', 'ptdr', 'haha', 'hihi', '😂', '🤣', '😆', '😹', '😮', '😲', '😱', '🤯', 'trop drôle', 'trop drole', 'incroyable', 'waouh', 'wahou'];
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
        // pas de « COUNT(*) FILTER », pas de « ::float », pas d'« INTERVAL '6 hours' ».
        $recent = now()->subHours(self::MOMENTUM_HOURS)->toDateTimeString();
        $vif    = Sql::countIf('x.created_at > ?');
        $negs   = Sql::countIf("x.type IN ('angry','sad')");
        $surp   = Sql::countIf("x.type IN ('wow','angry','haha')");
        $chauds = Sql::countIf('x.heat >= 0.5');
        $buzz   = implode(' OR ', array_map(fn ($m) => "LOWER(x.content) LIKE '%{$m}%'", self::BUZZ));
        $points = "SUM(CASE x.type WHEN 'like' THEN 1.0 WHEN 'love' THEN 2.0 WHEN 'haha' THEN 2.5 WHEN 'wow' THEN 2.5 ELSE 1.5 END)";
        $attente = Sql::countIf("status = 'pending'");
        $traites = Sql::countIf("status = 'resolved'");

        $calcul = "
            SELECT x.id,
                   (x.eng + x.vel) * (1 + 0.8 * x.ctr + 0.5 * x.sur) * x.pen AS hot, x.ctr, x.sur
            FROM (
                SELECT p.id,
                    COALESCE(r.pts,0) + 4*COALESCE(c.gens,0) + LEAST(COALESCE(c.n,0) - COALESCE(c.gens,0), 3*COALESCE(c.gens,0)) + 2*COALESCE(c.buzz,0)
                        + 6*COALESCE(p.shares_count,0) + 4*COALESCE(sv.n,0) + LN(1 + COALESCE(p.views_count,0)) AS eng,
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
                LEFT JOIN (SELECT x.reactable_id AS id, COUNT(*) AS n, {$points} AS pts, {$vif} AS n3, {$negs} AS neg, {$surp} AS surp
                           FROM reactions x JOIN posts a ON a.id = x.reactable_id
                           WHERE x.reactable_type = ? AND x.reactable_id IN ($in) AND x.user_id <> a.user_id GROUP BY x.reactable_id) r ON r.id = p.id
                LEFT JOIN (SELECT x.post_id AS id, COUNT(*) AS n, COUNT(DISTINCT x.user_id) AS gens, {$vif} AS n3, {$chauds} AS hot,
                                  COUNT(DISTINCT CASE WHEN {$buzz} THEN x.user_id END) AS buzz
                           FROM comments x JOIN posts a ON a.id = x.post_id
                           WHERE x.deleted_at IS NULL AND x.post_id IN ($in) AND x.user_id <> a.user_id GROUP BY x.post_id) c ON c.id = p.id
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
     * Ordre du fil (à passer à orderByRaw) pour les publications.
     * @param int[] $circleIds mes proches (amis, abonnements)
     */
    public static function rankSql(int $meId, array $circleIds): string
    {
        $circle = $circleIds ? implode(',', array_map('intval', $circleIds)) : '0';
        $me = (int) $meId;
        $age = 'GREATEST('.Sql::ageHours('COALESCE(posts.published_at, posts.created_at)').', 0)';
        // Nom de classe mis entre guillemets par le moteur : MariaDB interpréterait les barres obliques inverses
        $profil = \Illuminate\Support\Facades\DB::connection()->getPdo()->quote(\App\Models\User::class);
        return self::orderSql(
            hot: 'posts.hot_score',
            age: $age,
            circle: "posts.user_id = $me OR posts.user_id IN ($circle) OR posts.postable_type <> $profil",
            // En tête : ma publication toute fraîche, et les mises à la une (@public / @tous) tant qu'elles durent
            top: "(posts.user_id = $me AND $age < 1) OR (posts.featured_until IS NOT NULL AND posts.featured_until > '".now()->toDateTimeString()."')",
            seen: self::seenSql('posts.id', $me),
            id: 'posts.id',
        );
    }

    /** « J'ai déjà vu » : vu il y a plus de quelques minutes (les pages d'une même visite gardent ainsi le même ordre). */
    public static function seenSql(string $id, int $meId): string
    {
        if (! $meId) return '1 = 0';
        $avant = now()->subMinutes((int) config('feed.seen_after_minutes', 10))->toDateTimeString();
        return "EXISTS (SELECT 1 FROM content_views v WHERE v.viewable_type = 'post' AND v.viewable_id = {$id} AND v.user_id = ".(int) $meId." AND v.created_at < '{$avant}')";
    }

    /**
     * Deux files entrelacées : les tendances (positions 1, 3, 5…) et les nouveautés (2, 4, 6…) ; une publication prend la
     * meilleure de ses deux places. Une tendance perd la moitié de sa force toutes les `viral_half_life` heures sans jamais
     * tomber à zéro. Ce que j'ai déjà vu recule, pour qu'une actualisation montre autre chose.
     */
    public static function orderSql(string $hot, string $age, string $circle, string $top, string $seen, string $id): string
    {
        $b = self::CIRCLE_BOOST;
        $min = (float) config('feed.viral_min', 5);
        $demi = max(1, (float) config('feed.viral_half_life', 48));
        // L'âge est borné : sinon la puissance déborde sous PostgreSQL pour les très vieilles publications
        $force = "($hot) * (POWER(0.5, LEAST($age, 4800) / $demi) + 0.05) * (CASE WHEN $circle THEN $b ELSE 1 END)";
        $neuf = "(($age) / (CASE WHEN $circle THEN $b ELSE 1 END) + CASE WHEN $seen THEN 3 * ($age) + 12 ELSE 0 END)";
        // Les tendances pas encore vues passent d'abord : à l'actualisation, une autre prend la première place
        $tendance = "2 * ROW_NUMBER() OVER (ORDER BY (CASE WHEN ($hot) < $min THEN 0 WHEN $seen THEN 1 ELSE 2 END) DESC, $force DESC, $id DESC) - 1"
            ." + CASE WHEN $seen THEN 8 ELSE 0 END";
        $nouveaute = "2 * ROW_NUMBER() OVER (ORDER BY $neuf ASC, $id DESC)";
        $place = "CASE WHEN $top THEN 0 WHEN ($hot) >= $min THEN LEAST($tendance, $nouveaute) ELSE $nouveaute END";
        return "$place ASC, $neuf ASC";
    }
}
