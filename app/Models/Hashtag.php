<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Hashtag extends Model {
    protected $fillable = ['name','posts_count'];
    public function posts() { return $this->morphedByMany(Post::class,'hashtaggable'); }
}
