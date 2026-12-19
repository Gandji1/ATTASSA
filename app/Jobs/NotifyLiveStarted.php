<?php
namespace App\Jobs;

use App\Models\Live;
use App\Models\User;
use App\Notifications\LiveStarted;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Prévient les amis (live « amis ») ou les amis + abonnés (live « public ») que l'hôte est en direct.
 * « Seulement moi » : personne. Hors comptes inactifs/bannis, hors blocages, par paquets, une seule fois par live.
 */
class NotifyLiveStarted implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(public int $liveId) {}

    public function handle(): void
    {
        $live = Live::with('user')->find($this->liveId);
        if (! $live || $live->status !== 'live' || ! $live->user || $live->privacy === 'only_me') return;
        if (! \Illuminate\Support\Facades\Cache::add('live:'.$live->id.':notified', 1, now()->addHours(12))) return;

        $host = $live->user;
        $ids = $host->friends()->pluck('users.id');
        if ($live->privacy === 'public') {
            $ids = $ids->merge($host->followers()->pluck('users.id'));
            // Spectateurs qui ont mis un de ses précédents lives en favori
            $ids = $ids->merge(\App\Models\LiveFavorite::join('lives', 'lives.id', '=', 'live_favorites.live_id')
                ->where('lives.user_id', $host->id)->pluck('live_favorites.user_id'));
        }
        $ids = $ids->unique()->reject(fn ($id) => $id === $host->id)->values();
        if ($ids->isEmpty()) return;

        $bloques = \App\Models\UserBlock::where('blocker_id', $host->id)->pluck('blocked_id')
            ->merge(\App\Models\UserBlock::where('blocked_id', $host->id)->pluck('blocker_id'))->all();

        foreach ($ids->chunk(500) as $paquet) {
            User::whereIn('id', $paquet)->whereNotIn('id', $bloques)
                ->where('is_active', true)->where('is_banned', false)
                ->get()->each(fn (User $u) => $u->notify(new LiveStarted($live)));
        }
    }
}
