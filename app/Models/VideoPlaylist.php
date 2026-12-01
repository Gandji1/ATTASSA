<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class VideoPlaylist extends Model {
    protected $fillable = ['user_id','page_id','title','description','cover','privacy','videos_count'];
    protected $casts    = ['videos_count'=>'integer'];
    public function user()   { return $this->belongsTo(User::class); }
    public function page()   { return $this->belongsTo(Page::class); }
    public function videos() { return $this->belongsToMany(Post::class,'playlist_videos','playlist_id','post_id')->withPivot('sort_order')->orderBy('sort_order'); }
}
