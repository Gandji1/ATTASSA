<?php
namespace App\Services;

use App\Models\PaymentMethod;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WithdrawalRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Retraits : le montant est débité tout de suite du portefeuille (il ne peut plus être dépensé),
 * puis un administrateur envoie l'argent et marque la demande « payée », ou la refuse (remboursement).
 */
class WithdrawalService
{
    public function request(User $user, float $amount, PaymentMethod $method): WithdrawalRequest
    {
        abort_unless($method->user_id === $user->id, 403);
        abort_unless(in_array($method->type, ['mobile_money', 'bank', 'paypal', 'card'], true) && ($method->phone || $method->email || $method->last_four || $method->account_number), 422,
            'Ce moyen de paiement ne permet pas de recevoir de l\'argent.');

        $min = (float) config('monetization.withdrawal.min');
        abort_if($amount < $min, 422, 'Le retrait minimum est de '.number_format($min, 0, ',', ' ').' XOF.');

        $fee = round($amount * (float) config('monetization.withdrawal.fee_percent') / 100, 2);
        $ref = 'WDR'.now()->format('YmdHis').Str::upper(Str::random(6));

        return DB::transaction(function () use ($user, $amount, $fee, $method, $ref) {
            // Débit atomique : refuse si le solde est insuffisant.
            Wallet::forUser($user)->debit($amount, 'Demande de retrait '.$ref, $ref);

            return WithdrawalRequest::create([
                'user_id'           => $user->id,
                'payment_method_id' => $method->id,
                'reference'         => $ref,
                'amount'            => $amount,
                'fee'               => $fee,
                'net_amount'        => $amount - $fee,
                'currency'          => config('monetization.currency'),
                'destination'       => $method->only(['type', 'provider', 'phone', 'email', 'name', 'brand', 'last_four']),
                'status'            => 'pending',
            ]);
        });
    }

    public function markPaid(WithdrawalRequest $request, User $admin, ?string $payoutReference): WithdrawalRequest
    {
        return DB::transaction(function () use ($request, $admin, $payoutReference) {
            $request = WithdrawalRequest::whereKey($request->id)->lockForUpdate()->firstOrFail();
            abort_unless($request->status === 'pending', 409, 'Cette demande a déjà été traitée.');

            $request->update([
                'status'           => 'paid',
                'reviewed_by'      => $admin->id,
                'reviewed_at'      => now(),
                'payout_reference' => $payoutReference,
            ]);
            Wallet::where('user_id', $request->user_id)->increment('total_withdrawn', (float) $request->amount);

            return $request;
        });
    }

    public function reject(WithdrawalRequest $request, User $admin, string $reason): WithdrawalRequest
    {
        return DB::transaction(function () use ($request, $admin, $reason) {
            $request = WithdrawalRequest::whereKey($request->id)->lockForUpdate()->firstOrFail();
            abort_unless($request->status === 'pending', 409, 'Cette demande a déjà été traitée.');

            // Remboursement intégral, frais compris.
            Wallet::forUser($request->user)->credit((float) $request->amount, 'Retrait refusé, remboursement '.$request->reference, 'REFUND-'.$request->reference);

            $request->update([
                'status'           => 'rejected',
                'reviewed_by'      => $admin->id,
                'reviewed_at'      => now(),
                'rejection_reason' => $reason,
            ]);

            return $request;
        });
    }
}
