<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
class Comment extends Model {
    use SoftDeletes;
    protected $fillable = ['post_id','user_id','parent_id','content','attachment','attachment_type','gif_url','mentioned_users','is_pinned','replies_count'];
    protected $casts = ['mentioned_users'=>'array','is_pinned'=>'boolean'];
    public function user()     { return $this->belongsTo(User::class); }
    public function post()     { return $this->belongsTo(Post::class); }
    public function parent()   { return $this->belongsTo(Comment::class,'parent_id'); }
    public function replies()  { return $this->hasMany(Comment::class,'parent_id')->orderBy('created_at'); }
    public function reactions(){ return $this->morphMany(Reaction::class,'reactable'); }
}
