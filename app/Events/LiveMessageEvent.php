<?php
namespace App\Events;
use App\Models\Live;
use App\Models\LiveMessage;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class LiveMessageEvent implements ShouldBroadcast {
    use Dispatchable, SerializesModels;
    public function __construct(public Live $live, public LiveMessage $message) {}
    public function broadcastOn(): array { return [new PrivateChannel('live.'.$this->live->id)]; }
    public function broadcastAs(): string { return 'LiveMessage'; }
    public function broadcastWith(): array { return ['message' => static::payload($this->message)]; }

    /** Données publiques d'un message (jamais le modèle utilisateur complet) : niveau de fan, hôte, modérateur. */
    public static function payload(LiveMessage $m, ?array $levels = null, ?array $mods = null): array
    {
        $m->loadMissing('user', 'live');
        $live = $m->live;
        $uid = $m->user_id;
        $level = $levels !== null ? ($levels[$uid] ?? 0)
            : Live::fanLevel((float) \App\Models\LiveBadge::where('sender_id', $uid)->where('receiver_id', $live->user_id)->sum('amount'));
        $isMod = $mods !== null ? in_array($uid, $mods, true) : $live->isModerator($m->user);
        return [
            'id' => $m->id, 'content' => $m->content, 'created_at' => $m->created_at?->toIso8601String(),
            'level' => $level, 'is_host' => $uid === $live->user_id, 'is_mod' => $isMod,
            'user' => ['id' => $m->user->id, 'first_name' => $m->user->first_name, 'name' => $m->user->full_name, 'avatar' => $m->user->avatar_url],
        ];
    }

    /** Charge en une requête les niveaux et modérateurs de plusieurs messages (page d'ouverture du live). */
    public static function payloads(Live $live, $messages): array
    {
        $ids = $messages->pluck('user_id')->unique();
        $levels = \App\Models\LiveBadge::where('receiver_id', $live->user_id)->whereIn('sender_id', $ids)
            ->selectRaw('sender_id, SUM(amount) as total')->groupBy('sender_id')->pluck('total', 'sender_id')
            ->map(fn ($t) => Live::fanLevel((float) $t))->all();
        $mods = $live->moderators()->pluck('user_id')->all();
        return $messages->map(fn ($m) => static::payload($m, $levels, $mods))->values()->all();
    }
}
