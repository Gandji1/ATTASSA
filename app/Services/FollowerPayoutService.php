<?php

namespace App\Services;

use App\Models\CreatorEarning;
use App\Models\FollowerPayoutRequest;
use App\Models\PlatformRevenue;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Support\Facades\DB;

/**
 * Gains liés aux abonnés : affichés en « virtuel » tant qu'ils ne sont pas validés. Le portefeuille n'est crédité
 * qu'à la validation de la demande par un administrateur ; avant cela, l'argent ne peut être ni retiré ni dépensé.
 */
class FollowerPayoutService
{
    /** Le créateur demande le versement de ses abonnés pas encore payés. */
    public function request(User $user): FollowerPayoutRequest
    {
        return DB::transaction(function () use ($user) {
            User::whereKey($user->id)->lockForUpdate()->first();   // deux appuis rapprochés = une seule demande
            $p = app(CreatorEarningsService::class)->followerProgress($user->id, $user->followers()->count());

            abort_if($p['request'] !== null, 422, 'Une demande est déjà en cours de validation.');
            abort_unless($p['payable'], 422, 'Les deux conditions ne sont pas encore atteintes.');
            abort_unless($p['pending_amount'] > 0, 422, 'Aucun nouveau gain à demander.');

            return FollowerPayoutRequest::create([
                'user_id' => $user->id, 'followers' => $p['pending'], 'followers_total' => $p['followers_paid'] + $p['pending'],
                'minutes' => $p['minutes'], 'rate' => $p['rate'], 'amount' => $p['pending_amount'], 'status' => 'pending',
            ]);
        });
    }

    /** Validation : le montant rejoint le portefeuille du créateur. */
    public function approve(FollowerPayoutRequest $demande, User $admin): FollowerPayoutRequest
    {
        return DB::transaction(function () use ($demande, $admin) {
            $d = $this->pending($demande);
            $amount = (float) $d->amount;
            $ref = 'CREATOR-'.$d->user_id.'-followers-'.$d->id;

            Wallet::forUser($d->user)->credit($amount, 'Gains créateur (abonnés) — '.number_format($d->followers, 0, ',', ' ').' abonnés', $ref);

            $jour = CreatorEarning::where('user_id', $d->user_id)->where('source', 'followers')->whereDate('accrued_on', today())->first()
                ?? new CreatorEarning(['user_id' => $d->user_id, 'source' => 'followers', 'accrued_on' => today()->toDateString(),
                                       'views' => 0, 'rate_per_1000' => (float) $d->rate, 'amount' => 0]);
            $jour->fill(['views' => $jour->views + $d->followers, 'amount' => (float) $jour->amount + $amount])->save();

            // Dépense de la plateforme : inscrite au registre comme les autres gains créateurs
            PlatformRevenue::inscrire('gains_createurs', $ref, ['gross' => 0, 'payee_amount' => $amount, 'commission' => -1 * $amount], null, $d->user_id);

            $d->update(['status' => 'approved', 'reviewed_by' => $admin->id, 'reviewed_at' => now()]);
            return $d;
        });
    }

    /** Refus : rien n'est versé, les gains restent affichés en virtuel. */
    public function reject(FollowerPayoutRequest $demande, User $admin, string $reason): FollowerPayoutRequest
    {
        return DB::transaction(function () use ($demande, $admin, $reason) {
            $d = $this->pending($demande);
            $d->update(['status' => 'rejected', 'reason' => $reason, 'reviewed_by' => $admin->id, 'reviewed_at' => now()]);
            return $d;
        });
    }

    private function pending(FollowerPayoutRequest $demande): FollowerPayoutRequest
    {
        $d = FollowerPayoutRequest::with('user')->lockForUpdate()->findOrFail($demande->id);
        abort_unless($d->status === 'pending', 422, 'Cette demande a déjà été traitée.');
        abort_unless($d->user, 422, 'Ce compte n\'existe plus.');
        return $d;
    }
}
