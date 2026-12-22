<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PaymentTransaction extends Model
{
    protected $fillable = [
        'user_id', 'provider', 'purpose', 'reference', 'amount', 'currency', 'status',
        'provider_status', 'provider_method', 'payment_url', 'provider_data', 'paid_at', 'credited_at', 'provider_ref',
    ];

    protected $casts = [
        'amount'        => 'decimal:2',
        'provider_data' => 'array',
        'paid_at'       => 'datetime',
        'credited_at'   => 'datetime',
    ];

    public function user() { return $this->belongsTo(User::class); }
}
