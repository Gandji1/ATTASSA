<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class FriendListMember extends Model {
    protected $fillable = ['list_id','friend_id'];
    public function list()   { return $this->belongsTo(FriendList::class,'list_id'); }
    public function friend() { return $this->belongsTo(User::class,'friend_id'); }
}
