<?php
namespace App\Services;

use App\Models\PaymentMethod;
use App\Models\User;
use App\Models\Wallet;
use App\Models\WithdrawalRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use App\Services\Payments\PaymentRouter;

/**
 * Retraits : le montant est débité tout de suite du portefeuille (il ne peut plus être dépensé).
 * Mobile Money + un prestataire activé en administration (FedaPay, CinetPay, PayDunya…) : l'argent part AUTOMATIQUEMENT (pending → processing → paid ; si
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
        $this->assertAllowed($user, $amount);
        $fee = round($amount * (float) config('monetization.withdrawal.fee_percent') / 100 / 5) * 5;
        $ref = 'WDR'.now()->format('YmdHis').Str::upper(Str::random(6));

        $retrait = DB::transaction(function () use ($user, $amount, $fee, $method, $ref) {
            // Débit atomique : refuse si le solde est insuffisant.
            Wallet::forUser($user)->debit($amount, 'Demande de retrait '.$ref, $ref, app(Dotation::class)->bloquee($user) > 0);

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

        // Au-delà du seuil automatique, un administrateur contrôle la demande avant l'envoi (bouton « Envoyer » du tableau Finances).
        $auto = (int) config('monetization.withdrawal.auto_max');
        if ($this->autoEnabled() && ($auto <= 0 || $amount <= $auto) && app(PaymentRouter::class)->payoutCandidates($retrait) !== []) {
            \App\Jobs\SendWithdrawalPayout::dispatch($retrait->id)->afterCommit();
        }

        return $retrait;
    }

    /** Part du solde qui n'est pas retirable pour l'instant : recharges récentes (une rétrofacturation de carte reviendrait à Attasa). */
    public function heldBalance(User $user): float
    {
        $h = (int) config('monetization.withdrawal.topup_hold_hours');
        if ($h <= 0) return 0.0;
        return (float) \App\Models\PaymentTransaction::where('user_id', $user->id)->where('purpose', 'wallet_topup')
            ->whereNotNull('credited_at')->where('credited_at', '>', now()->subHours($h))->sum('amount');
    }

    public function withdrawable(User $user): float
    {
        return max(0.0, (float) Wallet::forUser($user)->balance - $this->heldBalance($user) - app(Dotation::class)->bloquee($user));
    }

    /** Retraits des 24 dernières heures (les refusés ont été remboursés : ils ne comptent pas). */
    public function last24h(User $user): array
    {
        $q = WithdrawalRequest::where('user_id', $user->id)->where('created_at', '>', now()->subDay())->whereIn('status', ['pending', 'processing', 'paid']);
        return ['count' => (int) (clone $q)->count(), 'total' => (float) (clone $q)->sum('amount')];
    }

    /** Garde-fous : plafonds, ancienneté du compte, recharges récentes. Refuse (422) avec un message clair. */
    public function assertAllowed(User $user, float $amount): void
    {
        abort_if($user->is_banned || ! $user->is_active, 403, 'Votre compte ne permet pas de retirer de l\'argent.');
        $f = fn ($n) => number_format((float) $n, 0, ',', ' ').' XOF';

        $max = (float) config('monetization.withdrawal.max');
        abort_if($max > 0 && $amount > $max, 422, 'Le retrait maximum par demande est de '.$f($max).'.');

        $hours = (int) config('monetization.withdrawal.new_account_hours');
        if ($hours > 0 && $user->created_at && $user->created_at->gt(now()->subHours($hours))) {
            $dispo = $user->created_at->copy()->addHours($hours);
            abort(422, 'Par sécurité, les retraits sont possibles '.$hours.' h après la création du compte (à partir du '.$dispo->timezone(config('app.timezone'))->format('d/m à H:i').').');
        }

        $day = $this->last24h($user);
        $maxCount = (int) config('monetization.withdrawal.daily_count');
        abort_if($maxCount > 0 && $day['count'] >= $maxCount, 422, 'Limite atteinte : '.$maxCount.' demandes de retrait par 24 h. Réessayez plus tard.');
        $dailyMax = (float) config('monetization.withdrawal.daily_max');
        if ($dailyMax > 0 && $day['total'] + $amount > $dailyMax) {
            abort(422, 'Plafond de '.$f($dailyMax).' par 24 h : il vous reste '.$f(max(0, $dailyMax - $day['total'])).' à retirer aujourd\'hui.');
        }

        $held = $this->heldBalance($user);
        $solde = (float) Wallet::forUser($user)->balance;
        $offert = app(Dotation::class)->bloquee($user);
        if ($offert > 0 && $amount > $solde - $offert) {
            $seuils = config('monetization.creator');
            abort(422, 'Votre dotation de bienvenue ('.$f($offert).') ne se retire pas avant '.number_format($seuils['follower_min'], 0, ',', ' ')
                .' abonnés et '.number_format($seuils['follower_min_minutes'], 0, ',', ' ').' minutes de visionnage. Retirable maintenant : '.$f($this->withdrawable($user)).'.');
        }
        if ($held > 0 && $amount > $solde - $held) {
            abort(422, 'Vos recharges des dernières '.config('monetization.withdrawal.topup_hold_hours').' h ('.$f($held).') ne sont pas encore retirables. Retirable maintenant : '.$f(max(0, $solde - $held)).'.');
        }
    }

    /** L'envoi automatique est-il actif ? (réglage + au moins un prestataire activé qui sait envoyer de l'argent) */
    public function autoEnabled(): bool
    {
        return (bool) config('monetization.withdrawal.auto') && app(PaymentRouter::class)->payoutAvailable();
    }

    /** Résultat connu chez le prestataire (notification vérifiée ou contrôle périodique) : paid → versé ; failed → remboursé ; pending → on attend. */
    public function settleFromGateway(WithdrawalRequest $request, string $status, ?string $payoutReference = null): WithdrawalRequest
    {
        return DB::transaction(function () use ($request, $status, $payoutReference) {
            $r = WithdrawalRequest::whereKey($request->id)->lockForUpdate()->firstOrFail();
            if (! in_array($r->status, ['pending', 'processing'], true)) return $r;   // déjà réglé (notification reçue deux fois…)

            if ($status === 'paid') {
                $r->update(['status' => 'paid', 'reviewed_at' => now(), 'payout_reference' => $payoutReference ?: $r->payout_reference, 'payout_error' => null]);
                Wallet::where('user_id', $r->user_id)->increment('total_withdrawn', (float) $r->amount);
                $this->inscrireFrais($r);
                $r->user->notify(new \App\Notifications\WithdrawalProcessed($r));
            } elseif ($status === 'failed') {
                $this->rembourser($r, 'Retrait refusé par l\'opérateur, remboursement ');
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
            $this->inscrireFrais($request);

            return $request;
        });
    }

    private function rembourser(WithdrawalRequest $r, string $libelle): void
    {
        $portefeuille = Wallet::forUser($r->user);
        $portefeuille->credit((float) $r->amount, $libelle.$r->reference, 'REFUND-'.$r->reference, $portefeuille->dotationDepensee($r->reference));
    }

    /**
     * Les frais prélevés sur un retrait sont une recette de la plateforme : ils ne sont inscrits qu'une fois
     * le retrait réellement payé, jamais à la demande (une demande refusée est intégralement remboursée).
     */
    private function inscrireFrais(WithdrawalRequest $r): void
    {
        $frais = round((float) $r->fee, 2);
        if ($frais <= 0) {
            return;
        }
        \App\Models\PlatformRevenue::inscrire('frais_retrait', (string) $r->reference, [
            'gross' => (float) $r->amount, 'payee_amount' => (float) $r->net_amount, 'commission' => $frais,
        ], $r->user_id, null);
    }

    public function reject(WithdrawalRequest $request, User $admin, string $reason): WithdrawalRequest
    {
        return DB::transaction(function () use ($request, $admin, $reason) {
            $request = WithdrawalRequest::whereKey($request->id)->lockForUpdate()->firstOrFail();
            abort_unless($request->status === 'pending', 409, 'Cette demande a déjà été traitée.');

            // Remboursement intégral, frais compris.
            $this->rembourser($request, 'Retrait refusé, remboursement ');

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
