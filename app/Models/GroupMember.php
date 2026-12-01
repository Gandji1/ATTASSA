<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class GroupMember extends Model {
    protected $fillable = ['group_id','user_id','role','status','question_answers','invited_by','approved_at','badges'];
    protected $casts = ['question_answers'=>'array','badges'=>'array','approved_at'=>'datetime'];
    public function group()     { return $this->belongsTo(Group::class); }
    public function user()      { return $this->belongsTo(User::class); }
    public function invitedBy() { return $this->belongsTo(User::class,'invited_by'); }
}
