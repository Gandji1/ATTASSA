<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Tip extends Model {
    protected $fillable = ['sender_id','receiver_id','tippable_type','tippable_id','amount','currency','message','payment_reference'];
    protected $casts    = ['amount'=>'decimal:2'];
    public function sender()   { return $this->belongsTo(User::class,'sender_id'); }
    public function receiver() { return $this->belongsTo(User::class,'receiver_id'); }
    public function tippable() { return $this->morphTo(); }
}
