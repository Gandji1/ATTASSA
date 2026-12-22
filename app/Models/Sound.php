<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Piste audio d'un reel, réutilisable par les autres membres (« Utiliser ce son »). */
class Sound extends Model
{
    protected $fillable = ['user_id', 'source_reel_id', 'title', 'artist', 'audio_path', 'duration'];
    protected $casts = ['duration' => 'integer'];

    public function user()        { return $this->belongsTo(User::class); }
    public function sourceReel()  { return $this->belongsTo(Reel::class, 'source_reel_id'); }
    public function reels()       { return $this->hasMany(Reel::class); }
    public function favoritedBy() { return $this->belongsToMany(User::class, 'sound_favorites')->withTimestamps(); }
    public function isFavoriteOf(User $u): bool { return $this->favoritedBy()->whereKey($u->id)->exists(); }

    /** Sons que ce membre peut utiliser : reel d'origine supprimé, ou visible par lui et ouvert aux remix et à l'usage du son. */
    public function scopeUsableBy($q, User $viewer)
    {
        return $q->where(fn ($w) => $w->whereNull('sounds.source_reel_id')->orWhereIn('sounds.source_reel_id',
            Reel::visibleTo($viewer)->where('reels.allow_remix', true)->where('reels.allow_sound', true)->select('reels.id')));
    }
    /** Reels faits avec ce son (hors reel d'origine). Utiliser : Sound::withUses()->… puis $sound->uses_count */
    public function scopeWithUses($q) { return $q->withCount(['reels as uses_count' => fn ($r) => $r->where('remix_type', 'sound')]); }
    public function getAudioUrlAttribute(): string { return media_url($this->audio_path) ?? ''; }

    /** Le son peut-il être utilisé par ce membre ? (reel d'origine visible et son autorisé ; reel d'origine supprimé : libre) */
    public function usableBy(User $viewer): bool
    {
        $src = $this->sourceReel;
        if (! $src) return true;
        return $src->allowsSound() && Reel::visibleTo($viewer)->whereKey($src->id)->exists();
    }
}
