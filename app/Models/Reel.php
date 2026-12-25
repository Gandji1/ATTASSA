<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Reel extends Model {
    protected $fillable = ['user_id','post_id','video_path','thumbnail','duration','audio_name','audio_artist','audio_path','original_reel_id','views_count','shares_count','allow_remix','remix_type','sound_id','allow_duet','allow_stitch','allow_sound','reply_comment_id','reply_quote_name','reply_quote_text','from_post'];
    protected $casts = ['from_post' => 'boolean', 'allow_remix' => 'boolean', 'allow_duet' => 'boolean', 'allow_stitch' => 'boolean', 'allow_sound' => 'boolean', 'duration' => 'integer'];
    public const TYPES = ['duet' => 'Duo', 'stitch' => 'Collage', 'sound' => 'Son', 'reply' => 'Réponse'];
    public function user()         { return $this->belongsTo(User::class); }
    public function post()         { return $this->belongsTo(Post::class); }
    public function originalReel() { return $this->belongsTo(Reel::class,'original_reel_id'); }
    public function remixes()      { return $this->hasMany(Reel::class,'original_reel_id'); }
    public function sound()        { return $this->belongsTo(Sound::class); }
    public function replyComment() { return $this->belongsTo(Comment::class, 'reply_comment_id'); }
    public function replies()      { return $this->hasMany(Reel::class,'original_reel_id')->where('remix_type', 'reply'); }
    public function duets()        { return $this->hasMany(Reel::class,'original_reel_id')->where('remix_type', 'duet'); }
    public function stitches()     { return $this->hasMany(Reel::class,'original_reel_id')->where('remix_type', 'stitch'); }

    /** Le réglage général « remix » doit être ouvert, puis le réglage propre à chaque forme (duo, collage, son). */
    public function allowsDuet(): bool   { return $this->allow_remix && $this->allow_duet; }
    public function allowsStitch(): bool { return $this->allow_remix && $this->allow_stitch; }
    public function allowsSound(): bool  { return $this->allow_remix && $this->allow_sound; }
    /** Comme allows(), mais l'auteur peut toujours créer à partir de sa propre vidéo (duo, collage, son, remix), quels que soient ses réglages pour les autres. */
    public function allowsFor(User $viewer, string $mode): bool
    {
        return (int) $this->user_id === (int) $viewer->id || $this->allows($mode);
    }
    public function allows(string $mode): bool
    {
        return match ($mode) { 'duet' => $this->allowsDuet(), 'stitch' => $this->allowsStitch(), 'sound' => $this->allowsSound(), default => (bool) $this->allow_remix };
    }
    /** Reels du fil (les fiches créées pour une vidéo de publication ordinaire n'y figurent pas). */
    public function scopeInFeed(Builder $q): Builder { return $q->where('reels.from_post', false); }

    /** Créations faites à partir de cette vidéo et visibles par le membre : duos, collages, sons, réponses. */
    public function scopeCreationsOf(Builder $q, Reel $original, User $viewer): Builder
    {
        return $q->visibleTo($viewer)->where('reels.original_reel_id', $original->id);
    }

    /** La « vidéo » a été fabriquée à partir d'une publication audio. */
    public function isFromAudio(): bool { return str_starts_with((string) $this->video_path, \App\Services\ReelComposer::AUDIO_CARD_DIR); }

    public function getVideoUrlAttribute(): string { return media_url($this->video_path) ?? ''; }
    public function getThumbnailUrlAttribute(): ?string { return $this->thumbnail ? media_url($this->thumbnail) : null; }

    /** Reels dont la publication est visible par le membre (confidentialité, blocages, comptes masqués). */
    public function scopeVisibleTo(Builder $q, User $viewer): Builder
    {
        return $q->whereIn('reels.post_id', Post::visibleTo($viewer)->select('posts.id'));
    }
}
