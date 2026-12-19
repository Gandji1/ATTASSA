<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Vente sécurisée : l'argent de l'acheteur est conservé par Attasa jusqu'à la remise de l'article. */
class MarketplaceOrder extends Model
{
    /** Statuts où l'argent est encore en séquestre. */
    public const HELD = ['paid', 'delivered', 'disputed'];
    public const STATUS_LABELS = [
        'paid'      => 'Payé — en attente de remise',
        'delivered' => 'Remis — confirmation attendue',
        'disputed'  => 'Litige en cours',
        'released'  => 'Terminé — vendeur payé',
        'refunded'  => 'Remboursé',
    ];

    protected $fillable = ['reference', 'listing_id', 'buyer_id', 'seller_id', 'amount', 'commission', 'seller_amount', 'currency', 'status', 'closed_reason',
        'paid_at', 'delivered_at', 'release_at', 'deliver_by', 'released_at', 'refunded_at', 'seller_reminded_at', 'disputed_at', 'dispute_reason', 'seller_reply', 'resolved_by', 'admin_note'];
    protected $casts = ['amount' => 'decimal:2', 'commission' => 'decimal:2', 'seller_amount' => 'decimal:2',
        'paid_at' => 'datetime', 'delivered_at' => 'datetime', 'release_at' => 'datetime', 'deliver_by' => 'datetime',
        'released_at' => 'datetime', 'refunded_at' => 'datetime', 'seller_reminded_at' => 'datetime', 'disputed_at' => 'datetime'];

    public function listing() { return $this->belongsTo(MarketplaceListing::class, 'listing_id')->withTrashed(); }
    public function buyer()   { return $this->belongsTo(User::class, 'buyer_id'); }
    public function seller()  { return $this->belongsTo(User::class, 'seller_id'); }
    public function isHeld(): bool { return in_array($this->status, self::HELD, true); }
    public function label(): string { return self::STATUS_LABELS[$this->status] ?? $this->status; }
}
