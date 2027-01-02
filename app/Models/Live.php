<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Live extends Model {
    protected $fillable = ['user_id','liveable_type','liveable_id','title','description','thumbnail','stream_key','stream_url','playback_url','status','privacy','scheduled_at','started_at','ended_at','recording_path','peak_viewers','total_viewers','reactions_count','allow_comments','allow_reactions','is_multi','gifts_total','goal_label','goal_amount','pinned_message_id','slow_mode_seconds','record','allow_download','rec_key','rec_mime','rec_last_at','replay_status','replay_duration','replay_size','replay_views','replay_thumbnail','replay_public','layout','layout_focus','layout_slots','allow_join_requests','pinned_listing_id','lien','liens'];
    protected $casts = ['lien'=>'array','liens'=>'array','layout_slots'=>'array','scheduled_at'=>'datetime','started_at'=>'datetime','ended_at'=>'datetime','allow_comments'=>'boolean','allow_reactions'=>'boolean','is_multi'=>'boolean','gifts_total'=>'decimal:2','goal_amount'=>'decimal:2','record'=>'boolean','allow_download'=>'boolean','replay_public'=>'boolean','rec_last_at'=>'datetime','allow_join_requests'=>'boolean','layout_focus'=>'integer'];

    protected static function booted(): void
    {
        // Un live qui commence ou s'arrête apparaît / disparaît chez les autres sans recharger
        static::saved(function (Live $live) {
            $bouge = $live->wasRecentlyCreated ? $live->status === 'live' : $live->wasChanged('status');
            if ($bouge && $live->privacy !== 'only_me') \App\Events\FeedUpdated::signaler('live', $live->id, $live->user_id);
        });

        // Fin du live (par n'importe quel chemin) : on assemble la rediffusion quand les derniers morceaux sont arrivés
        static::updated(function (Live $live) {
            if ($live->wasChanged('status') && $live->status === 'ended' && $live->rec_key && $live->replay_status === 'recording') {
                \App\Jobs\AssembleLiveReplayJob::dispatch($live->id)->delay(now()->addSeconds((int) config('live.replay.assemble_delay', 20)));
            }
        });
    }
    public function user()     { return $this->belongsTo(User::class); }
    public function liveable() { return $this->morphTo(); }
    public function guests()   { return $this->hasMany(LiveGuest::class); }
    public function messages() { return $this->hasMany(LiveMessage::class)->orderBy('created_at'); }
    public function viewers()  { return $this->hasMany(LiveViewer::class); }
    public function badges()   { return $this->hasMany(LiveBadge::class); }
    public function moderators() { return $this->hasMany(LiveModerator::class); }
    /** Boutique en direct : l'article du Marketplace mis en avant pendant le live. */
    public function pinnedListing() { return $this->belongsTo(MarketplaceListing::class, 'pinned_listing_id'); }
    public function restrictions() { return $this->hasMany(LiveRestriction::class); }
    public function battles() { return $this->hasMany(LiveBattle::class); }
    public function favorites() { return $this->hasMany(LiveFavorite::class); }
    public function isFavoriteOf(User $user): bool { return $this->favorites()->where('user_id', $user->id)->exists(); }
    public function getThumbnailUrlAttribute(): ?string { return $this->thumbnail ? media_url($this->thumbnail) : null; }
    public function isLive(): bool { return $this->status === 'live'; }

    // ── Rediffusion ──────────────────────────────────────────────
    /** Date à laquelle l'enregistrement sera effacé (null = jamais, ou live pas encore terminé). */
    public function replayExpiresAt(): ?\Illuminate\Support\Carbon
    {
        $days = (int) config('live.replay.retention_days');
        return $days > 0 && $this->ended_at ? $this->ended_at->copy()->addDays($days) : null;
    }

    public function hasReplay(): bool { return $this->replay_status === 'ready' && filled($this->recording_path); }
    public function getReplayUrlAttribute(): ?string { return $this->hasReplay() ? media_url($this->recording_path) : null; }
    public function getReplayThumbUrlAttribute(): ?string { return media_url($this->replay_thumbnail ?: $this->thumbnail); }

    /** Qui peut regarder la rediffusion : mêmes règles que le live (confidentialité, blocages), visiteur sans compte = lives publics. */
    public function replayVisibleTo(?User $viewer): bool
    {
        if (! $this->hasReplay()) return false;
        // Tant que l'hôte n'a pas choisi de rediffuser, l'enregistrement n'est qu'à lui
        if (! $this->replay_public) return $viewer !== null && $viewer->id === $this->user_id;
        if (! $this->user || $this->user->is_banned || ! $this->user->is_active) return $viewer?->id === $this->user_id;
        if (! $viewer) return $this->privacy === 'public';
        if ($viewer->id === $this->user_id) return true;
        if (! $this->canBeWatchedBy($viewer)) return false;
        return true;
    }

    /** Téléchargement : l'hôte l'autorise, ou on est l'hôte / l'équipe de modération. */
    public function replayDownloadableBy(?User $viewer): bool
    {
        if (! $viewer) return false;
        return $this->allow_download || $viewer->id === $this->user_id || $viewer->hasAnyRole(['admin', 'moderator', 'super-admin']);
    }

    /** Rediffusions prêtes que ce membre (ou un visiteur) peut voir, les plus récentes d'abord. */
    public static function replaysFor(?User $me, int $limit = 24)
    {
        $q = static::where('replay_status', 'ready')->where('replay_public', true)->whereNotNull('recording_path')->with('user')
            ->whereIn('user_id', User::query()->where('is_banned', false)->where('is_active', true)->select('id'));
        if (! $me) return $q->where('privacy', 'public')->latest('ended_at')->limit($limit)->get();
        $amis = app(\App\Services\FeedService::class)->friendIds($me);
        return $q
            ->whereNotIn('user_id', fn ($b) => $b->select('blocked_id')->from('user_blocks')->where('blocker_id', $me->id))
            ->whereNotIn('user_id', fn ($b) => $b->select('blocker_id')->from('user_blocks')->where('blocked_id', $me->id))
            ->where(fn ($w) => $w->where('privacy', 'public')->orWhere('user_id', $me->id)
                ->orWhere(fn ($f) => $f->where('privacy', 'friends')->whereIn('user_id', $amis)))
            ->latest('ended_at')->limit($limit)->get();
    }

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
    /** Dispositions de l'écran proposées à l'hôte quand plusieurs personnes sont à l'image. */
    public const LAYOUTS = ['auto', 'grid', 'split', 'spotlight', 'side', 'float', 'solo', 'stack', 'strip'];

    public function isGuest(User $user): bool
    {
        return $this->guests()->where('user_id', $user->id)->where('status', 'joined')->exists();
    }

    public function currentViewersCount(): int
    {
        return $this->viewers()->whereNull('left_at')->distinct()->count('user_id');
    }

    /**
     * Cette personne est dans le live : elle doit figurer dans la liste des présents (sinon l'hôte ne la retrouve pas pour lui
     * offrir un cadeau). Renvoie null si elle y était déjà, true si elle revient après une courte coupure, false si elle arrive.
     */
    public function marquerPresent(User $user): ?bool
    {
        if ($user->id === $this->user_id) return null;

        return \Illuminate\Support\Facades\DB::transaction(function () use ($user) {
            $miennes = fn () => $this->viewers()->where('user_id', $user->id);
            if ($miennes()->whereNull('left_at')->exists()) return null;
            $deja = $miennes()->exists();
            $retour = $deja && $miennes()->where('left_at', '>=', now()->subMinutes(3))->exists();
            $this->viewers()->create(['user_id' => $user->id, 'joined_at' => now()]);
            if (! $deja) $this->increment('total_viewers');
            $presents = $this->currentViewersCount();
            static::whereKey($this->id)->where('peak_viewers', '<', $presents)->update(['peak_viewers' => $presents]);

            return $retour;
        });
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

    /**
     * Duel en cours ; s'il est arrivé à échéance, il est clos au passage. Renvoie alors la manche suivante d'un match relancé
     * automatiquement, sinon null.
     */
    public function activeBattle(): ?LiveBattle
    {
        $b = $this->battles()->where('status', 'active')->latest('id')->first();
        if (! $b || ! $b->isDue()) return $b;

        // En transaction : deux demandes simultanées ne créent qu'une seule manche suivante, et la seconde la voit.
        [$clos, $suite] = \Illuminate\Support\Facades\DB::transaction(function () use ($b) {
            if (! $b->finish()) return [false, null];
            return [true, $b->nextRound()];
        });
        if (! $clos) return $this->battles()->where('status', 'active')->latest('id')->first();
        broadcast(new \App\Events\LiveSignal($this, 'battle', ($suite ?? $b)->payload()));
        return $suite;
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
