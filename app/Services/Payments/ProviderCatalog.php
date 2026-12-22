<?php

namespace App\Services\Payments;

/**
 * Liste des prestataires pris en charge : identifiants à saisir, couverture par défaut, capacités.
 * Ajouter un prestataire = une entrée ici + une classe « TopupGateway » (+ « PayoutGateway » s'il sait envoyer de l'argent).
 */
final class ProviderCatalog
{
    public const ALL = [
        'fedapay' => [
            'label'   => 'FedaPay',
            'topup'   => FedaPayGateway::class,
            'payout'  => FedaPayPayoutGateway::class,
            'sandbox' => true,
            'countries' => ['BJ', 'TG', 'CI', 'NE', 'SN'],
            'summary' => 'Bénin, Togo, Côte d\'Ivoire, Niger, Sénégal · Mobile Money (MTN, Moov, Celtiis, Mixx) et cartes Visa/Mastercard · retraits automatiques Bénin, Togo, Côte d\'Ivoire.',
            'fields'  => [
                ['key' => 'secret_key', 'label' => 'Clé secrète (sk_live_… ou sk_sandbox_…)', 'help' => 'FedaPay → Paramètres → Clés API'],
                ['key' => 'webhook_secret', 'label' => 'Secret du webhook (wh_…)', 'help' => 'FedaPay → Webhooks → votre webhook → « Clé secrète du point de terminaison »', 'optional' => true],
            ],
            'steps'   => [
                'Connectez-vous sur app.fedapay.com avec le compte entreprise FedaPay (compte actif).',
                'Ouvrez le menu « Paramètres » puis « Clés API » (ou « Développeurs → Clés API »). Copiez la « Clé secrète » : elle commence par sk_live_ (production) ou sk_sandbox_ (essais).',
                'Collez-la ci-dessous dans « Clé secrète » et choisissez le mode « Production (live) » pour une clé sk_live_, « Essais (sandbox) » pour une clé sk_sandbox_.',
                'Dans FedaPay, menu « Webhooks » → « Créer un webhook » : collez l\'adresse « Webhook » affichée ci-dessous, gardez « Recevoir tous les événements », puis créez-le.',
                'Ouvrez le webhook créé et copiez sa « Clé secrète » (wh_…) : collez-la dans « Secret du webhook ». Sans elle, les notifications ne peuvent pas être authentifiées (les paiements sont quand même vérifiés chez FedaPay).',
                'Cochez « Activer », enregistrez, puis cliquez « Tester la connexion » : le solde FedaPay s\'affiche. Pour les retraits automatiques, le solde FedaPay doit être approvisionné.',
            ],
            'dashboard' => 'https://app.fedapay.com',
        ],
        'cinetpay' => [
            'label'   => 'CinetPay',
            'topup'   => CinetPayGateway::class,
            'payout'  => CinetPayTransferGateway::class,
            'sandbox' => false,
            'countries' => ['CI', 'SN', 'ML', 'BF', 'NE', 'TG', 'BJ', 'GN', 'CM', 'CD', 'GA', 'CG'],
            'summary' => 'Côte d\'Ivoire, Sénégal, Mali, Burkina, Niger, Togo, Bénin, Guinée, Cameroun, RD Congo… · Mobile Money et cartes · retraits automatiques via le service « Transfert ».',
            'fields'  => [
                ['key' => 'api_key', 'label' => 'Clé API (apikey)', 'help' => 'CinetPay → Intégration → clés API'],
                ['key' => 'site_id', 'label' => 'Identifiant du site (site_id)', 'help' => 'CinetPay → Intégration', 'secret' => false],
                ['key' => 'secret_key', 'label' => 'Clé secrète', 'help' => 'CinetPay → Intégration', 'optional' => true],
                ['key' => 'transfer_password', 'label' => 'Mot de passe du service Transfert', 'help' => 'CinetPay → Transfert → mot de passe API (sans lui : pas de retraits automatiques)', 'optional' => true],
            ],
            'steps'   => [
                'Connectez-vous sur app.cinetpay.com (compte marchand validé).',
                'Menu « Intégration » (ou « Développeurs ») : copiez la Clé API (apikey), l\'identifiant du site (site_id) et la Clé secrète.',
                'Pour les retraits automatiques : menu « Transfert » → définissez le mot de passe API de transfert et approvisionnez le solde de transfert.',
                'Collez les valeurs ci-dessous, cochez « Activer », enregistrez, puis « Tester la connexion ».',
                'Déclarez dans CinetPay les deux adresses de notification affichées ci-dessous (paiement et transfert).',
            ],
            'dashboard' => 'https://app.cinetpay.com',
        ],
        'kkiapay' => [
            'label'   => 'KKiaPay',
            'topup'   => KkiapayGateway::class,
            'payout'  => null,
            'sandbox' => true,
            'countries' => ['BJ', 'CI', 'TG', 'SN', 'NE'],
            'summary' => 'Bénin, Côte d\'Ivoire, Togo, Sénégal, Niger · Mobile Money et cartes · recharges SEULEMENT (pas d\'envoi automatique d\'argent aux membres).',
            'fields'  => [
                ['key' => 'public_key', 'label' => 'Clé publique', 'help' => 'KKiaPay → Développeurs → Clés API', 'secret' => false],
                ['key' => 'private_key', 'label' => 'Clé privée', 'help' => 'KKiaPay → Développeurs → Clés API'],
                ['key' => 'secret', 'label' => 'Clé secrète', 'help' => 'KKiaPay → Développeurs → Clés API'],
                ['key' => 'webhook_secret', 'label' => 'Secret de hachage du webhook', 'help' => 'KKiaPay → Développeurs → Webhook → « secret hash »', 'optional' => true],
            ],
            'steps'   => [
                'Connectez-vous sur app.kkiapay.me (compte activé).',
                'Menu « Développeurs » (Clés API) : copiez la clé publique, la clé privée et la clé secrète. Utilisez d\'abord le mode « Essais (sandbox) » avec les clés de test.',
                'Menu « Webhook » : ajoutez l\'adresse « Webhook » affichée ci-dessous, choisissez les événements de transaction et définissez un « secret de hachage » ; recopiez ce même secret ci-dessous.',
                'Collez les clés, cochez « Activer », enregistrez, puis « Tester la connexion ». Faites une recharge de test de 100 XOF avant de passer en production.',
                'KKiaPay ne sert qu\'aux RECHARGES : pour les retraits automatiques, activez FedaPay, PayDunya ou CinetPay.',
            ],
            'dashboard' => 'https://app.kkiapay.me',
        ],
        'paydunya' => [
            'label'   => 'PayDunya',
            'topup'   => PayDunyaGateway::class,
            'payout'  => PayDunyaPayoutGateway::class,
            'sandbox' => true,
            'countries' => ['SN', 'CI', 'BJ', 'TG', 'ML', 'BF', 'CM'],
            'summary' => 'Sénégal, Côte d\'Ivoire, Bénin, Togo, Mali, Burkina, Cameroun · Orange Money, Wave, MTN, Moov, Free, cartes · retraits automatiques (déboursement, en mode live).',
            'fields'  => [
                ['key' => 'master_key', 'label' => 'Clé principale (Master key)', 'help' => 'PayDunya → Intégrez notre API → votre application → Afficher les clés API'],
                ['key' => 'private_key', 'label' => 'Clé privée (Private key)', 'help' => 'idem (test_private_… en mode test, live_private_… en live)'],
                ['key' => 'token', 'label' => 'Token', 'help' => 'idem'],
            ],
            'steps'   => [
                'Connectez-vous sur paydunya.com avec un compte Business activé.',
                'Menu « Intégrez notre API » → « Configurer une nouvelle application » (ou ouvrez l\'application existante) → « Afficher les clés API » : copiez la clé principale (Master key), la clé privée et le token.',
                'Collez-les ci-dessous (clés « test_ » en mode essais, clés « live_ » en production, après avoir activé le mode production de l\'application).',
                'Pour les retraits automatiques : dans la configuration de l\'application, activez l\'API de déboursement (PER) et approvisionnez le compte PayDunya.',
                'Cochez « Activer », enregistrez, puis « Tester la connexion ». L\'adresse de notification (IPN) est envoyée automatiquement à chaque paiement.',
            ],
            'dashboard' => 'https://paydunya.com',
        ],
    ];

    /** @return array<string, mixed> */
    public static function get(string $key): array
    {
        return self::ALL[$key] ?? throw new \InvalidArgumentException("Prestataire inconnu : $key");
    }

    public static function exists(string $key): bool
    {
        return isset(self::ALL[$key]);
    }

    /** @return list<string> */
    public static function keys(): array
    {
        return array_keys(self::ALL);
    }

    public static function label(?string $key): string
    {
        return self::ALL[$key]['label'] ?? ucfirst((string) $key);
    }

    /** Adresses de notification à déclarer chez le prestataire (copiées depuis l'administration). */
    public static function webhookUrls(string $key): array
    {
        return match ($key) {
            'cinetpay' => ['Notification de paiement' => route('webhooks.cinetpay'), 'Notification de transfert' => route('webhooks.cinetpay.transfer')],
            default    => ['Webhook' => route('webhooks.provider', ['provider' => $key])],
        };
    }
}
