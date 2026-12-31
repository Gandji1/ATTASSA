<?php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class Wallet extends Model
{
    protected $fillable = [
        'user_id','balance','pending_balance','total_earned','total_withdrawn',
        'currency','pin_hash','pin_attempts','pin_locked_until','is_active','dotation_balance',
    ];

    protected $casts = [
        'balance'         => 'decimal:2',
        'pending_balance' => 'decimal:2',
        'dotation_balance' => 'decimal:2',
        'total_earned'    => 'decimal:2',
        'total_withdrawn' => 'decimal:2',
        'is_active'       => 'boolean',
        'pin_locked_until' => 'datetime',
    ];

    public function user()         { return $this->belongsTo(User::class); }
    public function transactions() { return $this->hasMany(WalletTransaction::class); }

    /** Portefeuille de l'utilisateur, créé s'il n'existe pas (évite de perdre un crédit). */
    public static function forUser(User $user): self
    {
        $wallet = static::firstOrCreate(['user_id' => $user->id]);
        // Un portefeuille tout juste créé n'a que les colonnes saisies : on relit pour avoir les valeurs par défaut (actif, soldes…).
        return $wallet->wasRecentlyCreated ? $wallet->refresh() : $wallet;
    }

    /** « Mon argent » : tout sauf la dotation. Les deux sommes sont toujours présentées séparément, jamais additionnées. */
    public function partArgent(): float
    {
        return round(max(0.0, (float) $this->balance - $this->partDotation()), 2);
    }

    public function partDotation(): float
    {
        return round(max(0.0, min((float) $this->dotation_balance, (float) $this->balance)), 2);
    }

    /**
     * Crédit atomique. Sécurisé : incrément SQL + écriture de la transaction
     * dans la même transaction de base de données.
     *
     * $dotation : part du montant qui reste de la dotation de bienvenue chez celui qui la reçoit (voir Services\Dotation).
     */
    public function credit(float $amount, string $description, ?string $reference = null, float $dotation = 0.0): WalletTransaction
    {
        abort_if($amount <= 0, 400, 'Montant invalide.');
        $dotation = round(max(0.0, min($dotation, $amount)), 2);

        return DB::transaction(function () use ($amount, $description, $reference, $dotation) {
            static::whereKey($this->id)->update([
                'balance'          => DB::raw('balance + '.(float) $amount),
                'dotation_balance' => DB::raw('dotation_balance + '.$dotation),
                'total_earned'     => DB::raw('total_earned + '.round($amount - $dotation, 2)),
            ]);
            $this->refresh();
            return $this->transactions()->create([
                'type'            => 'credit',
                'amount'          => $amount,
                'dotation_amount' => $dotation,
                'balance_after'   => $this->balance,
                'description'     => $description,
                'reference'       => $reference ?? 'CR-'.Str::upper(Str::random(10)),
            ]);
        });
    }

    /**
     * Débit atomique. Sécurisé : la ligne est verrouillée, puis le solde est vérifié ET décrémenté dans la même
     * requête (UPDATE ... WHERE balance >= montant). Deux requêtes simultanées ne peuvent plus dépenser deux fois
     * le même solde. La dotation de bienvenue est dépensée en premier.
     *
     * $sansDotation : paiement à un autre membre (vente, envoi) ou retrait — seule l'autre part du solde peut servir.
     */
    public function debit(float $amount, string $description, ?string $reference = null, bool $sansDotation = false): WalletTransaction
    {
        abort_if($amount <= 0, 400, 'Montant invalide.');

        return DB::transaction(function () use ($amount, $description, $reference, $sansDotation) {
            $ligne = static::whereKey($this->id)->lockForUpdate()->first(['id', 'balance', 'dotation_balance']);
            $solde = (float) $ligne->balance;
            $offert = min((float) $ligne->dotation_balance, $solde);
            abort_if($sansDotation && $solde >= $amount && round($solde - $offert, 2) < $amount, 400,
                'Votre dotation de bienvenue ne peut pas servir ici : elle est réservée aux cadeaux et aux services Attasa. Rechargez votre portefeuille.');

            $dotation = $sansDotation ? 0.0 : round(min($offert, $amount), 2);
            $ok = static::whereKey($this->id)
                ->where('balance', '>=', $amount)
                ->update(['balance' => DB::raw('balance - '.(float) $amount), 'dotation_balance' => DB::raw('dotation_balance - '.$dotation)]);
            abort_if($ok === 0, 400, 'Solde insuffisant.');
            $this->refresh();
            return $this->transactions()->create([
                'type'            => 'debit',
                'amount'          => $amount,
                'dotation_amount' => $dotation,
                'balance_after'   => $this->balance,
                'description'     => $description,
                'reference'       => $reference ?? 'DB-'.Str::upper(Str::random(10)),
            ]);
        });
    }

    /** Dotation dépensée par ce portefeuille sous ces références : c'est elle qu'un remboursement rend en premier. */
    public function dotationDepensee(string $reference, ?string $suites = null): float
    {
        return (float) $this->transactions()->where('type', 'debit')
            ->where(fn ($q) => $q->where('reference', $reference)->when($suites, fn ($w) => $w->orWhere('reference', 'like', $suites.'%')))
            ->sum('dotation_amount');
    }

    /**
     * Débit + crédit tout-ou-rien (si le crédit échoue, le débit est annulé).
     * Chaque opération est inscrite au registre comptable dans la MÊME transaction, de sorte que chaque franc
     * débité reste retrouvable (acheteur → bénéficiaire + plateforme), sans écart possible. La différence entre
     * le débit et le crédit est la part gardée par la plateforme ; elle peut être nulle.
     *
     * La dotation suit le cadeau : la part reçue reste bloquée chez le bénéficiaire, au prorata.
     * Pour une vente ($dotationSuit = false) le vendeur est toujours payé en argent ordinaire.
     */
    public static function transfer(self $from, self $to, float $debit, float $credit, string $descOut, string $descIn, string $ref, string $source = 'transfert', bool $sansDotation = false, bool $dotationSuit = true): float
    {
        return DB::transaction(function () use ($from, $to, $debit, $credit, $descOut, $descIn, $ref, $source, $sansDotation, $dotationSuit) {
            $sortie = $from->debit($debit, $descOut, $ref, $sansDotation);
            $offert = $dotationSuit ? round($credit * (float) $sortie->dotation_amount / $debit, 2) : 0.0;   // part qui reste de la dotation
            if ($credit > 0) $to->credit($credit, $descIn, $ref.'-CR', $offert);
            // Écriture comptable systématique, même quand la plateforme ne garde rien : le registre doit
            // contenir TOUT ce qu'un membre a payé, pas seulement ce qui a produit une commission.
            PlatformRevenue::inscrire($source, $ref, [
                'gross' => $debit, 'payee_amount' => $credit, 'commission' => round($debit - $credit, 2),
            ], $from->user_id, $to->user_id);

            return $offert;
        });
    }

    public function checkPin(string $pin): bool
    {
        return $this->pin_hash && \Hash::check($pin, $this->pin_hash);
    }

    /**
     * Vérifie le PIN avant une opération sensible : refuse (422) si aucun PIN n'est défini,
     * (423) si le portefeuille est verrouillé, (400) si le PIN est faux. Après `pin.max_attempts`
     * erreurs, le portefeuille est verrouillé `pin.lock_minutes` minutes ; un PIN juste remet le compteur à zéro.
     */
    public function verifyPin(string $pin): void
    {
        // Toujours relire l'état en base : un modèle déjà chargé peut être périmé (PIN changé, verrouillage posé par une autre requête).
        $fresh = static::whereKey($this->id)->first(['id', 'pin_hash', 'pin_attempts', 'pin_locked_until']);
        abort_unless($fresh?->pin_hash, 422, 'Définissez d\'abord votre code PIN.');
        if ($fresh->pin_locked_until && $fresh->pin_locked_until->isFuture()) {
            $min = max(1, (int) ceil(now()->diffInSeconds($fresh->pin_locked_until, true) / 60));
            abort(423, "Code PIN verrouillé après trop d'erreurs. Réessayez dans {$min} min.");
        }

        if (\Hash::check($pin, $fresh->pin_hash)) {
            if ($fresh->pin_attempts || $fresh->pin_locked_until) {
                static::whereKey($this->id)->update(['pin_attempts' => 0, 'pin_locked_until' => null]);
            }
            return;
        }

        $max = (int) config('monetization.pin.max_attempts');
        static::whereKey($this->id)->increment('pin_attempts');
        $attempts = (int) static::whereKey($this->id)->value('pin_attempts');

        if ($attempts >= $max) {
            $lock = (int) config('monetization.pin.lock_minutes');
            static::whereKey($this->id)->update(['pin_attempts' => 0, 'pin_locked_until' => now()->addMinutes($lock)]);
            abort(423, "Code PIN verrouillé pendant {$lock} min après {$max} erreurs.");
        }
        abort(400, 'PIN incorrect. '.($max - $attempts).' essai(s) restant(s).');
    }
}
