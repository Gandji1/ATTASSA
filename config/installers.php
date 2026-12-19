<?php

/**
 * Applications installables (PWA, Android, ordinateur) : liens de téléchargement et identité de l'application Android.
 *
 * Deux façons de renseigner les liens :
 *  - INSTALLERS_GITHUB_REPO=proprietaire/depot : utilise les fichiers publiés par le workflow « Applications » dans la dernière
 *    release GitHub (noms de fichiers fixes, voir `files`) ;
 *  - INSTALLER_*_URL : une adresse précise par plateforme (prioritaire), par exemple un lien Google Play ou votre CDN.
 * Une plateforme sans lien n'est pas proposée en téléchargement : la page /installer l'annonce « bientôt disponible ».
 */

$repo = env('INSTALLERS_GITHUB_REPO');
$github = fn (string $file) => $repo ? "https://github.com/{$repo}/releases/latest/download/{$file}" : null;

$files = [
    'android'  => 'Attasa-Book.apk',
    'windows'  => 'Attasa-Book-Setup.exe',
    'macos'    => 'Attasa-Book.dmg',
    'linux'    => 'Attasa-Book.AppImage',
    'linux_deb' => 'Attasa-Book.deb',
];

return [
    'files' => $files,

    'downloads' => [
        'android'   => env('INSTALLER_ANDROID_URL')   ?: $github($files['android']),    // APK signé (installation directe)
        'play'      => env('INSTALLER_PLAY_URL'),                                       // fiche Google Play (si publiée)
        'windows'   => env('INSTALLER_WINDOWS_URL')   ?: $github($files['windows']),
        'macos'     => env('INSTALLER_MACOS_URL')     ?: $github($files['macos']),
        'linux'     => env('INSTALLER_LINUX_URL')     ?: $github($files['linux']),
        'linux_deb' => env('INSTALLER_LINUX_DEB_URL') ?: $github($files['linux_deb']),
    ],

    // Application Android (activité web de confiance) : l'identifiant et les empreintes servent à /.well-known/assetlinks.json
    // qui prouve à Android que l'application et le site appartiennent au même propriétaire (plein écran sans barre d'adresse).
    'android' => [
        'package'      => env('ANDROID_PACKAGE', 'com.attasabook.app'),
        'fingerprints' => array_values(array_filter(array_map('trim', explode(',', (string) env('ANDROID_SHA256_FINGERPRINTS', ''))))),
    ],

    // Mettre à true une fois les installateurs signés (certificat Windows, compte Apple Developer) : retire les avertissements de la page.
    'signed' => [
        'windows' => (bool) env('INSTALLERS_WINDOWS_SIGNED', false),
        'macos'   => (bool) env('INSTALLERS_MACOS_SIGNED', false),
    ],

    'theme_color'      => '#F97316',
    'background_color' => '#FFFFFF',
];
