<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class FriendList extends Model {
    protected $fillable = ['user_id','name','is_default'];
    protected $casts    = ['is_default' => 'boolean'];
    public function user()    { return $this->belongsTo(User::class); }
    public function members() { return $this->hasMany(FriendListMember::class, 'friend_list_id'); }
    public function friends() { return $this->belongsToMany(User::class, 'friend_list_members', 'friend_list_id', 'user_id')->withTimestamps(); }
}
