<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class LiveGuest extends Model {
    protected $fillable = ['live_id','user_id','status','joined_at'];
    protected $casts = ['joined_at'=>'datetime'];
    public function live() { return $this->belongsTo(Live::class); }
    public function user() { return $this->belongsTo(User::class); }
}
