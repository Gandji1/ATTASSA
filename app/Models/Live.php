<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Live extends Model {
    protected $fillable = ['user_id','liveable_type','liveable_id','title','description','thumbnail','stream_key','stream_url','playback_url','status','privacy','scheduled_at','started_at','ended_at','recording_path','peak_viewers','total_viewers','reactions_count','allow_comments','allow_reactions','is_multi','gifts_total','goal_label','goal_amount','pinned_message_id','slow_mode_seconds'];
    protected $casts = ['scheduled_at'=>'datetime','started_at'=>'datetime','ended_at'=>'datetime','allow_comments'=>'boolean','allow_reactions'=>'boolean','is_multi'=>'boolean','gifts_total'=>'decimal:2','goal_amount'=>'decimal:2'];
    public function user()     { return $this->belongsTo(User::class); }
    public function liveable() { return $this->morphTo(); }
    public function guests()   { return $this->hasMany(LiveGuest::class); }
    public function messages() { return $this->hasMany(LiveMessage::class)->orderBy('created_at'); }
    public function viewers()  { return $this->hasMany(LiveViewer::class); }
    public function badges()   { return $this->hasMany(LiveBadge::class); }
    public function moderators() { return $this->hasMany(LiveModerator::class); }
    public function restrictions() { return $this->hasMany(LiveRestriction::class); }
    public function battles() { return $this->hasMany(LiveBattle::class); }
    public function favorites() { return $this->hasMany(LiveFavorite::class); }
    public function isFavoriteOf(User $user): bool { return $this->favorites()->where('user_id', $user->id)->exists(); }
    public function getThumbnailUrlAttribute(): ?string { return $this->thumbnail ? media_url($this->thumbnail) : null; }
    public function isLive(): bool { return $this->status === 'live'; }

    /** Peut-on regarder (et discuter dans) ce live ? Hôte, invités acceptés, puis confidentialité + blocages. */
    public function canBeWatchedBy(User $viewer): bool
    {
        if ($viewer->id === $this->user_id) return true;
        if (in_array($this->status, ['cancelled'], true)) return false;
        if ($this->restrictionOf($viewer, 'kick')) return false;

        $bloque = UserBlock::where(fn ($q) => $q->where('blocker_id', $viewer->id)->where('blocked_id', $this->user_id))
            ->orWhere(fn ($q) => $q->where('blocker_id', $this->user_id)->where('blocked_id', $viewer->id))->exists();
        if ($bloque) return false;

        if ($this->guests()->where('user_id', $viewer->id)->whereIn('status', ['invited', 'joined'])->exists()) return true;

        return match ($this->privacy) {
            'public'  => true,
            'friends' => $viewer->friends()->where('users.id', $this->user_id)->exists(),
            default   => false,
        };
    }

    /** Invité autorisé à émettre (a accepté l'invitation). */
    public function isGuest(User $user): bool
    {
        return $this->guests()->where('user_id', $user->id)->where('status', 'joined')->exists();
    }

    public function currentViewersCount(): int
    {
        return $this->viewers()->whereNull('left_at')->count();
    }

    public function isModerator(User $user): bool
    {
        return $this->moderators()->where('user_id', $user->id)->exists();
    }

    /** Hôte ou modérateur nommé par l'hôte. */
    public function canModerate(User $user): bool
    {
        return $user->id === $this->user_id || $this->isModerator($user);
    }

    /** Sanction en cours (non expirée) d'un type donné contre ce spectateur. */
    public function restrictionOf(User $user, string $type): ?LiveRestriction
    {
        return $this->restrictions()->where('user_id', $user->id)->where('type', $type)->active()->first();
    }

    /** Duel en cours ; s'il est arrivé à échéance, il est clos au passage (et renvoie null). */
    public function activeBattle(): ?LiveBattle
    {
        $b = $this->battles()->where('status', 'active')->latest('id')->first();
        if ($b && $b->isDue()) {
            $b->finish();
            broadcast(new \App\Events\LiveSignal($this, 'battle', $b->payload()));
            return null;
        }
        return $b;
    }

    /** Un invité quitte la scène : son duel éventuel s'arrête. */
    public function endBattleOf(int $userId): void
    {
        $b = $this->battles()->where('status', 'active')->where('opponent_id', $userId)->first();
        if ($b && $b->finish()) broadcast(new \App\Events\LiveSignal($this, 'battle', $b->payload()));
    }

    /** Niveaux de fan : nombre de seuils franchis par le cumul des cadeaux d'un spectateur à cet hôte. */
    public static function fanLevel(float $total): int
    {
        return count(array_filter((array) config('live.fan_levels'), fn ($t) => $total >= $t));
    }

    /** Lives en cours que cet utilisateur peut voir, classés : amis d'abord, puis par audience. */
    /** Lives que peut voir un visiteur sans compte : publics, en cours, hôte non banni. */
    public static function discoverPublic()
    {
        return static::where('status', 'live')->where('privacy', 'public')->with('user')
            ->withCount(['viewers as watching_count' => fn ($q) => $q->whereNull('left_at')])
            ->whereIn('user_id', User::query()->where('is_banned', false)->where('is_active', true)->select('id'))
            ->orderByDesc('total_viewers')->orderByDesc('id')->get();
    }

    public static function discoverFor(User $me)
    {
        // Un seul aller-retour par critère (la base est distante) : blocages et expulsions en sous-requêtes, amis lus une fois par requête HTTP
        $amis = app(\App\Services\FeedService::class)->friendIds($me);

        return static::where('status', 'live')->with('user')->withCount(['viewers as watching_count' => fn ($q) => $q->whereNull('left_at')])
            ->whereNotIn('user_id', fn ($q) => $q->select('blocked_id')->from('user_blocks')->where('blocker_id', $me->id))
            ->whereNotIn('user_id', fn ($q) => $q->select('blocker_id')->from('user_blocks')->where('blocked_id', $me->id))
            ->whereNotIn('id', LiveRestriction::where('user_id', $me->id)->where('type', 'kick')->active()->select('live_id'))
            ->where(fn ($q) => $q->where('privacy', 'public')
                ->orWhere('user_id', $me->id)
                ->orWhere(fn ($f) => $f->where('privacy', 'friends')->whereIn('user_id', $amis)))
            ->orderByDesc('total_viewers')->orderByDesc('id')->get()
            ->sortBy(fn ($l) => $amis->contains($l->user_id) ? 0 : 1)->values();
    }
}
