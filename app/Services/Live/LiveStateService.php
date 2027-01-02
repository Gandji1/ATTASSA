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

    /** Boutique en direct : l'article épinglé par l'hôte, tel qu'il s'affiche aux spectateurs (null si aucun). */
    public function product(Live $live): ?array
    {
        if (! $live->pinned_listing_id) return null;
        $l = $live->relationLoaded('pinnedListing') ? $live->pinnedListing : $live->pinnedListing()->with('images')->first();
        if (! $l || ! in_array($l->status, ['active', 'reserved'], true)) return null;
        return [
            'id' => $l->id,
            'title' => $l->title,
            'price' => (float) $l->price,
            'currency' => $l->currency ?: 'XOF',
            'image' => $l->first_image_url,
            'url' => route('marketplace.show', $l),
            'sold' => $l->status !== 'active',
        ];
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

    /**
     * Les places de la scène, dans l'ordre choisi par l'hôte (la première est la vedette) : l'hôte, puis chaque invité
     * (invité ou déjà sur scène). Visible de tous : la place d'une personne reste réservée même si elle n'est pas encore là.
     * @return array<int,array{id:int,name:string,avatar:?string,status:string,mod:bool}>
     */
    public function stage(Live $live): array
    {
        $mods = $live->moderators()->pluck('user_id')->map(fn ($i) => (int) $i)->flip();
        $people = [(int) $live->user_id => ['id' => (int) $live->user_id, 'name' => $live->user->full_name, 'avatar' => $live->user->avatar_url, 'status' => 'host', 'mod' => true, 'locks' => ['mic' => false, 'cam' => false]]];
        foreach ($live->guests()->whereIn('status', ['invited', 'joined'])->with('user')->orderBy('id')->get() as $g) {
            if (! $g->user || isset($people[$g->user_id])) continue;
            $people[(int) $g->user_id] = ['id' => (int) $g->user_id, 'name' => $g->user->full_name, 'avatar' => $g->user->avatar_url, 'status' => $g->status, 'mod' => $mods->has((int) $g->user_id), 'locks' => ['mic' => (bool) $g->mic_locked, 'cam' => (bool) $g->cam_locked]];
        }
        $order = collect((array) $live->layout_slots)->map(fn ($i) => (int) $i)->unique()->values();
        if ($live->layout_focus && ! $order->contains((int) $live->layout_focus)) $order->prepend((int) $live->layout_focus);
        if (! $order->contains((int) $live->user_id)) $order->splice($order->first() === (int) $live->layout_focus && $live->layout_focus ? 1 : 0, 0, [(int) $live->user_id]);
        $out = [];
        foreach ($order as $id) if (isset($people[$id])) { $out[] = $people[$id]; unset($people[$id]); }
        return array_merge($out, array_values($people));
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
            'product' => $this->product($live),
            'lien' => $live->status === 'live' ? LienDiffuse::etat($live) : null,
            'battle' => $battle?->payload(),
            'slow_mode' => (int) $live->slow_mode_seconds,
            'allow_comments' => (bool) $live->allow_comments,
            'allow_reactions' => (bool) $live->allow_reactions,
            'layout' => $live->layout ?: 'auto',
            'layout_focus' => $live->layout_focus ? (int) $live->layout_focus : null,
            'stage' => $this->stage($live),
            'allow_join_requests' => (bool) $live->allow_join_requests,
            'muted' => $me ? (bool) $live->restrictionOf($me, 'mute') : false,
            // Secours si le temps réel a manqué un message : mon statut d'invité, et les demandes en attente pour l'hôte et les modérateurs
            'me_guest' => $me && $me->id !== $live->user_id ? $live->guests()->where('user_id', $me->id)->whereIn('status', ['requested', 'invited', 'joined'])->value('status') : null,
            'me_locks' => $me && $me->id !== $live->user_id ? (($g = $live->guests()->where('user_id', $me->id)->where('status', 'joined')->first()) ? ['mic' => (bool) $g->mic_locked, 'cam' => (bool) $g->cam_locked] : null) : null,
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
            'replay' => in_array($live->replay_status, ['recording', 'processing', 'ready'], true),   // même arrêté en cours de route
            'replay_url' => route('lives.replay', $live),
        ];
    }
}
