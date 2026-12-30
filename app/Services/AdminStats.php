<?php

namespace App\Services;

use App\Models\Appeal;
use App\Models\MarketplaceOrder;
use App\Models\PlatformRevenue;
use App\Models\Post;
use App\Models\PostBoost;
use App\Models\Report;
use App\Models\User;
use App\Models\VerificationRequest;
use App\Models\WithdrawalRequest;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/** Chiffres du tableau de bord d'administration : activité, croissance, argent, files de travail. */
class AdminStats
{
    /** Compte par jour sur la période : tableau [Y-m-d => n], jours vides à zéro. */
    private function perDay(string $table, string $dateCol, int $days, ?string $sumCol = null, ?callable $where = null): array
    {
        $from = now()->subDays($days - 1)->startOfDay();
        $q = DB::table($table)->where($dateCol, '>=', $from);
        if ($where) $where($q);
        $agg = $sumCol ? "COALESCE(SUM($sumCol),0)" : 'COUNT(*)';
        $rows = $q->selectRaw("DATE($dateCol) as d, $agg as n")->groupBy(DB::raw("DATE($dateCol)"))->get()
            ->mapWithKeys(fn ($r) => [Carbon::parse($r->d)->toDateString() => (float) $r->n]);
        $out = [];
        for ($i = 0; $i < $days; $i++) {
            $d = $from->copy()->addDays($i)->toDateString();
            $out[$d] = $rows[$d] ?? 0;
        }
        return $out;
    }

    public function build(int $days, bool $money): array
    {
        $since = now()->subDays($days - 1)->startOfDay();
        $count = fn (string $table, string $col = 'created_at') => (int) DB::table($table)->where($col, '>=', $since)->count();

        $users = [
            'total'  => User::count(), 'new' => User::where('created_at', '>=', $since)->count(),
            'online' => User::where('last_seen_at', '>=', now()->subMinutes(5))->count(),
            'dau'    => User::where('last_seen_at', '>=', now()->subDay())->count(),
            'wau'    => User::where('last_seen_at', '>=', now()->subDays(7))->count(),
            'mau'    => User::where('last_seen_at', '>=', now()->subDays(30))->count(),
        ];

        $activity = [
            'posts' => $count('posts'), 'comments' => $count('comments'), 'reactions' => $count('reactions'),
            'messages' => $count('messages'), 'stories' => $count('stories'), 'lives' => $count('lives'),
            'listings' => $count('marketplace_listings'), 'jobs' => $count('jobs_postings'), 'events' => $count('events'),
            'groups' => $count('groups'), 'pages' => $count('pages'), 'games' => $count('game_rooms'),
        ];

        $series = [
            'users' => $this->perDay('users', 'created_at', $days),
            'posts' => $this->perDay('posts', 'created_at', $days),
            'engagement' => collect($this->perDay('comments', 'created_at', $days))
                ->map(fn ($n, $d) => $n + ($this->cacheReactions($days)[$d] ?? 0))->all(),
        ];

        $money = $money ? $this->money($days, $since) : null;
        if ($money) $series['revenue'] = $this->perDay('platform_revenues', 'created_at', $days, 'commission');

        // Publications les plus vues sur la période (portée organique)
        $top = DB::table('post_impressions')->where('day', '>=', $since->toDateString())
            ->selectRaw('post_id, COUNT(DISTINCT user_id) as reach, SUM(hits) as impressions')->groupBy('post_id')
            ->orderByDesc('reach')->limit(5)->get();
        $posts = Post::with('user')->whereIn('id', $top->pluck('post_id'))->get()->keyBy('id');
        $topPosts = $top->map(fn ($t) => ($p = $posts[$t->post_id] ?? null) ? ['post' => $p, 'reach' => (int) $t->reach, 'impressions' => (int) $t->impressions] : null)->filter()->values();

        $queues = [
            'reports'       => Report::where('status', 'pending')->count(),
            'verifications' => VerificationRequest::where('status', 'pending')->count(),
            'appeals'       => Appeal::where('status', 'pending')->count(),
            'boosts'        => PostBoost::where('status', 'pending_review')->count(),
            'withdrawals'   => WithdrawalRequest::whereIn('status', ['pending', 'processing'])->count(),
            'follower_payouts' => \App\Models\FollowerPayoutRequest::where('status', 'pending')->count(),
            'disputes'      => MarketplaceOrder::where('status', 'disputed')->count(),
        ];

        return compact('days', 'users', 'activity', 'series', 'money', 'topPosts', 'queues');
    }

    private array $reactionsCache = [];
    private function cacheReactions(int $days): array
    {
        return $this->reactionsCache[$days] ??= $this->perDay('reactions', 'created_at', $days);
    }

    private function money(int $days, Carbon $since): array
    {
        $bySource = PlatformRevenue::selectRaw('source, COUNT(*) as n, SUM(gross) as gross, SUM(commission) as commission')
            ->where('created_at', '>=', $since)->groupBy('source')->orderByDesc('commission')->get();
        return [
            'commission' => (float) $bySource->sum('commission'), 'volume' => (float) $bySource->sum('gross'),
            'by_source'  => $bySource,
            'wallets'    => (float) DB::table('wallets')->sum('balance'),
            'escrow'     => (float) MarketplaceOrder::whereIn('status', MarketplaceOrder::HELD)->sum('amount'),
            'withdrawals_pending' => (float) WithdrawalRequest::whereIn('status', ['pending', 'processing'])->sum('net_amount'),
        ];
    }
}
