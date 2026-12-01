<?php
// Fichier ajouté : les vues d'erreur appelaient __('errors.*') sans traduction,
// la page 404 affichait donc les clés brutes.
return [
    '403_title'   => 'Access denied',
    '403_message' => 'You do not have permission to view this page.',
    '404_title'   => 'Page not found',
    '404_message' => 'This page does not exist or has been moved.',
    '419_title'   => 'Session expired',
    '419_message' => 'Your session has expired. Please refresh the page and try again.',
    '500_title'   => 'Something went wrong',
    '500_message' => 'The problem has been reported. Please try again shortly.',
    'home'        => 'Back to home',
    'back'        => 'Back',
];
