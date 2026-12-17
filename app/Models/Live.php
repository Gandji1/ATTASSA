<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Live extends Model {
    protected $fillable = ['user_id','liveable_type','liveable_id','title','description','thumbnail','stream_key','stream_url','playback_url','status','privacy','scheduled_at','started_at','ended_at','recording_path','peak_viewers','total_viewers','reactions_count','allow_comments','allow_reactions','is_multi'];
    protected $casts = ['scheduled_at'=>'datetime','started_at'=>'datetime','ended_at'=>'datetime','allow_comments'=>'boolean','allow_reactions'=>'boolean','is_multi'=>'boolean'];
    public function user()     { return $this->belongsTo(User::class); }
    public function liveable() { return $this->morphTo(); }
    public function guests()   { return $this->hasMany(LiveGuest::class); }
    public function messages() { return $this->hasMany(LiveMessage::class)->orderBy('created_at'); }
    public function viewers()  { return $this->hasMany(LiveViewer::class); }
    public function badges()   { return $this->hasMany(LiveBadge::class); }
    public function getThumbnailUrlAttribute(): ?string { return $this->thumbnail ? media_url($this->thumbnail) : null; }
    public function isLive(): bool { return $this->status === 'live'; }

    /** Peut-on regarder (et discuter dans) ce live ? Hôte, invités acceptés, puis confidentialité + blocages. */
    public function canBeWatchedBy(User $viewer): bool
    {
        if ($viewer->id === $this->user_id) return true;
        if (in_array($this->status, ['cancelled'], true)) return false;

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
}
