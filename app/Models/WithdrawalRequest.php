<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class WithdrawalRequest extends Model
{
    protected $fillable = [
        'user_id', 'payment_method_id', 'reference', 'amount', 'fee', 'net_amount', 'currency',
        'destination', 'status', 'reviewed_by', 'reviewed_at', 'payout_reference', 'rejection_reason', 'payout_error', 'payout_attempted_at', 'payout_provider',
    ];

    protected $casts = [
        'amount'      => 'decimal:2',
        'fee'         => 'decimal:2',
        'net_amount'  => 'decimal:2',
        'destination' => 'array',
        'reviewed_at' => 'datetime',
        'payout_attempted_at' => 'datetime',
    ];

    public function user()          { return $this->belongsTo(User::class); }
    public function paymentMethod() { return $this->belongsTo(PaymentMethod::class); }
    public function reviewer()      { return $this->belongsTo(User::class, 'reviewed_by'); }
}
