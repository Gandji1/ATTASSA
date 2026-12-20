<?php

namespace App\Services;

use App\Models\Setting;

/**
 * Réglages d'exploitation modifiables par l'administration (Administration → Paramètres), sans redéploiement.
 * Les valeurs de .env / config/monetization.php sont les valeurs PAR DÉFAUT ; un réglage enregistré les remplace aussitôt
 * (appliqué au démarrage de chaque requête et avant chaque tâche de file d'attente), comme FinanceRates.
 * Les taux de commission, frais de retrait et tarifs publicitaires restent dans Administration → Finances (FinanceRates).
 */
class SiteConfig
{
    public const KEY = 'site.config';

    /**
     * clé → section, libellé, aide, type (int|float|bool), chemin de config, min, max, unité, pas.
     * Chaque entrée est réellement lue par l'application via config() : aucun réglage décoratif.
     */
    public const CATALOG = [
        // Recharges, envois et retraits
        'topup_min'     => ['money', 'Recharge minimum', 'Plus petit montant qu\'un membre peut recharger (multiple de 5 : exigence de CinetPay).', 'int', 'monetization.topup.min', 5, 100000, 'XOF', 5],
        'topup_max'     => ['money', 'Recharge maximum', 'Plus grand montant d\'une recharge.', 'int', 'monetization.topup.max', 1000, 5000000, 'XOF', 5],
        'transfer_min'  => ['money', 'Envoi d\'argent minimum', 'Plus petit montant envoyé d\'un membre à un autre.', 'int', 'monetization.transfer.min', 1, 100000, 'XOF', 1],
        'transfer_max'  => ['money', 'Envoi d\'argent maximum', 'Plus grand montant d\'un envoi entre membres.', 'int', 'monetization.transfer.max', 1000, 5000000, 'XOF', 1],
        'withdrawal_auto' => ['money', 'Retraits automatiques Mobile Money', 'Envoie l\'argent aussitôt vers Mobile Money (CinetPay Transfert) quand les clés sont saisies ; sinon chaque retrait est traité à la main.', 'bool', 'monetization.withdrawal.auto', null, null, null, null],
        // Étoiles, abonnements, billets
        'star_price'    => ['monetization', 'Prix d\'une étoile', 'Étoile offerte à un créateur.', 'int', 'monetization.star.price', 5, 10000, 'XOF', 1],
        'page_subscription_min' => ['monetization', 'Abonnement de page : prix minimum', 'Prix mensuel minimum qu\'une page peut demander.', 'int', 'monetization.page_subscription_min', 100, 100000, 'XOF / mois', 50],
        'event_ticket_min' => ['monetization', 'Billet d\'événement : prix minimum', 'Prix minimum d\'un billet payant.', 'int', 'monetization.event_ticket_min', 50, 100000, 'XOF', 50],
        'event_refund_hours' => ['monetization', 'Billet : délai de remboursement', 'Un participant peut annuler et être remboursé jusqu\'à ce nombre d\'heures avant le début.', 'int', 'monetization.event_refund_hours', 0, 720, 'heures', 1],
        // Marketplace
        'marketplace_min_amount' => ['marketplace', 'Paiement sécurisé : montant minimum', 'En dessous, l\'achat sécurisé n\'est pas proposé.', 'int', 'monetization.marketplace.min_amount', 100, 1000000, 'XOF', 50],
        'marketplace_delivery_days' => ['marketplace', 'Délai de remise de l\'article', 'Au-delà, l\'acheteur peut être remboursé.', 'int', 'monetization.marketplace.delivery_deadline_days', 1, 60, 'jours', 1],
        // Créateurs
        'creator_rate'  => ['creators', 'Rémunération des vues', 'Montant versé aux créateurs éligibles pour 1 000 vues.', 'float', 'monetization.creator.rate_per_1000_views', 1, 100000, 'XOF', 1],
        'creator_min_followers' => ['creators', 'Programme créateur : abonnés requis', 'Nombre minimum d\'abonnés pour être éligible.', 'int', 'monetization.creator.min_followers', 0, 1000000, 'abonnés', 100],
        'creator_min_views' => ['creators', 'Programme créateur : vues requises (60 jours)', 'Nombre minimum de vues sur les 60 derniers jours.', 'int', 'monetization.creator.min_views_60_days', 0, 10000000, 'vues', 500],
        // Publicité dans les vidéos et boost
        'video_min_views' => ['ads', 'Pub dans une vidéo : vues minimales', 'Seules les vidéos déjà vues autant de fois reçoivent de la publicité.', 'int', 'monetization.ads.video_min_views', 0, 1000000, 'vues', 10],
        'video_gap_seconds' => ['ads', 'Pub dans une vidéo : intervalle', 'Au plus une publicité par membre toutes les N secondes.', 'int', 'monetization.ads.video_gap_seconds', 30, 3600, 'secondes', 10],
        'video_skip_after' => ['ads', 'Pub dans une vidéo : « Passer » après', 'Délai avant que le membre puisse passer la publicité.', 'int', 'monetization.ads.video_skip_after', 0, 30, 'secondes', 1],
        'boost_max_days' => ['ads', 'Boost : durée maximale', 'Durée la plus longue qu\'un membre peut choisir pour promouvoir une publication.', 'int', 'monetization.ads.boost_max_days', 1, 90, 'jours', 1],
    ];

    public const SECTIONS = [
        'money'        => 'Recharges, envois et retraits',
        'monetization' => 'Étoiles, abonnements et billets',
        'marketplace'  => 'Marketplace',
        'creators'     => 'Programme créateur',
        'ads'          => 'Publicité dans les vidéos et boost',
    ];

    private static ?array $defaults = null;

    /** Valeurs par défaut : celles du .env / de config/ au démarrage, avant tout réglage de l'administration. */
    public static function defaults(): array
    {
        if (self::$defaults === null) {
            $d = [];
            foreach (self::CATALOG as $k => $def) $d[$k] = self::cast($def[3], config($def[4]));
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

    public static function apply(): void
    {
        try {
            self::defaults();                       // mémorise les valeurs par défaut AVANT de les remplacer
            foreach (self::current() as $k => $v) config([self::CATALOG[$k][4] => self::cast(self::CATALOG[$k][3], $v)]);
            if ($name = trim((string) Setting::get('site_name', ''))) config(['app.name' => $name]);
        } catch (\Throwable $e) {
            // Base indisponible au démarrage (migrations en cours, build) : valeurs par défaut.
        }
    }

    /** Enregistre uniquement les valeurs qui diffèrent du défaut (déjà validées) ; revenir au défaut supprime le réglage. */
    public static function save(array $values): void
    {
        $defaults = self::defaults();
        $diff = [];
        foreach ($values as $k => $v) {
            if (! isset(self::CATALOG[$k])) continue;
            $v = self::cast(self::CATALOG[$k][3], $v);
            if ($v !== $defaults[$k]) $diff[$k] = $v;
        }
        $row = Setting::firstOrNew(['key' => self::KEY]);
        $row->fill(['value' => json_encode($diff), 'type' => 'json', 'group' => 'config', 'label' => 'Réglages d\'exploitation'])->save();
    }

    public static function rules(): array
    {
        $r = [];
        foreach (self::CATALOG as $k => [$sec, $label, $help, $type, $path, $min, $max, $unit, $step]) {
            $r['config.'.$k] = $type === 'bool' ? 'required|in:0,1' : 'required|numeric|min:'.$min.'|max:'.$max.($type === 'int' ? '|integer' : '').($step && $step > 1 && $type === 'int' && str_starts_with($k, 'topup') ? '|multiple_of:5' : '');
        }
        return $r;
    }

    public static function cast(string $type, mixed $v): int|float|bool
    {
        return match ($type) { 'bool' => filter_var($v, FILTER_VALIDATE_BOOLEAN), 'int' => (int) $v, default => (float) $v };
    }
}
