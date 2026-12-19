<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class LiveBadge extends Model {
    protected $fillable = ['live_id','sender_id','receiver_id','badge_type','amount','creator_amount','currency','quantity','battle_id'];
    protected $casts = ['amount'=>'decimal:2','creator_amount'=>'decimal:2'];
    public function live()     { return $this->belongsTo(Live::class); }
    public function sender()   { return $this->belongsTo(User::class,'sender_id'); }
    public function receiver() { return $this->belongsTo(User::class,'receiver_id'); }
}
