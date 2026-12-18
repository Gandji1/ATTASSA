<?php

namespace App\Support;

use App\Listeners\HonorNotificationPreferences;
use App\Models\User;
use Illuminate\Notifications\Notification;

/**
 * Canaux de notification choisis par le membre (Paramètres → Notifications), dans User::notification_preferences :
 *   « likes »        : notification dans l'application (cloche) ; false = aucune notification de ce type, tous canaux confondus ;
 *   « email_likes »  : en plus, un e-mail ;
 *   « push_likes »   : en plus, une notification push sur les appareils abonnés.
 * Les valeurs par défaut sont volontairement sobres : pas d'e-mail pour les réactions, pas de push pour les « J'aime ».
 */
class NotificationChannels
{
    public const EMAIL = 'email';
    public const PUSH  = 'push';

    /** E-mail activé par défaut pour : l'argent reçu. Tout le reste est à la demande du membre. */
    public const EMAIL_DEFAULT_ON = ['payments', 'creator_earnings'];

    /** Push désactivé par défaut pour les notifications les plus bavardes. */
    public const PUSH_DEFAULT_OFF = ['likes', 'shares', 'new_followers', 'page_updates', 'group_activity'];

    /** Clé de préférence d'une notification (null : notification de sécurité/modération, jamais coupée). */
    public static function keyFor(Notification $n): ?string
    {
        return method_exists($n, 'preferenceKey') ? $n->preferenceKey() : (HonorNotificationPreferences::MAP[get_class($n)] ?? null);
    }

    /** Clés qui peuvent porter un canal e-mail ou push (toutes les catégories de la page des réglages, messages exceptés). */
    public static function channelKeys(): array
    {
        return array_values(array_diff(HonorNotificationPreferences::keys(), ['messages']));
    }

    public static function wants(User $user, string $channel, ?string $key): bool
    {
        $prefs = is_array($user->notification_preferences) ? $user->notification_preferences : [];
        if ($key === null) {
            // Notifications de sécurité/modération : push oui (urgent), e-mail non (elles ont déjà leur propre e-mail si utile)
            return $channel === self::PUSH;
        }
        if (($prefs[$key] ?? true) === false) return false;           // catégorie coupée
        $explicit = $prefs[$channel.'_'.$key] ?? null;
        if ($explicit !== null) return (bool) $explicit;
        return $channel === self::EMAIL
            ? in_array($key, self::EMAIL_DEFAULT_ON, true)
            : ! in_array($key, self::PUSH_DEFAULT_OFF, true);
    }

    /** Push des nouveaux messages : actif sauf si le membre l'a coupé (clé « messages »). */
    public static function messagePushWanted(User $user): bool
    {
        $prefs = is_array($user->notification_preferences) ? $user->notification_preferences : [];
        return ($prefs['messages'] ?? true) !== false;
    }

    /** Lien signé de désinscription (sans connexion) d'un type d'e-mail. */
    public static function unsubscribeUrl(User $user, string $key): string
    {
        return \Illuminate\Support\Facades\URL::signedRoute('notifications.unsubscribe', ['user' => $user->id, 'key' => $key]);
    }
}
