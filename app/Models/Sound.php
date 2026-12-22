<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Un son réutilisable dans les reels (« Utiliser ce son »). Il vient :
 *  - d'un reel (piste extraite automatiquement) ............ origin = reel
 *  - d'un fichier du membre (audio OU vidéo, tout format) .... origin = upload
 *  - d'un enregistrement de la voix / d'un son ambiant ....... origin = record
 *  - de la bibliothèque Attasa, gérée par l'administration .... origin = library
 */
class Sound extends Model
{
    public const CATEGORIES = [
        'music' => 'Musique', 'fun' => 'Humour', 'dance' => 'Danse', 'voice' => 'Voix off', 'ambience' => 'Ambiance',
        'sport' => 'Sport', 'learn' => 'Éducation', 'other' => 'Autre',
    ];
    public const ORIGINS = ['reel' => 'Reel', 'upload' => 'Importé', 'record' => 'Enregistré', 'library' => 'Bibliothèque Attasa'];
    public const MAX_PER_USER = 200;

    protected $fillable = ['user_id', 'source_reel_id', 'title', 'artist', 'audio_path', 'duration', 'origin', 'category', 'visibility', 'status', 'error', 'license_note', 'rights_confirmed_at', 'import_opts'];
    protected $casts = ['duration' => 'integer', 'rights_confirmed_at' => 'datetime', 'import_opts' => 'array'];

    public function user()        { return $this->belongsTo(User::class); }
    public function sourceReel()  { return $this->belongsTo(Reel::class, 'source_reel_id'); }
    public function reels()       { return $this->hasMany(Reel::class); }
    public function favoritedBy() { return $this->belongsToMany(User::class, 'sound_favorites')->withTimestamps(); }
    public function isFavoriteOf(User $u): bool { return $this->favoritedBy()->whereKey($u->id)->exists(); }

    /**
     * Sons que ce membre peut utiliser : prêts, et soit à lui, soit publics ; pour un son tiré d'un reel, le reel doit être visible
     * par lui et ouvert aux remix et à l'usage du son (ou supprimé).
     */
    public function scopeUsableBy($q, User $viewer)
    {
        return $q->where('sounds.status', 'ready')->where(fn ($w) => $w->where('sounds.user_id', $viewer->id)->orWhere(fn ($p) => $p
            ->where('sounds.visibility', 'public')
            ->where(fn ($s) => $s->whereNull('sounds.source_reel_id')->orWhereIn('sounds.source_reel_id',
                Reel::visibleTo($viewer)->where('reels.allow_remix', true)->where('reels.allow_sound', true)->select('reels.id')))));
    }
    /** Reels faits avec ce son (hors reel d'origine). Utiliser : Sound::withUses()->… puis $sound->uses_count */
    public function scopeWithUses($q) { return $q->withCount(['reels as uses_count' => fn ($r) => $r->where('remix_type', 'sound')]); }
    public function getAudioUrlAttribute(): string { return $this->status === 'ready' ? (media_url($this->audio_path) ?? '') : ''; }
    public function getCategoryLabelAttribute(): ?string { return self::CATEGORIES[$this->category] ?? null; }
    public function isReady(): bool { return $this->status === 'ready'; }
    public function isOwnedBy(User $u): bool { return (int) $this->user_id === (int) $u->id; }

    /** Le son peut-il être utilisé par ce membre ? */
    public function usableBy(User $viewer): bool
    {
        if (! $this->isReady()) return false;
        if ($this->isOwnedBy($viewer)) return true;
        if ($this->visibility !== 'public') return false;
        $src = $this->sourceReel;
        if (! $src) return true;                       // reel d'origine supprimé, ou son importé : libre
        return $src->allowsSound() && Reel::visibleTo($viewer)->whereKey($src->id)->exists();
    }

    /** Le membre peut-il voir la fiche de ce son ? (un son privé n'est visible que par son auteur) */
    public function visibleTo(User $viewer): bool
    {
        return $this->isOwnedBy($viewer) || ($this->visibility === 'public' && $this->isReady());
    }
}
