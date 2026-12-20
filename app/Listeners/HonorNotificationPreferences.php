<?php

namespace App\Listeners;

use Illuminate\Notifications\Events\NotificationSending;

/**
 * Respecte les préférences de notification choisies dans Paramètres → Notifications.
 * Un écouteur de NotificationSending qui renvoie false annule l'envoi : un seul endroit pour toutes les classes.
 *
 * Les notifications de sécurité, de retrait, de vérification et de modération ne sont jamais coupées.
 */
class HonorNotificationPreferences
{
    /** classe de notification => clé de préférence */
    public const MAP = [
        \App\Notifications\PostReacted::class      => 'likes',
        \App\Notifications\PostCommented::class    => 'comments',
        \App\Notifications\CommentReplied::class   => 'comments',
        \App\Notifications\PostShared::class       => 'shares',
        \App\Notifications\Mentioned::class        => 'tags',
        \App\Notifications\FriendRequestReceived::class => 'friend_requests',
        \App\Notifications\FriendRequestAccepted::class => 'friend_requests',
        \App\Notifications\NewFollower::class      => 'new_followers',
        \App\Notifications\BirthdayReminder::class => 'birthdays',
        \App\Notifications\BirthdayWishReceived::class => 'birthdays',
        \App\Notifications\LiveInvited::class      => 'lives',
        \App\Notifications\LiveStarted::class      => 'lives',
        \App\Notifications\EventInvited::class     => 'events',
        \App\Notifications\EventReminder::class    => 'events',
        \App\Notifications\EventChanged::class     => 'events',
        \App\Notifications\GroupAnnouncementPosted::class => 'group_activity',
        \App\Notifications\GroupRequestApproved::class    => 'group_activity',
        \App\Notifications\MoneyReceived::class    => 'payments',
        \App\Notifications\CampaignApproved::class => 'ads_updates',
        \App\Notifications\CampaignRejected::class => 'ads_updates',
        \App\Notifications\CallMissed::class       => 'calls',
        \App\Notifications\GameChallenge::class    => 'games',
        \App\Notifications\StoryReplied::class     => 'stories',
        \App\Notifications\MarketplaceOffer::class => 'marketplace',
        \App\Notifications\MarketplaceOfferUpdated::class => 'marketplace',
        \App\Notifications\JobApplicationStatusChanged::class => 'jobs',
        \App\Notifications\JobApplicationReceived::class => 'jobs',
        \App\Notifications\PagePostPublished::class => 'page_updates',
        \App\Notifications\NewPostPublished::class  => 'new_posts',
        \App\Notifications\HashtagPostPublished::class => 'followed_hashtags',
        \App\Notifications\PageTeamChanged::class   => 'page_updates',
    ];

    /** Catégories de notification (clés de préférence). « messages » : push des nouveaux messages. */
    public static function keys(): array
    {
        return array_values(array_unique(array_merge(array_values(self::MAP), ['creator_earnings', 'payments', 'messages'])));
    }

    /** Toutes les clés enregistrables : catégories + canaux « email_<catégorie> » et « push_<catégorie> ». */
    public static function allKeys(): array
    {
        $cats = array_values(array_diff(self::keys(), ['messages']));
        return array_merge(self::keys(), array_map(fn ($k) => 'email_'.$k, $cats), array_map(fn ($k) => 'push_'.$k, $cats));
    }

    public function handle(NotificationSending $event): bool
    {
        $notification = $event->notification;
        $key = method_exists($notification, 'preferenceKey')
            ? $notification->preferenceKey()
            : (self::MAP[get_class($notification)] ?? null);
        if ($key === null) {
            return true;
        }
        $prefs = $event->notifiable->notification_preferences ?? null;
        return ! is_array($prefs) || ($prefs[$key] ?? true) !== false;
    }
}
