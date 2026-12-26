<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Conversation extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'type','name','avatar','created_by','listing_id','description','link_token','is_active',
        'ephemeral_seconds','admins_only',
    ];

    protected $casts = [
        'is_active'   => 'boolean',
        'admins_only' => 'boolean',
    ];

    // ─── Relations ────────────────────────────────────────────────────────────
    public function creator()      { return $this->belongsTo(User::class, 'created_by'); }
    public function participants() { return $this->belongsToMany(User::class, 'conversation_participants')->withPivot('role','is_muted','is_archived','last_read_at','joined_at','left_at','pinned_at','muted_until','is_favorite','marked_unread','cleared_upto','hidden_at')->withTimestamps(); }
    public function messages()     { return $this->hasMany(Message::class); }
    public function lastMessage()  { return $this->hasOne(Message::class)->where('is_deleted_for_all', false)->latest(); }
    public function pinnedMessages(){ return $this->hasMany(PinnedMessage::class); }

    // ─── Helpers ─────────────────────────────────────────────────────────────
    /** Conversation privée entre deux membres (créée si elle n'existe pas encore). */
    public static function privateBetween(User $a, User $b): self
    {
        $existing = static::where('type', 'private')->whereNull('listing_id')
            ->whereHas('participants', fn ($q) => $q->where('users.id', $a->id))
            ->whereHas('participants', fn ($q) => $q->where('users.id', $b->id))
            ->first();
        if ($existing) return $existing;

        $conv = static::create(['type' => 'private', 'created_by' => $a->id]);
        $conv->participants()->attach([$a->id, $b->id]);
        return $conv;
    }

    /** Discussion dédiée à une annonce Marketplace : une par (annonce, acheteur) ; écrire pour un autre produit du même vendeur en ouvre une autre. */
    public static function forListing(MarketplaceListing $listing, User $buyer): self
    {
        $existing = static::where('type', 'private')->where('listing_id', $listing->id)
            ->whereHas('participants', fn ($q) => $q->where('users.id', $buyer->id))
            ->whereHas('participants', fn ($q) => $q->where('users.id', $listing->user_id))
            ->first();
        if ($existing) {
            $existing->participants()->updateExistingPivot($buyer->id, ['is_archived' => false]);
            return $existing;
        }
        $conv = static::create(['type' => 'private', 'created_by' => $buyer->id, 'listing_id' => $listing->id]);
        $conv->participants()->attach([$buyer->id, $listing->user_id]);
        return $conv;
    }

    public function listing() { return $this->belongsTo(MarketplaceListing::class, 'listing_id')->withTrashed(); }

    public function unreadCountFor(int $userId): int
    {
        $pivot = $this->participants()->where('users.id', $userId)->first()?->pivot;
        if (!$pivot || !$pivot->last_read_at) {
            return $this->messages()->where('sender_id','!=', $userId)->where('is_deleted_for_all', false)->count();
        }
        return $this->messages()
            ->where('sender_id', '!=', $userId)
            ->where('created_at', '>', $pivot->last_read_at)
            ->where('is_deleted_for_all', false)
            ->count();
    }

    public function getAvatarUrlAttribute(): ?string
    {
        return $this->avatar ? media_apercu($this->avatar, 'avatar') : null;
    }

    /** Participants actuels (ceux qui n'ont pas quitté la conversation). */
    public function activeParticipants() { return $this->participants()->wherePivotNull('left_at'); }

    public function hasActiveMember(int $userId): bool
    {
        return $this->activeParticipants()->where('users.id', $userId)->exists();
    }

    public function isAdminOf(int $userId): bool
    {
        return $this->activeParticipants()->where('users.id', $userId)->wherePivot('role', 'admin')->exists();
    }

    /** Limite d'une discussion de groupe (créateur compris). */
    public const MAX_MEMBERS = 250;

    // ─── Scopes ───────────────────────────────────────────────────────────────
    public function scopeForUser($query, int $userId)
    {
        return $query->whereHas('participants', fn($q) => $q->where('users.id', $userId)->whereNull('conversation_participants.left_at'));
    }
}
