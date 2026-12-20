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
    /** Le fil signale les publications réellement affichées (≥ 50 % visibles quelques instants). Jamais celles de l'auteur. */
    public function impressions(Request $request)
    {
        $ids = collect($request->input('ids', []))->filter(fn ($i) => is_numeric($i))->map(fn ($i) => (int) $i)->unique()->take(40)->values();
        if ($ids->isEmpty()) return response()->json(['counted' => 0]);

        $me = Auth::user();
        $visibles = Post::visibleTo($me)->whereIn('posts.id', $ids)->where('posts.user_id', '!=', $me->id)->pluck('posts.id');
        if ($visibles->isEmpty()) return response()->json(['counted' => 0]);

        $day = now()->toDateString();
        foreach ($visibles as $id) {
            $row = ['post_id' => $id, 'user_id' => $me->id, 'day' => $day];
            // Première impression du jour : nouvelle ligne ; sinon on ajoute un affichage (compatible PostgreSQL et MySQL)
            if (DB::table('post_impressions')->insertOrIgnore($row + ['hits' => 1]) === 0) {
                DB::table('post_impressions')->where($row)->where('hits', '<', 30000)->increment('hits');
            }
        }
        return response()->json(['counted' => $visibles->count()]);
    }

    public function show(Request $request, Post $post)
    {
        abort_unless($this->canSeeStats($post, Auth::user()), 403, 'Seul l\'auteur (ou l\'équipe de la page) voit ces statistiques.');
        $days = in_array((int) $request->query('days'), [7, 14, 30], true) ? (int) $request->query('days') : 7;
        $from = now()->subDays($days - 1)->startOfDay();

        // Portée organique
        $imp = DB::table('post_impressions')->where('post_id', $post->id);
        $organicReach = (int) (clone $imp)->distinct()->count('user_id');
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

        return response()->json([
            'post_id' => $post->id, 'days' => $days, 'type' => $post->type, 'published_at' => $post->published_at ?? $post->created_at,
            'reach' => [
                'total' => $totalReach, 'organic' => $organicReach, 'boosted' => $boost['reach'],
                'organic_share' => $totalReach > 0 ? (int) round($organicReach / $totalReach * 100) : null,
                'impressions_organic' => $organicImpressions, 'impressions_total' => $organicImpressions + $boost['impressions'],
                'network' => $network, 'video_views' => (int) $post->views_count,
            ],
            'boost' => $boost,
            'interactions' => [
                'total' => $interactions, 'reactions' => $reactions, 'reactions_total' => array_sum($reactions),
                'comments' => $comments, 'shares' => $shares, 'saves' => $saves,
                'rate' => $totalReach > 0 ? round($interactions / $totalReach * 100, 1) : null,
            ],
            'timeline' => $timeline,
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
        $all = (int) DB::table('post_impressions')->where('post_id', $post->id)->distinct()->count('user_id');
        return ['inside' => (int) $inside, 'outside' => max(0, $all - (int) $inside)];
    }
}
