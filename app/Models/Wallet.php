<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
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

    /** Portefeuille de l'utilisateur, créé s'il n'existe pas (évite de perdre un crédit). */
    public static function forUser(User $user): self
    {
        return static::firstOrCreate(['user_id' => $user->id]);
    }

    /**
     * Crédit atomique. Sécurisé : incrément SQL + écriture de la transaction
     * dans la même transaction de base de données.
     */
    public function credit(float $amount, string $description, ?string $reference = null): WalletTransaction
    {
        abort_if($amount <= 0, 400, 'Montant invalide.');
        return DB::transaction(function () use ($amount, $description, $reference) {
            static::whereKey($this->id)->update([
                'balance'      => DB::raw('balance + '.(float) $amount),
                'total_earned' => DB::raw('total_earned + '.(float) $amount),
            ]);
            $this->refresh();
            return $this->transactions()->create([
                'type'          => 'credit',
                'amount'        => $amount,
                'balance_after' => $this->balance,
                'description'   => $description,
                'reference'     => $reference ?? 'CR-'.Str::upper(Str::random(10)),
            ]);
        });
    }

    /**
     * Débit atomique. Sécurisé : le solde est vérifié ET décrémenté dans une
     * seule requête (UPDATE ... WHERE balance >= montant). Deux requêtes
     * simultanées ne peuvent plus dépenser deux fois le même solde.
     */
    public function debit(float $amount, string $description, ?string $reference = null): WalletTransaction
    {
        abort_if($amount <= 0, 400, 'Montant invalide.');
        return DB::transaction(function () use ($amount, $description, $reference) {
            $ok = static::whereKey($this->id)
                ->where('balance', '>=', $amount)
                ->update(['balance' => DB::raw('balance - '.(float) $amount)]);
            abort_if($ok === 0, 400, 'Solde insuffisant.');
            $this->refresh();
            return $this->transactions()->create([
                'type'          => 'debit',
                'amount'        => $amount,
                'balance_after' => $this->balance,
                'description'   => $description,
                'reference'     => $reference ?? 'DB-'.Str::upper(Str::random(10)),
            ]);
        });
    }

    /** Débit + crédit tout-ou-rien (si le crédit échoue, le débit est annulé). */
    public static function transfer(self $from, self $to, float $debit, float $credit, string $descOut, string $descIn, string $ref): void
    {
        DB::transaction(function () use ($from, $to, $debit, $credit, $descOut, $descIn, $ref) {
            $from->debit($debit, $descOut, $ref);
            if ($credit > 0) $to->credit($credit, $descIn, $ref.'-CR');
        });
    }

    public function checkPin(string $pin): bool
    {
        return $this->pin_hash && \Hash::check($pin, $this->pin_hash);
    }
}
