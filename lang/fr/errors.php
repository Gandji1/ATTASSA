<?php
// Fichier ajouté : les vues d'erreur appelaient __('errors.*') sans traduction,
// la page 404 affichait donc les clés brutes.
return [
    '403_title'   => 'Accès refusé',
    '403_message' => "Vous n'avez pas l'autorisation de consulter cette page.",
    '404_title'   => 'Page introuvable',
    '404_message' => "Cette page n'existe pas ou a été déplacée.",
    '419_title'   => 'Session expirée',
    '419_message' => 'Votre session a expiré. Veuillez rafraîchir la page et réessayer.',
    '500_title'   => 'Une erreur est survenue',
    '500_message' => "Le problème a été signalé. Merci de réessayer dans un instant.",
    'home'        => "Retour à l'accueil",
    'back'        => 'Retour',
];
