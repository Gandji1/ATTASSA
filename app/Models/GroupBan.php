<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class GroupBan extends Model {
    protected $fillable = ['group_id','user_id','banned_by','reason','banned_until'];
    protected $casts = ['banned_until'=>'datetime'];
    public function group()    { return $this->belongsTo(Group::class); }
    public function user()     { return $this->belongsTo(User::class); }
    public function bannedBy() { return $this->belongsTo(User::class,'banned_by'); }
}
