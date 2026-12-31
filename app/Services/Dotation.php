<?php

namespace App\Services;

use App\Models\PlatformRevenue;
use App\Models\Setting;
use App\Models\User;
use App\Models\Wallet;
use Illuminate\Support\Facades\DB;

/**
 * Dotation de bienvenue (montant réglé dans Administration → Dotation de bienvenue ; 0 = aucune).
 *
 * Elle sert aux cadeaux et aux services d'Attasa (stickers, boost, publicité). Elle ne se retire pas, ne s'envoie pas et
 * ne paie aucun autre membre pour une vente. Offerte en cadeau, elle reste de la dotation chez celui qui la reçoit. Elle
 * devient de l'argent ordinaire pour un détenteur qui atteint les seuils créateur (abonnés ET visionnage éligible).
 */
class Dotation
{
    public const REGLAGE = 'welcome_bonus_amount';

    public const PAR_DEFAUT = 500;

    public function montant(): int
    {
        return max(0, (int) Setting::get(self::REGLAGE, self::PAR_DEFAUT));
    }

    /** À l'inscription. Une seule fois par membre, rien à 0, et une panne ici n'empêche jamais de s'inscrire. */
    public function attribuer(User $user): void
    {
        $montant = $this->montant();
        if ($montant <= 0) {
            return;
        }

        try {
            $versee = DB::transaction(function () use ($user, $montant) {
                $premiere = DB::table('welcome_bonuses')->insertOrIgnore(
                    ['user_id' => $user->id, 'amount' => $montant, 'created_at' => now(), 'updated_at' => now()]
                );
                if (! $premiere) {
                    return false;
                }
                $ref = 'DOTATION-'.$user->id;
                Wallet::forUser($user)->credit($montant, 'Dotation de bienvenue', $ref, $montant);
                $this->comptabiliser($ref, $user->id, $montant);

                return true;
            });
            if ($versee) {
                $user->notify(new \App\Notifications\DotationRecue($montant));
            }
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** Compte supprimé : la dotation restante revient à Attasa. */
    public function reprendre(User $user): void
    {
        $portefeuille = Wallet::forUser($user);
        $reste = (float) $portefeuille->balance;
        if ($reste <= 0) {
            return;
        }
        $ref = 'DOTATION-FIN-'.$user->id;
        $portefeuille->debit($reste, 'Dotation de bienvenue annulée (compte supprimé)', $ref);
        $this->comptabiliser($ref, $user->id, -$reste);
    }

    /** Argent offert par Attasa : une dépense au registre, comme les autres crédits offerts. */
    private function comptabiliser(string $ref, int $membre, float $montant): void
    {
        PlatformRevenue::inscrire('dotation', $ref, ['gross' => 0, 'payee_amount' => $montant, 'commission' => -$montant], null, $membre);
    }

    /** Seuils atteints : la dotation détenue par ce membre devient retirable. */
    public function debloquee(User $user): bool
    {
        $abonnes = $user->followers()->count();

        // Le visionnage n'est calculé que si le nombre d'abonnés y est déjà
        return $abonnes >= (int) config('monetization.creator.follower_min')
            && (bool) app(CreatorEarningsService::class)->followerProgress($user->id, $abonnes)['payable'];
    }

    /** Part du solde qui reste de la dotation pour ce membre : ni retirable, ni utilisable pour payer un autre membre. */
    public function bloquee(User $user): float
    {
        $part = (float) Wallet::forUser($user)->dotation_balance;

        return $part <= 0 || $this->debloquee($user) ? 0.0 : $part;
    }
}
