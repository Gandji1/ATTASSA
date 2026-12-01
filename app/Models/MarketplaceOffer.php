<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class MarketplaceOffer extends Model {
    protected $fillable = ['listing_id','buyer_id','amount','status','message','conversation_id'];
    protected $casts = ['amount'=>'decimal:2'];
    public function listing()      { return $this->belongsTo(MarketplaceListing::class,'listing_id'); }
    public function buyer()        { return $this->belongsTo(User::class,'buyer_id'); }
    public function conversation() { return $this->belongsTo(Conversation::class); }
}
