<?php

/*
 * Thèmes de couleur d'Attasa Book.
 *
 * Source unique côté PHP : validation (SettingsController), sélecteurs d'apparence
 * (Paramètres + menu mobile). Chaque clé doit avoir son bloc [data-theme="…"]
 * dans resources/css/app.css et sa couleur dans resources/js/app.js (store « theme ») ;
 * le test ThemesTest vérifie cette cohérence.
 */
return [
    'default' => 'orange',

    'themes' => [
        // Thèmes clairs
        'orange'      => ['label' => 'Orange',  'color' => '#F97316', 'dark' => false],
        'blue'        => ['label' => 'Bleu',    'color' => '#1877F2', 'dark' => false],
        'green'       => ['label' => 'Vert',    'color' => '#16A34A', 'dark' => false],
        'purple'      => ['label' => 'Violet',  'color' => '#7C3AED', 'dark' => false],
        'rose'        => ['label' => 'Rose',    'color' => '#E11D48', 'dark' => false],
        'teal'        => ['label' => 'Turquoise', 'color' => '#0D9488', 'dark' => false],
        // Thèmes sombres (le fond est commun, seule la couleur d'accent change)
        'dark'        => ['label' => 'Sombre orange',    'color' => '#F97316', 'dark' => true],
        'dark-blue'   => ['label' => 'Sombre bleu',      'color' => '#4F9BFF', 'dark' => true],
        'dark-green'  => ['label' => 'Sombre vert',      'color' => '#34D399', 'dark' => true],
        'dark-purple' => ['label' => 'Sombre violet',    'color' => '#A78BFA', 'dark' => true],
        'dark-rose'   => ['label' => 'Sombre rose',      'color' => '#FB7185', 'dark' => true],
        'dark-teal'   => ['label' => 'Sombre turquoise', 'color' => '#2DD4BF', 'dark' => true],
    ],
];
