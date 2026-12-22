<?php
namespace App\Services\Live;

use App\Events\LiveMessageEvent;
use App\Models\Live;
use App\Models\LiveBadge;
use App\Models\LiveMessage;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/** État « temps réel » d'un live (audience, cadeaux, objectif, épingle, duel…) et résumé de fin. */
class LiveStateService
{
    /** Meilleurs donateurs de ce live (montant cumulé), du plus généreux au moins généreux. */
    public function topGifters(Live $live, int $n = 3): array
    {
        $rows = LiveBadge::where('live_id', $live->id)->where('sender_id', '!=', $live->user_id)->select('sender_id', DB::raw('SUM(amount) as total'))
            ->groupBy('sender_id')->orderByDesc('total')->limit($n)->get();
        if ($rows->isEmpty()) return [];
        $users = User::whereIn('id', $rows->pluck('sender_id'))->get()->keyBy('id');
        return $rows->map(fn ($r) => [
            'id' => $r->sender_id, 'name' => $users[$r->sender_id]->full_name ?? '—',
            'avatar' => $users[$r->sender_id]->avatar_url ?? null, 'total' => (float) $r->total,
        ])->all();
    }

    public function goal(Live $live): ?array
    {
        if (! $live->goal_amount) return null;
        $amount = (float) $live->goal_amount;
        $total = (float) $live->gifts_total;
        return ['label' => $live->goal_label, 'amount' => $amount, 'progress' => min(1, $amount > 0 ? $total / $amount : 0), 'reached' => $total >= $amount];
    }

    public function pinned(Live $live): ?array
    {
        if (! $live->pinned_message_id) return null;
        $m = LiveMessage::where('live_id', $live->id)->find($live->pinned_message_id);
        return $m ? LiveMessageEvent::payload($m) : null;
    }

    public function snapshot(Live $live, ?User $me = null): array
    {
        $battle = $live->status === 'live' ? $live->activeBattle() : null;
        return [
            'status' => $live->status,
            'viewers' => $live->currentViewersCount(),
            'peak_viewers' => (int) $live->peak_viewers,
            'likes' => (int) $live->reactions_count,
            'gifts_total' => (float) $live->gifts_total,
            'favorites' => $live->favorites()->count(),
            'comments' => $live->messages()->reorder()->count(),
            'goal' => $this->goal($live),
            'pinned' => $this->pinned($live),
            'top_gifters' => $this->topGifters($live),
            'battle' => $battle?->payload(),
            'slow_mode' => (int) $live->slow_mode_seconds,
            'allow_comments' => (bool) $live->allow_comments,
            'allow_reactions' => (bool) $live->allow_reactions,
            'layout' => $live->layout ?: 'auto',
            'layout_focus' => $live->layout_focus ? (int) $live->layout_focus : null,
            'allow_join_requests' => (bool) $live->allow_join_requests,
            'muted' => $me ? (bool) $live->restrictionOf($me, 'mute') : false,
            // Secours si le temps réel a manqué un message : mon statut d'invité, et les demandes en attente pour l'hôte et les modérateurs
            'me_guest' => $me && $me->id !== $live->user_id ? $live->guests()->where('user_id', $me->id)->whereIn('status', ['requested', 'invited', 'joined'])->value('status') : null,
            'moderator_ids' => $me && $live->canModerate($me) ? $live->moderators()->pluck('user_id')->map(fn ($i) => (int) $i)->values()->all() : null,
            'guests' => $me && $live->canModerate($me)
                ? $live->guests()->whereIn('status', ['requested', 'invited', 'joined'])->with('user:id,first_name,last_name,username')->get()->map(fn ($g) => ['id' => $g->user_id, 'name' => $g->user->full_name, 'status' => $g->status])->values()->all()
                : null,
        ];
    }

    /** Bilan affiché à l'hôte à la fin du live. */
    public function summary(Live $live): array
    {
        $end = $live->ended_at ?? now();
        return [
            'duration_seconds' => $live->started_at ? max(0, (int) $live->started_at->diffInSeconds($end)) : 0,
            'total_viewers' => (int) $live->total_viewers,
            'peak_viewers' => (int) $live->peak_viewers,
            'likes' => (int) $live->reactions_count,
            'gifts_total' => (float) $live->gifts_total,
            // Gain net de l'hôte : ce qui a été crédité sur SON portefeuille (après commission), cadeaux des spectateurs uniquement
            'earned' => (float) \App\Models\LiveBadge::where('live_id', $live->id)->where('receiver_id', $live->user_id)->where('sender_id', '!=', $live->user_id)->sum('creator_amount'),
            'commission' => (float) \App\Models\LiveBadge::where('live_id', $live->id)->where('receiver_id', $live->user_id)->where('sender_id', '!=', $live->user_id)->selectRaw('COALESCE(SUM(amount - creator_amount), 0) as c')->value('c'),
            'commission_percent' => round((1 - (float) config('monetization.badge_creator_share')) * 100, 1),
            'comments' => $live->messages()->reorder()->count(),
            'favorites' => $live->favorites()->count(),
            'top_gifters' => $this->topGifters($live, 5),
            'replay' => (bool) ($live->record && in_array($live->replay_status, ['recording', 'processing', 'ready'], true)),
            'replay_url' => route('lives.replay', $live),
        ];
    }
}
