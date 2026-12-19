<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
/** Audience personnalisée d'une publication : listes d'amis incluses ou exclues. */
class PostAudience extends Model {
    protected $fillable = ['post_id','friend_list_id','mode'];
    public function post() { return $this->belongsTo(Post::class); }
    public function list() { return $this->belongsTo(FriendList::class, 'friend_list_id'); }
}
