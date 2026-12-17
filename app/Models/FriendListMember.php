<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class FriendListMember extends Model {
    protected $fillable = ['friend_list_id','user_id'];
    public function list()   { return $this->belongsTo(FriendList::class, 'friend_list_id'); }
    public function friend() { return $this->belongsTo(User::class, 'user_id'); }
}
