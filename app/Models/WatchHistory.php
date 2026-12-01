<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class WatchHistory extends Model {
    protected $fillable = ['user_id','post_id','watched_seconds','completed'];
    protected $casts    = ['completed'=>'boolean'];
    public function user() { return $this->belongsTo(User::class); }
    public function post() { return $this->belongsTo(Post::class); }
}
