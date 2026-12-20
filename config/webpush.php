<?php

/**
 * Notifications push du navigateur (Web Push, protocole VAPID). Sans clés, la fonction est désactivée proprement :
 * aucun bouton n'est proposé aux membres. Générer les clés une fois : php artisan webpush:keys
 * puis les enregistrer dans les variables d'environnement (VAPID_PUBLIC_KEY, VAPID_PRIVATE_KEY).
 */
return [
    'public_key'  => env('VAPID_PUBLIC_KEY'),
    'private_key' => env('VAPID_PRIVATE_KEY'),
    // Adresse de contact transmise aux services push (mailto: ou URL du site)
    'subject'     => env('VAPID_SUBJECT', 'mailto:'.env('MAIL_FROM_ADDRESS', 'noreply@attasabook.com')),
    'ttl'         => (int) env('WEBPUSH_TTL', 86400),
    // Un membre actif depuis moins de ce délai (secondes) reçoit ses messages en temps réel (alerte sur son canal personnel) : pas de push
    'online_window' => (int) env('PUSH_ONLINE_WINDOW', 15),
];
