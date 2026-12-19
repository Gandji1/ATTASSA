<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\Cache;

/**
 * Taux de commission et règles de retrait réglables par l'administration (Administration → Finances → « Taux »),
 * sans redéploiement. Les valeurs de .env / config/monetization.php sont les valeurs PAR DÉFAUT ; un réglage enregistré
 * les remplace aussitôt (appliqué au démarrage de chaque requête et avant chaque tâche de la file d'attente).
 *
 * Les commissions sont saisies en « % gardé par Attasa » ; le reste est la part du bénéficiaire.
 */
class FinanceRates
{
    public const KEY = 'finance.rates';

    /** clé → [libellé, chemin de config de la PART DU BÉNÉFICIAIRE, ou null, défaut commission %] */
    public const COMMISSIONS = [
        'live_gift'         => ['Cadeaux de live (part gardée par Attasa)', 'monetization.badge_creator_share'],
        'stars'             => ['Étoiles', 'monetization.star.creator_share'],
        'page_subscription' => ['Abonnements payants de pages', 'monetization.page_subscription_share'],
        'event_ticket'      => ['Billets d\'événements', 'monetization.event_ticket_share'],
    ];
    public const MAX_COMMISSION = 60.0;

    /** Valeurs par défaut (celles du .env au démarrage, avant tout réglage de l'administration). */
    private static ?array $defaults = null;

    public static function defaults(): array
    {
        if (self::$defaults === null) {
            $d = [];
            foreach (self::COMMISSIONS as $k => [$label, $path]) $d[$k] = round((1 - (float) config($path)) * 100, 2);
            $d['tip'] = round((float) config('monetization.tip_commission') * 100, 2);
            $d['withdrawal_fee'] = (float) config('monetization.withdrawal.fee_percent');
            $d['withdrawal_min'] = (int) config('monetization.withdrawal.min');
            self::$defaults = $d;
        }
        return self::$defaults;
    }

    /** Valeurs en vigueur : réglage de l'administration par-dessus les valeurs par défaut. */
    public static function current(): array
    {
        $saved = Setting::get(self::KEY);
        return array_replace(self::defaults(), is_array($saved) ? array_intersect_key($saved, self::defaults()) : []);
    }

    /** Applique les taux en vigueur à la configuration de l'application. */
    public static function apply(): void
    {
        try {
            $r = self::current();
            foreach (self::COMMISSIONS as $k => [$label, $path]) config([$path => round(1 - $r[$k] / 100, 4)]);
            config([
                'monetization.tip_commission' => round($r['tip'] / 100, 4),
                'monetization.withdrawal.fee_percent' => (float) $r['withdrawal_fee'],
                'monetization.withdrawal.min' => (int) $r['withdrawal_min'],
            ]);
        } catch (\Throwable $e) {
            // Base indisponible au démarrage (migrations en cours, build) : on garde les valeurs par défaut.
        }
    }

    /** Enregistre les taux saisis par l'administrateur (déjà validés). */
    public static function save(array $values): void
    {
        $row = Setting::firstOrNew(['key' => self::KEY]);
        $row->fill(['value' => json_encode($values), 'type' => 'json', 'group' => 'finance', 'label' => 'Taux de commission et retraits'])->save();
    }

    public static function validationRules(): array
    {
        $rules = ['withdrawal_fee' => 'required|numeric|min:0|max:20', 'withdrawal_min' => 'required|integer|min:100|max:1000000', 'tip' => 'required|numeric|min:0|max:'.self::MAX_COMMISSION];
        foreach (array_keys(self::COMMISSIONS) as $k) $rules[$k] = 'required|numeric|min:0|max:'.self::MAX_COMMISSION;
        return $rules;
    }
}
