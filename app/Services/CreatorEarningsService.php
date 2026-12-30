<?php
namespace App\Services;

use App\Models\CreatorEarning;
use App\Models\CreatorProgram;
use App\Models\FollowerPayoutRequest;
use App\Models\Post;
use App\Models\Reel;
use App\Models\Wallet;
use Illuminate\Support\Facades\DB;

/**
 * Gains des créateurs : vues valides depuis le dernier versement × taux pour 1000 vues,
 * versées sur le portefeuille (la part « abonnés » est versée sur demande, voir FollowerPayoutService). Idempotent par jour et par source.
 */
class CreatorEarningsService
{
    /** Vues prises en compte pour l'entrée au programme : celles des vidéos publiées ces 60 derniers jours. */
    public function recentViews(int $userId): int
    {
        $depuis = now()->subDays(60);
        return (int) Reel::where('user_id', $userId)->where('created_at', '>=', $depuis)->sum('views_count')
             + (int) Post::where('user_id', $userId)->where('type', 'video')->where('created_at', '>=', $depuis)->sum('views_count');
    }

    public function eligibility(int $userId, int $followers): array
    {
        $vues = $this->recentViews($userId);

        return [
            'followers'    => $followers >= config('monetization.creator.min_followers'),
            'views_60days' => $vues >= config('monetization.creator.min_views_60_days'),
        ];
    }

    /**
     * Rémunération par abonné : où en est ce créateur. Les gains « en attente » sont virtuels : ils n'entrent
     * au portefeuille qu'après une demande validée par l'administration (FollowerPayoutService).
     * `payable` reste faux tant que les deux seuils ne sont pas atteints (abonnés ET visionnage éligible, celui
     * des membres inscrits) — c'est la règle qui protège la caisse.
     */
    public function followerProgress(int $userId, int $followers): array
    {
        $temps     = app(WatchTimeService::class)->totals($userId);
        $minutes   = $temps['member_minutes'];
        $seuilAbo  = (int) config('monetization.creator.follower_min');
        $seuilMin  = (int) config('monetization.creator.follower_min_minutes');
        $taux      = (float) config('monetization.creator.rate_per_follower');
        // Déjà payés : anciens versements automatiques ou demandes validées — un abonné n'est jamais payé deux fois
        $payes     = max((int) CreatorProgram::where('user_id', $userId)->value('followers_paid'),
                         (int) FollowerPayoutRequest::where('user_id', $userId)->where('status', 'approved')->max('followers_total'));
        $derniere  = FollowerPayoutRequest::where('user_id', $userId)->latest('id')->first();
        $attente   = max(0, $followers - $payes);

        return [
            'followers'       => $followers,
            'followers_paid'  => $payes,
            'minutes'         => $minutes,          // visionnage éligible
            'total_minutes'   => $temps['minutes'], // visionnage total (visiteurs compris)
            'min_followers'   => $seuilAbo,
            'min_minutes'     => $seuilMin,
            'rate'            => $taux,
            'payable'         => $followers >= $seuilAbo && $minutes >= $seuilMin,
            'pending'         => $attente,
            'pending_amount'  => round($attente * $taux, 2),
            'validated'       => (float) CreatorEarning::where('user_id', $userId)->where('source', 'followers')->sum('amount'),
            'request'         => $derniere?->status === 'pending' ? $derniere : null,
            'rejected'        => $derniere?->status === 'rejected' ? $derniere : null,
            'followers_pct'   => $seuilAbo > 0 ? min(100, (int) floor($followers / $seuilAbo * 100)) : 100,
            'minutes_pct'     => $seuilMin > 0 ? min(100, (int) floor($minutes / $seuilMin * 100)) : 100,
        ];
    }

    public function currentViews(int $userId): array
    {
        return [
            'reels' => (int) Reel::where('user_id', $userId)->sum('views_count'),
            'watch' => (int) Post::where('user_id', $userId)->where('type', 'video')->sum('views_count'),
        ];
    }

    /** Valide les inscriptions en attente devenues éligibles. */
    public function activateEligible(): int
    {
        $n = 0;
        CreatorProgram::where('status', 'pending')->with('user')->each(function (CreatorProgram $p) use (&$n) {
            $e = $this->eligibility($p->user_id, $p->user->followers()->count());
            if ($e['followers'] && $e['views_60days']) {
                $vues = $this->currentViews($p->user_id);
                $p->update(['status' => 'active', 'approved_at' => now(), 'eligibility_met' => $e,
                            'reel_views_paid' => $vues['reels'], 'watch_views_paid' => $vues['watch']]);
                $n++;
            }
        });
        return $n;
    }

    /** Verse les gains de tous les programmes actifs. Renvoie le total versé. */
    public function accrueAll(): float
    {
        $total = 0.0;
        CreatorProgram::where('status', 'active')->with('user')->each(function (CreatorProgram $p) use (&$total) {
            $total += $this->accrue($p);
        });
        return $total;
    }

    public function accrue(CreatorProgram $program): float
    {
        $rate = (float) config('monetization.creator.rate_per_1000_views');
        $today = now()->toDateString();

        return DB::transaction(function () use ($program, $rate, $today) {
            $p = CreatorProgram::whereKey($program->id)->lockForUpdate()->firstOrFail();
            if ($p->status !== 'active') return 0.0;

            $vues = $this->currentViews($p->user_id);
            $versé = 0.0;

            foreach (['reels' => 'reel_views_paid', 'watch' => 'watch_views_paid'] as $source => $col) {
                $delta = $vues[$source] - (int) $p->{$col};
                if ($delta <= 0) continue;

                $amount = round($delta / 1000 * $rate, 2);
                // Déjà versé aujourd'hui pour cette source : la contrainte unique empêche tout doublon.
                $ligne = CreatorEarning::firstOrCreate(
                    ['user_id' => $p->user_id, 'source' => $source, 'accrued_on' => $today],
                    ['views' => 0, 'rate_per_1000' => $rate, 'amount' => 0]
                );
                $ligne->views += $delta;
                $ligne->amount = (float) $ligne->amount + $amount;
                $ligne->save();

                if ($amount > 0) {
                    $ref = 'CREATOR-'.$p->user_id.'-'.$source.'-'.$today.'-'.$ligne->id.'-'.$ligne->views;
                    Wallet::forUser($p->user)->credit($amount, 'Gains créateur ('.($source === 'reels' ? 'Reels' : 'Watch').') — '.number_format($delta, 0, ',', ' ').' vues', $ref);
                    // Argent que la plateforme verse de sa poche : une charge, inscrite comme telle au registre.
                    \App\Models\PlatformRevenue::inscrire('gains_createurs', $ref, [
                        'gross' => 0, 'payee_amount' => $amount, 'commission' => -1 * $amount,
                    ], null, $p->user_id);
                }
                $p->{$col} = $vues[$source];
                $versé += $amount;
            }

            $p->total_earnings = (float) $p->total_earnings + $versé;
            $p->save();
            return $versé;
        });
    }
}
