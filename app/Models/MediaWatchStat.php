<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Temps regardé (vidéo) ou écouté (audio) d'une publication, agrégé par jour. */
class MediaWatchStat extends Model
{
    protected $fillable = ['post_id', 'owner_id', 'day', 'kind', 'seconds', 'member_seconds', 'plays'];
    protected $casts = ['day' => 'date', 'seconds' => 'integer', 'member_seconds' => 'integer', 'plays' => 'integer'];

    public function post() { return $this->belongsTo(Post::class); }
    public function owner() { return $this->belongsTo(User::class, 'owner_id'); }
}
