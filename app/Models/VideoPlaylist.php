<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class VideoPlaylist extends Model {
    protected $fillable = ['user_id','page_id','title','description','cover','privacy','videos_count'];
    protected $casts    = ['videos_count'=>'integer'];
    public function user()   { return $this->belongsTo(User::class); }
    public function page()   { return $this->belongsTo(Page::class); }
    public function videos() { return $this->belongsToMany(Post::class,'playlist_videos','playlist_id','post_id')->withPivot('sort_order')->orderBy('playlist_videos.sort_order'); }

    /** Propriétaire ou, pour une playlist de page, équipe éditoriale de la page. */
    public function canBeManagedBy(User $u): bool
    {
        return $this->user_id === $u->id || ($this->page_id && $this->page?->userCan($u->id, 'publish'));
    }

    /** Publique et sans blocage avec le propriétaire, ou gérée par le membre. */
    public function canBeSeenBy(User $u): bool
    {
        if ($this->canBeManagedBy($u) || $u->hasRole(['super-admin', 'admin', 'moderator'])) return true;
        return $this->privacy === 'public' && ! ($this->user && $u->isBlockedWith($this->user));
    }

    public function recount(): void { $this->forceFill(['videos_count' => $this->videos()->count()])->saveQuietly(); }
}
