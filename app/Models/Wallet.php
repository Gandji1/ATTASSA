<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Wallet extends Model
{
    protected $fillable = [
        'user_id','balance','pending_balance','total_earned','total_withdrawn',
        'currency','pin_hash','is_active',
    ];

    protected $casts = [
        'balance'         => 'decimal:2',
        'pending_balance' => 'decimal:2',
        'total_earned'    => 'decimal:2',
        'total_withdrawn' => 'decimal:2',
        'is_active'       => 'boolean',
    ];

    public function user()         { return $this->belongsTo(User::class); }
    public function transactions() { return $this->hasMany(WalletTransaction::class); }

    public function credit(float $amount, string $description, ?string $reference = null): WalletTransaction
    {
        $this->increment('balance', $amount);
        $this->increment('total_earned', $amount);

        return $this->transactions()->create([
            'type'          => 'credit',
            'amount'        => $amount,
            'balance_after' => $this->fresh()->balance,
            'description'   => $description,
            'reference'     => $reference ?? 'CR-'.Str::upper(Str::random(10)),
        ]);
    }

    public function debit(float $amount, string $description, ?string $reference = null): WalletTransaction
    {
        abort_if($this->balance < $amount, 400, 'Solde insuffisant.');
        $this->decrement('balance', $amount);

        return $this->transactions()->create([
            'type'          => 'debit',
            'amount'        => $amount,
            'balance_after' => $this->fresh()->balance,
            'description'   => $description,
            'reference'     => $reference ?? 'DB-'.Str::upper(Str::random(10)),
        ]);
    }

    public function checkPin(string $pin): bool
    {
        return $this->pin_hash && \Hash::check($pin, $this->pin_hash);
    }
}
