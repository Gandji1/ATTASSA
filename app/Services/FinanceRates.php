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

    /** Plafonds et garde-fous de retrait : clé du formulaire → chemin de config. */
    public const WITHDRAWAL_LIMITS = [
        'withdrawal_max'               => 'monetization.withdrawal.max',
        'withdrawal_daily_max'         => 'monetization.withdrawal.daily_max',
        'withdrawal_daily_count'       => 'monetization.withdrawal.daily_count',
        'withdrawal_auto_max'          => 'monetization.withdrawal.auto_max',
        'withdrawal_new_account_hours' => 'monetization.withdrawal.new_account_hours',
        'withdrawal_topup_hold_hours'  => 'monetization.withdrawal.topup_hold_hours',
    ];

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
            foreach (self::WITHDRAWAL_LIMITS as $k => $path) $d[$k] = (int) config($path);
            $d['ads_cpm'] = (float) config('monetization.ads.cpm');
            $d['ads_cpc'] = (float) config('monetization.ads.cpc');
            $d['ads_min_budget'] = (int) config('monetization.ads.min_budget');
            $d['boost_min'] = (int) config('monetization.ads.boost_min_budget');
            $d['marketplace_fee'] = (float) config('monetization.marketplace.fee_percent');
            $d['marketplace_min_fee'] = (int) config('monetization.marketplace.min_fee');
            $d['marketplace_release_hours'] = (int) config('monetization.marketplace.auto_release_hours');
            $d['boost_auto'] = config('monetization.ads.boost_auto_approve') ? 1 : 0;
            // Programme créateur : vues, abonnés et seuils
            $d['creator_rate_1000_views']  = (float) config('monetization.creator.rate_per_1000_views');
            $d['creator_rate_follower']    = (float) config('monetization.creator.rate_per_follower');
            $d['creator_follower_min']     = (int) config('monetization.creator.follower_min');
            $d['creator_watch_minutes']    = (int) config('monetization.creator.follower_min_minutes');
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
            foreach (self::WITHDRAWAL_LIMITS as $k => $path) config([$path => (int) $r[$k]]);
            config([
                'monetization.tip_commission' => round($r['tip'] / 100, 4),
                'monetization.withdrawal.fee_percent' => (float) $r['withdrawal_fee'],
                'monetization.withdrawal.min' => (int) $r['withdrawal_min'],
                'monetization.ads.cpm' => (float) $r['ads_cpm'],
                'monetization.ads.cpc' => (float) $r['ads_cpc'],
                'monetization.ads.min_budget' => (int) $r['ads_min_budget'],
                'monetization.ads.boost_min_budget' => (int) $r['boost_min'],
                'monetization.marketplace.fee_percent' => (float) $r['marketplace_fee'],
                'monetization.marketplace.min_fee' => (int) $r['marketplace_min_fee'],
                'monetization.marketplace.auto_release_hours' => (int) $r['marketplace_release_hours'],
                'monetization.ads.boost_auto_approve' => (bool) $r['boost_auto'],
                'monetization.creator.rate_per_1000_views' => (float) $r['creator_rate_1000_views'],
                'monetization.creator.rate_per_follower'   => (float) $r['creator_rate_follower'],
                'monetization.creator.follower_min'        => (int) $r['creator_follower_min'],
                'monetization.creator.follower_min_minutes' => (int) $r['creator_watch_minutes'],
            ]);
        } catch (\Throwable $e) {
            // Base indisponible au démarrage (migrations en cours, build) : on garde les valeurs par défaut.
        }
    }

    /** Enregistre les taux saisis par l'administrateur (déjà validés). */
    public static function save(array $values): void
    {
        $row = Setting::firstOrNew(['key' => self::KEY]);
        $values = array_replace(self::current(), $values);   // un formulaire partiel ne perd pas les autres réglages
        $row->fill(['value' => json_encode($values), 'type' => 'json', 'group' => 'finance', 'label' => 'Taux de commission et retraits'])->save();
    }

    public static function validationRules(): array
    {
        $rules = ['withdrawal_fee' => 'required|numeric|min:0|max:20', 'withdrawal_min' => 'required|integer|min:100|max:1000000', 'tip' => 'required|numeric|min:0|max:'.self::MAX_COMMISSION];
        $rules += ['withdrawal_max' => 'sometimes|integer|min:1000|max:10000000', 'withdrawal_daily_max' => 'sometimes|integer|min:1000|max:50000000',
                   'withdrawal_daily_count' => 'sometimes|integer|min:1|max:50', 'withdrawal_auto_max' => 'sometimes|integer|min:0|max:10000000',
                   'withdrawal_new_account_hours' => 'sometimes|integer|min:0|max:720', 'withdrawal_topup_hold_hours' => 'sometimes|integer|min:0|max:240'];
        // Publicité et boost (facultatifs dans le formulaire : une valeur absente garde le réglage en vigueur)
        $rules += ['ads_cpm' => 'sometimes|numeric|min:50|max:50000', 'ads_cpc' => 'sometimes|numeric|min:1|max:5000', 'ads_min_budget' => 'sometimes|integer|min:100|max:100000',
                   'boost_min' => 'sometimes|integer|min:10|max:100000', 'boost_auto' => 'sometimes|in:0,1',
                   'marketplace_fee' => 'sometimes|numeric|min:0|max:'.self::MAX_COMMISSION, 'marketplace_min_fee' => 'sometimes|integer|min:0|max:10000', 'marketplace_release_hours' => 'sometimes|integer|min:24|max:720'];
        // Programme créateur : montant par 1000 vues, montant par abonné, et les deux seuils d'accès
        $rules += ['creator_rate_1000_views' => 'sometimes|numeric|min:0|max:100000', 'creator_rate_follower' => 'sometimes|numeric|min:0|max:10000',
                   'creator_follower_min' => 'sometimes|integer|min:1|max:10000000', 'creator_watch_minutes' => 'sometimes|integer|min:0|max:10000000'];
        foreach (array_keys(self::COMMISSIONS) as $k) $rules[$k] = 'required|numeric|min:0|max:'.self::MAX_COMMISSION;
        return $rules;
    }
}
