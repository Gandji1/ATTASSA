<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Reel extends Model {
    protected $fillable = ['user_id','post_id','video_path','thumbnail','duration','audio_name','audio_artist','audio_path','original_reel_id','views_count','shares_count','allow_remix'];
    protected $casts = ['allow_remix' => 'boolean', 'duration' => 'integer'];
    public function user()         { return $this->belongsTo(User::class); }
    public function post()         { return $this->belongsTo(Post::class); }
    public function originalReel() { return $this->belongsTo(Reel::class,'original_reel_id'); }
    public function remixes()      { return $this->hasMany(Reel::class,'original_reel_id'); }
    public function getVideoUrlAttribute(): string { return media_url($this->video_path) ?? ''; }
    public function getThumbnailUrlAttribute(): ?string { return $this->thumbnail ? media_url($this->thumbnail) : null; }

    /** Reels dont la publication est visible par le membre (confidentialité, blocages, comptes masqués). */
    public function scopeVisibleTo(Builder $q, User $viewer): Builder
    {
        return $q->whereIn('reels.post_id', Post::visibleTo($viewer)->select('posts.id'));
    }
}
