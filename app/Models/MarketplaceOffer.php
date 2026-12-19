<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class MarketplaceOffer extends Model {
    public const OPEN = ['pending', 'countered'];
    public const STATUS_LABELS = ['pending' => 'En attente', 'accepted' => 'Acceptée', 'declined' => 'Refusée', 'countered' => 'Contre-offre'];

    protected $fillable = ['listing_id','buyer_id','amount','status','message','conversation_id','counter_amount','response_message','responded_at'];
    protected $casts = ['amount'=>'decimal:2','counter_amount'=>'decimal:2','responded_at'=>'datetime'];
    public function listing()      { return $this->belongsTo(MarketplaceListing::class,'listing_id'); }
    public function buyer()        { return $this->belongsTo(User::class,'buyer_id'); }
    public function conversation() { return $this->belongsTo(Conversation::class); }
    public function isOpen(): bool { return in_array($this->status, self::OPEN, true); }
}
