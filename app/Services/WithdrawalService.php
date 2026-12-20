<?php
namespace App\Services;

use App\Models\PaymentMethod;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WithdrawalRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use App\Services\Payments\CinetPayTransferGateway;

/**
 * Retraits : le montant est débité tout de suite du portefeuille (il ne peut plus être dépensé).
 * Mobile Money + clés CinetPay Transfert saisies : l'argent part AUTOMATIQUEMENT (pending → processing → paid ; si
 * l'opérateur refuse, le membre est remboursé). Sinon, ou si l'envoi automatique échoue : un administrateur envoie
 * l'argent puis marque la demande « payée », ou la refuse (remboursement).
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

        // XOF : pas de pièce de moins de 5 F, et l'envoi Mobile Money se fait par multiples de 5
        abort_if(fmod($amount, 5) !== 0.0, 422, 'Le montant doit être un multiple de 5 XOF.');
        $fee = round($amount * (float) config('monetization.withdrawal.fee_percent') / 100 / 5) * 5;
        $ref = 'WDR'.now()->format('YmdHis').Str::upper(Str::random(6));

        $retrait = DB::transaction(function () use ($user, $amount, $fee, $method, $ref) {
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

        if ($this->autoEnabled() && app(CinetPayTransferGateway::class)->supports($retrait)) {
            \App\Jobs\SendWithdrawalPayout::dispatch($retrait->id)->afterCommit();
        }

        return $retrait;
    }

    /** L'envoi automatique est-il actif ? (réglage + clés CinetPay Transfert saisies) */
    public function autoEnabled(): bool
    {
        return (bool) config('monetization.withdrawal.auto') && app(CinetPayTransferGateway::class)->configured();
    }

    /** Résultat connu chez CinetPay (notification vérifiée ou contrôle périodique) : paid → versé ; failed → remboursé ; pending → on attend. */
    public function settleFromGateway(WithdrawalRequest $request, string $status, ?string $payoutReference = null): WithdrawalRequest
    {
        return DB::transaction(function () use ($request, $status, $payoutReference) {
            $r = WithdrawalRequest::whereKey($request->id)->lockForUpdate()->firstOrFail();
            if (! in_array($r->status, ['pending', 'processing'], true)) return $r;   // déjà réglé (notification reçue deux fois…)

            if ($status === 'paid') {
                $r->update(['status' => 'paid', 'reviewed_at' => now(), 'payout_reference' => $payoutReference ?: $r->payout_reference, 'payout_error' => null]);
                Wallet::where('user_id', $r->user_id)->increment('total_withdrawn', (float) $r->amount);
                $r->user->notify(new \App\Notifications\WithdrawalProcessed($r));
            } elseif ($status === 'failed') {
                Wallet::forUser($r->user)->credit((float) $r->amount, 'Retrait refusé par l\'opérateur, remboursement '.$r->reference, 'REFUND-'.$r->reference);
                $r->update(['status' => 'rejected', 'reviewed_at' => now(), 'rejection_reason' => 'Transfert refusé par l\'opérateur Mobile Money (numéro invalide ou compte non éligible).']);
                $r->user->notify(new \App\Notifications\WithdrawalProcessed($r));
            }

            return $r;
        });
    }

    public function markPaid(WithdrawalRequest $request, User $admin, ?string $payoutReference): WithdrawalRequest
    {
        return DB::transaction(function () use ($request, $admin, $payoutReference) {
            $request = WithdrawalRequest::whereKey($request->id)->lockForUpdate()->firstOrFail();
            abort_unless($request->status === 'pending', 409, 'Cette demande a déjà été traitée.');

            $request->update([
                'status'           => 'paid',
                'payout_error'     => null,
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
