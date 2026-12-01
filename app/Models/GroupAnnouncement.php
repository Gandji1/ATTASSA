<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class GroupAnnouncement extends Model {
    protected $fillable = ['group_id','post_id','pinned_by'];
    public function group()    { return $this->belongsTo(Group::class); }
    public function post()     { return $this->belongsTo(Post::class); }
    public function pinnedBy() { return $this->belongsTo(User::class,'pinned_by'); }
}
