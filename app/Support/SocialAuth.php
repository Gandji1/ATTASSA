<?php
namespace App\Support;

/** Fournisseurs de connexion sociale : disponibilité selon la configuration, jamais d'erreur 500 si non configuré. */
class SocialAuth
{
    public const PROVIDERS = ['google', 'apple'];

    public static function configured(string $provider): bool
    {
        $c = config("services.$provider");
        if (! is_array($c) || empty($c['client_id'])) return false;
        return match ($provider) {
            'google' => ! empty($c['client_secret']),
            'apple'  => ! empty($c['client_secret']) || (! empty($c['key_id']) && ! empty($c['team_id']) && ! empty($c['private_key'])),
            default  => false,
        };
    }

    /** @return string[] fournisseurs prêts à l'emploi */
    public static function available(): array
    {
        return array_values(array_filter(self::PROVIDERS, fn ($p) => self::configured($p)));
    }

    public static function label(string $provider): string
    {
        return ['google' => 'Google', 'apple' => 'Apple'][$provider] ?? ucfirst($provider);
    }
}
