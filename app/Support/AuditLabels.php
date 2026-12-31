<?php

namespace App\Support;

use App\Models\ActivityLog;
use App\Models\Setting;
use App\Services\SiteConfig;

/** Libellés lisibles du journal d'audit : action en français, détails résumés (avant → après), jamais de secret. */
class AuditLabels
{
    public const ACTIONS = [
        'settings_update' => 'Paramètres modifiés', 'finance_rates_updated' => 'Taux et tarifs modifiés', 'role_change' => 'Rôle modifié',
        'warn' => 'Avertissement', 'ban' => 'Suspension / bannissement', 'auto_suspend' => 'Suspension automatique', 'verify_user' => 'Compte vérifié',
        'delete_user' => 'Compte supprimé', 'impersonate' => 'Connexion en tant que', 'remove_content' => 'Contenu retiré', 'report_resolved' => 'Signalement traité',
        'appeal_decided' => 'Recours traité', 'verify_page' => 'Page vérifiée', 'unverify_page' => 'Badge de page retiré', 'suspend_page' => 'Page suspendue', 'restore_page' => 'Page rétablie', 'delete_page' => 'Page supprimée',
        'suspend_group' => 'Groupe suspendu', 'restore_group' => 'Groupe rétabli', 'delete_group' => 'Groupe supprimé',
        'follower_payout_approved' => 'Gains d\'abonnés validés', 'follower_payout_rejected' => 'Gains d\'abonnés refusés', 'withdrawal_paid' => 'Retrait payé', 'withdrawal_rejected' => 'Retrait refusé', 'withdrawal_retry' => 'Retrait relancé', 'payment_provider_update' => 'Passerelle de paiement modifiée', 'sticker_pack_add' => 'Pack de stickers créé', 'sticker_pack_update' => 'Pack de stickers modifié', 'sticker_add' => 'Stickers ajoutés', 'sticker_delete' => 'Sticker retiré', 'welcome_bonus_update' => 'Dotation de bienvenue modifiée', 'sound_library_add' => 'Son ajouté à la bibliothèque', 'sound_library_delete' => 'Son retiré de la bibliothèque', 'payment_provider_test' => 'Passerelle de paiement testée', 'wallet_grant' => 'Crédit accordé', 'verification_approved' => 'Badge vérifié accordé', 'verification_rejected' => 'Demande de badge refusée', 'verification_document_view' => 'Pièce d\'identité consultée', 'finance_export' => 'Export des transactions', 'audit_export' => 'Export du journal',
        'campaign_approved' => 'Campagne pub approuvée', 'campaign_rejected' => 'Campagne pub refusée', 'boost_approved' => 'Boost approuvé', 'boost_rejected' => 'Boost refusé', 'boost_stopped' => 'Boost arrêté',
        'members_export' => 'Liste des membres téléchargée', 'members_message' => 'Message envoyé aux membres',
        'announcement_create' => 'Annonce créée', 'announcement_update' => 'Annonce modifiée', 'announcement_delete' => 'Annonce supprimée',
    ];

    private const ROLES = ['user' => 'Membre', 'moderator' => 'Modérateur', 'admin' => 'Administrateur', 'super-admin' => 'Super-administrateur'];
    private const SECRET = '/secret|password|token|passwd|api[_-]?key|pin/i';

    public static function action(string $code): string
    {
        $code = preg_replace('/^admin_/', '', $code);
        if (isset(self::ACTIONS[$code])) return self::ACTIONS[$code];
        if (str_starts_with($code, 'verification_')) return 'Vérification d\'identité : '.substr($code, 13);
        if (str_starts_with($code, 'marketplace_dispute_')) return 'Litige marketplace : '.substr($code, 20);
        return ucfirst(str_replace('_', ' ', $code));
    }

    /** Libellé d'un réglage ('config.star_price', 'site_name'…). */
    public static function settingLabel(string $key): string
    {
        if (str_starts_with($key, 'config.') && isset(SiteConfig::CATALOG[substr($key, 7)])) return SiteConfig::CATALOG[substr($key, 7)][1];
        static $labels = null;
        $labels ??= Setting::pluck('label', 'key')->all();
        return $labels[$key] ?? $key;
    }

    private static function rateLabel(string $k): string
    {
        $c = \App\Services\FinanceRates::COMMISSIONS;
        return isset($c[$k]) ? $c[$k][0] : (['tip' => 'Pourboires (part d\'Attasa %)', 'withdrawal_fee' => 'Frais de retrait (%)', 'withdrawal_min' => 'Retrait minimum', 'ads_cpm' => 'Pub : prix pour 1000 affichages',
            'ads_cpc' => 'Pub : prix par clic', 'ads_min_budget' => 'Campagne : budget minimum', 'boost_min' => 'Boost : budget minimum', 'boost_auto' => 'Boosts automatiques',
            'marketplace_fee' => 'Marketplace sécurisé : part d\'Attasa (%)', 'marketplace_min_fee' => 'Marketplace : commission minimum', 'marketplace_release_hours' => 'Marketplace : libération auto (h)',
            'withdrawal_max' => 'Retrait : plafond par retrait', 'withdrawal_daily_max' => 'Retrait : plafond sur 24 h', 'withdrawal_daily_count' => 'Retrait : demandes sur 24 h',
            'withdrawal_auto_max' => 'Retrait : envoi automatique jusqu\'à', 'withdrawal_new_account_hours' => 'Retrait : ancienneté du compte (h)', 'withdrawal_topup_hold_hours' => 'Retrait : blocage des recharges récentes (h)'][$k] ?? $k);
    }

    private static function scalar(mixed $v): string
    {
        if (is_bool($v)) return $v ? 'oui' : 'non';
        if ($v === null || $v === '') return '—';
        if (is_array($v)) return implode(', ', array_map([self::class, 'scalar'], $v));
        $s = (string) $v;
        return mb_strlen($s) > 80 ? mb_substr($s, 0, 80).'…' : $s;
    }

    /** @return list<string> lignes de détail lisibles */
    public static function details(ActivityLog $log): array
    {
        $m = (array) $log->metadata;
        $lines = [];
        if (isset($m['changes']) && is_array($m['changes'])) {
            foreach ($m['changes'] as $key => $c) {
                $label = self::settingLabel((string) $key);
                $lines[] = preg_match(self::SECRET, (string) $key) ? $label.' : modifié'
                    : (is_array($c) && array_key_exists('to', $c) ? $label.' : '.self::scalar($c['from'] ?? null).' → '.self::scalar($c['to']) : $label.' : '.self::scalar($c));
            }
            unset($m['changes']);
        }
        if (isset($m['from'], $m['to']) && str_ends_with((string) $log->action, 'role_change')) {
            $from = implode(', ', array_map(fn ($r) => self::ROLES[$r] ?? $r, (array) $m['from']));
            $lines[] = 'Rôle : '.($from ?: '—').' → '.(self::ROLES[$m['to']] ?? $m['to']);
            unset($m['from'], $m['to']);
        }
        if (isset($m['avant'], $m['apres']) && is_array($m['avant']) && is_array($m['apres'])) {
            foreach ($m['apres'] as $k => $v) {
                if (($m['avant'][$k] ?? null) != $v) $lines[] = self::rateLabel((string) $k).' : '.self::scalar($m['avant'][$k] ?? null).' → '.self::scalar($v);
            }
            if (! $lines) $lines[] = 'Aucune valeur modifiée';
            unset($m['avant'], $m['apres']);
        }
        foreach ($m as $k => $v) {
            if (preg_match(self::SECRET, (string) $k)) continue;
            $lines[] = ucfirst(str_replace('_', ' ', (string) $k)).' : '.self::scalar($v);
        }
        return $lines;
    }
}
