<?php

namespace App\Http\Controllers;

use App\Models\Group;
use App\Models\GroupMember;
use App\Models\Page;
use App\Models\PageFollower;
use App\Models\Post;
use App\Models\PostBoost;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Statistiques d'une publication (portée organique et boostée, réactions, commentaires, partages, favoris, évolution)
 * et enregistrement des impressions organiques envoyées par le fil.
 */
class PostStatsController extends Controller
{
    /**
     * Le fil signale les publications réellement affichées (≥ 50 % visibles quelques instants). Jamais celles de l'auteur.
     * Les visiteurs sans compte comptent aussi : ils sont repérés par une empreinte d'appareil (adresse + navigateur),
     * jamais par l'adresse elle-même, et seules les publications ouvertes à tout le monde sont prises.
     */
    public function impressions(Request $request)
    {
        $ids = collect($request->input('ids', []))->filter(fn ($i) => is_numeric($i))->map(fn ($i) => (int) $i)->unique()->take(40)->values();
        if ($ids->isEmpty()) return response()->json(['counted' => 0]);

        $me  = Auth::user();
        $day = now()->toDateString();

        if ($me) {
            $visibles = Post::visibleTo($me)->whereIn('posts.id', $ids)->where('posts.user_id', '!=', $me->id)->pluck('posts.id');
            $cle = ['user_id' => $me->id, 'visitor' => null];
        } else {
            $visibles = Post::publicToAll()->whereIn('posts.id', $ids)->pluck('posts.id');
            $cle = ['user_id' => null, 'visitor' => self::empreinte($request, $day)];
        }
        if ($visibles->isEmpty()) return response()->json(['counted' => 0]);

        foreach ($visibles as $id) {
            $row = ['post_id' => $id, 'day' => $day] + $cle;
            // Première impression du jour : nouvelle ligne ; sinon on ajoute un affichage (compatible PostgreSQL et MySQL)
            if (DB::table('post_impressions')->insertOrIgnore($row + ['hits' => 1, 'first_seen_at' => now()]) === 0) {
                $q = DB::table('post_impressions')->where('post_id', $id)->where('day', $day);
                $me ? $q->where('user_id', $me->id) : $q->whereNull('user_id')->where('visitor', $cle['visitor']);
                $q->where('hits', '<', 30000)->increment('hits');
            }
        }
        return response()->json(['counted' => $visibles->count()]);
    }

    /** Empreinte d'un appareil sans compte : non réversible, change chaque jour, ne conserve aucune adresse. */
    public static function empreinte(Request $request, string $day): string
    {
        return substr(hash_hmac('sha256', $request->ip().'|'.$request->userAgent().'|'.$day, (string) config('app.key')), 0, 40);
    }

    public function show(Request $request, Post $post)
    {
        abort_unless($this->canSeeStats($post, Auth::user()), 403, 'Seul l\'auteur (ou l\'équipe de la page) voit ces statistiques.');
        $days = in_array((int) $request->query('days'), [7, 14, 30], true) ? (int) $request->query('days') : 7;
        $from = now()->subDays($days - 1)->startOfDay();

        // Portée organique : membres connectés ET visiteurs sans compte
        $imp = DB::table('post_impressions')->where('post_id', $post->id);
        $reachMembres  = (int) (clone $imp)->whereNotNull('user_id')->distinct()->count('user_id');
        $reachVisiteurs = (int) (clone $imp)->whereNull('user_id')->distinct()->count('visitor');
        $organicReach = $reachMembres + $reachVisiteurs;
        $organicImpressions = (int) (clone $imp)->sum('hits');
        $network = $this->networkReach($post);

        // Portée boostée
        $boosts = PostBoost::where('post_id', $post->id)->get();
        $boost = [
            'count' => $boosts->count(), 'active' => $boosts->where('status', 'active')->count(),
            'reach' => (int) $boosts->sum('reach'), 'impressions' => (int) $boosts->sum('impressions'),
            'clicks' => (int) $boosts->sum('clicks'), 'spent' => round((float) $boosts->sum('spent'), 2),
        ];
        $boost['ctr'] = $boost['impressions'] > 0 ? round($boost['clicks'] / $boost['impressions'] * 100, 2) : null;
        $boost['cpm'] = $boost['impressions'] > 0 ? round($boost['spent'] / $boost['impressions'] * 1000, 2) : null;

        // Interactions
        $reactions = $post->reactions()->selectRaw('type, COUNT(*) as n')->groupBy('type')->pluck('n', 'type')->map(fn ($n) => (int) $n)->all();
        $comments = (int) $post->allComments()->count();
        $shares = (int) max($post->shares_count, Post::where('shared_post_id', $post->id)->count());
        $saves = (int) $post->savedBy()->count();
        $interactions = array_sum($reactions) + $comments + $shares + $saves;
        $totalReach = $organicReach + $boost['reach'];

        // Évolution jour par jour
        $perDay = fn ($rows) => collect($rows)->mapWithKeys(fn ($r) => [Carbon::parse($r->d)->toDateString() => (int) $r->n]);
        $date = 'DATE(created_at)';
        $series = [
            'impressions' => $perDay(DB::table('post_impressions')->where('post_id', $post->id)->where('day', '>=', $from->toDateString())->selectRaw('day as d, SUM(hits) as n')->groupBy('day')->get()),
            'reach'       => $perDay(DB::table('post_impressions')->where('post_id', $post->id)->where('day', '>=', $from->toDateString())->selectRaw('day as d, COUNT(*) as n')->groupBy('day')->get()),
            'reactions'   => $perDay($post->reactions()->where('created_at', '>=', $from)->selectRaw("$date as d, COUNT(*) as n")->groupBy(DB::raw($date))->get()),
            'comments'    => $perDay($post->allComments()->where('created_at', '>=', $from)->selectRaw("$date as d, COUNT(*) as n")->groupBy(DB::raw($date))->get()),
            'saves'       => $perDay($post->savedBy()->where('created_at', '>=', $from)->selectRaw("$date as d, COUNT(*) as n")->groupBy(DB::raw($date))->get()),
        ];
        $timeline = [];
        for ($i = 0; $i < $days; $i++) {
            $d = $from->copy()->addDays($i)->toDateString();
            $timeline[] = ['date' => $d, 'label' => Carbon::parse($d)->translatedFormat('j M')]
                + collect($series)->map(fn ($s) => (int) ($s[$d] ?? 0))->all();
        }

        // Abonnés / non-abonnés : même découpage pour la portée, les impressions, les interactions, les jours et les heures
        $fol = $this->followerIds($post);   // requête réutilisée dans les whereIn ci-dessous
        $folCount = (int) DB::query()->fromSub($this->followerQuery($post), 'f')->count();
        $impF = DB::table('post_impressions')->where('post_id', $post->id)->whereIn('user_id', $fol);
        $reachF = (int) (clone $impF)->distinct()->count('user_id');
        $hitsF = (int) (clone $impF)->sum('hits');
        $split = fn (int $all, int $f) => ['followers' => min($f, $all), 'others' => max(0, $all - $f)];
        $inter = [
            'reactions' => $split(array_sum($reactions), (int) $post->reactions()->whereIn('user_id', $fol)->count()),
            'comments'  => $split($comments, (int) $post->allComments()->whereIn('user_id', $fol)->count()),
            'saves'     => $split($saves, (int) $post->savedBy()->whereIn('user_id', $fol)->count()),
            'shares'    => $split($shares, (int) Post::where('shared_post_id', $post->id)->whereIn('user_id', $fol)->count()),
        ];
        $interF = array_sum(array_column($inter, 'followers'));
        $audience = [
            'label' => $post->postable_type === Page::class ? 'abonnés de la page' : ($post->postable_type === Group::class ? 'membres du groupe' : 'abonnés et amis'),
            'base' => $folCount,
            'guests' => $reachVisiteurs,          // comptés dans « autres » : personne sans compte
            'members' => $reachMembres,
            'reach' => $split($organicReach, $reachF),
            'impressions' => $split($organicImpressions, $hitsF),
            'interactions' => ['followers' => $interF, 'others' => max(0, $interactions - $interF)],
            'by_type' => $inter,
            'reached_pct' => $folCount > 0 ? min(100, (int) round($reachF / $folCount * 100)) : null,
        ];

        // Séries par jour, séparées abonnés / autres
        $dayF = $perDay(DB::table('post_impressions')->where('post_id', $post->id)->where('day', '>=', $from->toDateString())->whereIn('user_id', $fol)->selectRaw('day as d, COUNT(*) as n')->groupBy('day')->get());
        $hitsDayF = $perDay(DB::table('post_impressions')->where('post_id', $post->id)->where('day', '>=', $from->toDateString())->whereIn('user_id', $fol)->selectRaw('day as d, SUM(hits) as n')->groupBy('day')->get());
        $interDayF = collect();
        foreach ([$post->reactions(), $post->allComments(), $post->savedBy()] as $q) {
            $rows = $perDay($q->whereIn('user_id', $fol)->where('created_at', '>=', $from)->selectRaw("$date as d, COUNT(*) as n")->groupBy(DB::raw($date))->get());
            foreach ($rows as $k => $n) $interDayF[$k] = ($interDayF[$k] ?? 0) + $n;
        }
        foreach ($timeline as &$t) {
            $d = $t['date'];
            $interAll = $t['reactions'] + $t['comments'] + $t['saves'];
            $t['reach_f'] = min($t['reach'], (int) ($dayF[$d] ?? 0));                 $t['reach_o'] = $t['reach'] - $t['reach_f'];
            $t['impressions_f'] = min($t['impressions'], (int) ($hitsDayF[$d] ?? 0)); $t['impressions_o'] = $t['impressions'] - $t['impressions_f'];
            $t['interactions'] = $interAll;
            $t['interactions_f'] = min($interAll, (int) ($interDayF[$d] ?? 0));       $t['interactions_o'] = $interAll - $t['interactions_f'];
        }
        unset($t);

        // Trafic heure par heure sur 48 h : nouveaux spectateurs (première vue du jour), abonnés / autres
        $h0 = now()->subHours(47)->startOfHour();
        $hourly = [];
        for ($i = 0; $i < 48; $i++) $hourly[$h0->copy()->addHours($i)->format('Y-m-d H')] = ['f' => 0, 'o' => 0];
        $base48 = fn () => DB::table('post_impressions')->where('post_id', $post->id)->where('first_seen_at', '>=', $h0);
        foreach ([
            ['f', $base48()->whereIn('user_id', $fol)],
            ['o', $base48()->where(fn ($w) => $w->whereNull('user_id')->orWhereNotIn('user_id', $fol))],
        ] as [$k, $q]) {
            foreach ($q->limit(50000)->pluck('first_seen_at') as $ts) {
                $key = Carbon::parse($ts)->format('Y-m-d H');
                if (isset($hourly[$key])) $hourly[$key][$k]++;
            }
        }
        $hourlyOut = [];
        foreach ($hourly as $key => $v) {
            $c = Carbon::createFromFormat('Y-m-d H', $key);
            $hourlyOut[] = ['label' => $c->translatedFormat('j M H\h'), 'hour' => (int) $c->format('H'), 'followers' => $v['f'], 'others' => $v['o'], 'total' => $v['f'] + $v['o']];
        }

        // Temps réellement regardé (vidéo) ou écouté (audio)
        $tempsVu = app(\App\Services\WatchTimeService::class)->forPost($post->id);
        $tempsVu['lisible'] = \App\Services\WatchTimeService::humain((int) $tempsVu['seconds']);
        $tempsVu['moyenne_lisible'] = \App\Services\WatchTimeService::humain((int) $tempsVu['avg_seconds']);
        $genre = $post->media()->where('type', 'audio')->exists() ? 'audio' : ($post->media()->where('type', 'video')->exists() ? 'video' : null);
        // Le total de tous ses contenus : réservé à l'auteur lui-même
        $global = Auth::id() === $post->user_id ? app(\App\Services\WatchTimeService::class)->totals($post->user_id) : null;

        return response()->json([
            'post_id' => $post->id, 'days' => $days, 'type' => $post->type, 'published_at' => $post->published_at ?? $post->created_at,
            'reach' => [
                'total' => $totalReach, 'organic' => $organicReach, 'boosted' => $boost['reach'],
                'organic_share' => $totalReach > 0 ? (int) round($organicReach / $totalReach * 100) : null,
                'impressions_organic' => $organicImpressions, 'impressions_total' => $organicImpressions + $boost['impressions'],
                'network' => $network,
                'video_views' => (int) $post->total_views,
                'video_views_members' => (int) $post->views_count,
                'video_views_guests' => (int) $post->guest_views_count,
                'guests' => $reachVisiteurs, 'members' => $reachMembres,
            ],
            'watch_time' => $tempsVu,
            'media_kind' => $genre,
            'global' => $global,
            'boost' => $boost,
            'interactions' => [
                'total' => $interactions, 'reactions' => $reactions, 'reactions_total' => array_sum($reactions),
                'comments' => $comments, 'shares' => $shares, 'saves' => $saves,
                'rate' => $totalReach > 0 ? round($interactions / $totalReach * 100, 1) : null,
            ],
            'audience' => $audience,
            'hourly' => $hourlyOut,
            'timeline' => $timeline,
        ]);
    }

    /** La liste des membres qui ont vu une publication : pour son auteur (l'œil sous la publication). */
    public function viewers(Post $post)
    {
        $me = Auth::user();
        abort_unless($me && ($me->id === $post->user_id || $me->hasRole(['super-admin', 'admin'])), 403, 'Seul l\'auteur voit qui a regardé.');

        $vus = DB::table('content_views')->where('viewable_type', 'post')->where('viewable_id', $post->id)
            ->selectRaw('user_id, MAX(view_date) as jour')->groupBy('user_id')->orderByDesc('jour')->limit(200)->pluck('jour', 'user_id');
        $membres = User::whereIn('id', $vus->keys())->get()->sortBy(fn ($u) => array_search($u->id, $vus->keys()->all()));

        return response()->json([
            'viewers' => $membres->values()->map(fn ($u) => ['id' => $u->id, 'name' => $u->full_name, 'avatar' => $u->avatar_url, 'url' => route('profile.show', $u->username ?: $u->id)]),
            'guests' => (int) $post->guest_views_count,
        ]);
    }

    /** Qui peut voir les statistiques : l'auteur, l'équipe « insights » d'une page, les admins d'un groupe, la modération. */
    private function canSeeStats(Post $post, ?User $u): bool
    {
        if (! $u) return false;
        if ($u->id === $post->user_id || $u->hasRole(['super-admin', 'admin'])) return true;
        if ($post->postable_type === Page::class) return Page::find($post->postable_id)?->userCan($u->id, 'insights') === true;
        if ($post->postable_type === Group::class) {
            return GroupMember::where('group_id', $post->postable_id)->where('user_id', $u->id)->whereIn('role', ['admin', 'moderator'])->exists();
        }
        return false;
    }

    /** Portée organique dans le « réseau » de l'auteur (amis, abonnés de la page, membres du groupe) et hors réseau. */
    private function networkReach(Post $post): array
    {
        $viewers = DB::table('post_impressions')->where('post_id', $post->id)->select('user_id');
        $inside = match ($post->postable_type) {
            Page::class  => DB::table('page_followers')->where('page_id', $post->postable_id)->whereIn('user_id', $viewers)->distinct()->count('user_id'),
            Group::class => DB::table('group_members')->where('group_id', $post->postable_id)->where('status', 'approved')->whereIn('user_id', $viewers)->distinct()->count('user_id'),
            default      => User::query()->whereIn('users.id', $viewers)->whereIn('users.id', Post::friendIdsQuery($post->user_id))->count(),
        };
        $all = (int) DB::table('post_impressions')->where('post_id', $post->id)->whereNotNull('user_id')->distinct()->count('user_id')
             + (int) DB::table('post_impressions')->where('post_id', $post->id)->whereNull('user_id')->distinct()->count('visitor');
        return ['inside' => (int) $inside, 'outside' => max(0, $all - (int) $inside)];
    }

    /** Requête des identifiants du public « de base » (utilisable dans whereIn) : abonnés + amis d'un profil, abonnés d'une page, membres d'un groupe. */
    private function followerIds(Post $post)
    {
        return $this->followerQuery($post);
    }

    private function followerQuery(Post $post)
    {
        $uid = (int) $post->user_id;
        return match ($post->postable_type) {
            Page::class  => DB::table('page_followers')->select('user_id')->where('page_id', $post->postable_id),
            Group::class => DB::table('group_members')->select('user_id')->where('group_id', $post->postable_id)->where('status', 'approved'),
            default      => DB::table('follows')->select('follower_id as user_id')->where('following_id', $uid)
                ->union(DB::table('friendships')->select('receiver_id as user_id')->where('sender_id', $uid)->where('status', 'accepted'))
                ->union(DB::table('friendships')->select('sender_id as user_id')->where('receiver_id', $uid)->where('status', 'accepted')),
        };
    }
}
