<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Star extends Model {
    protected $fillable = ['sender_id','receiver_id','starable_type','starable_id','amount','price_per_star','currency','total_price','payment_reference'];
    protected $casts    = ['amount'=>'integer','price_per_star'=>'decimal:2','total_price'=>'decimal:2'];
    public function sender()    { return $this->belongsTo(User::class,'sender_id'); }
    public function receiver()  { return $this->belongsTo(User::class,'receiver_id'); }
    public function starable()  { return $this->morphTo(); }
}
