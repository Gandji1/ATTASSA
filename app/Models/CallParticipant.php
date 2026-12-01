<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class CallParticipant extends Model {
    protected $fillable = ['call_id','user_id','status','joined_at','left_at','is_muted','video_off'];
    protected $casts = ['joined_at'=>'datetime','left_at'=>'datetime','is_muted'=>'boolean','video_off'=>'boolean'];
    public function call() { return $this->belongsTo(Call::class); }
    public function user() { return $this->belongsTo(User::class); }
}
