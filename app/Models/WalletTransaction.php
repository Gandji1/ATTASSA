<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class WalletTransaction extends Model {
    protected $fillable = ['wallet_id','type','amount','fee','balance_after','dotation_amount','currency','description','reference','status','transactionable_type','transactionable_id','metadata'];
    protected $casts = ['amount'=>'decimal:2','fee'=>'decimal:2','balance_after'=>'decimal:2','dotation_amount'=>'decimal:2','metadata'=>'array'];
    public function wallet()           { return $this->belongsTo(Wallet::class); }
    public function transactionable()  { return $this->morphTo(); }
}
