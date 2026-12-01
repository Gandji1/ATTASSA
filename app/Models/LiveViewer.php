<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class LiveViewer extends Model {
    protected $fillable = ['live_id','user_id','joined_at','left_at'];
    protected $casts = ['joined_at'=>'datetime','left_at'=>'datetime'];
    public function live() { return $this->belongsTo(Live::class); }
    public function user() { return $this->belongsTo(User::class); }
}
