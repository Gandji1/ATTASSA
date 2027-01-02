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

// Fichier déposé sur le site lui-même (public/apps/…) : prioritaire sur la release GitHub. L'APK Android y est,
// pour que le téléchargement marche depuis le site, sans dépendre d'une publication GitHub.
$local = fn (string $file) => is_file(public_path('apps/'.$file)) ? '/apps/'.$file : null;

$files = [
    'android'  => 'Attasa.apk',
    'windows'  => 'Attasa-Setup.exe',
    'macos'    => 'Attasa.dmg',
    'linux'    => 'Attasa.AppImage',
    'linux_deb' => 'Attasa.deb',
];

return [
    'files' => $files,

    'downloads' => [
        'android'   => env('INSTALLER_ANDROID_URL')   ?: ($local($files['android']) ?: $github($files['android'])),  // APK signé (installation directe)
        'play'      => env('INSTALLER_PLAY_URL'),                                       // fiche Google Play (si publiée)
        'windows'   => env('INSTALLER_WINDOWS_URL')   ?: ($local($files['windows']) ?: $github($files['windows'])),
        'macos'     => env('INSTALLER_MACOS_URL')     ?: ($local($files['macos']) ?: $github($files['macos'])),
        'linux'     => env('INSTALLER_LINUX_URL')     ?: ($local($files['linux']) ?: $github($files['linux'])),
        'linux_deb' => env('INSTALLER_LINUX_DEB_URL') ?: ($local($files['linux_deb']) ?: $github($files['linux_deb'])),
    ],

    // Application Android (activité web de confiance) : l'identifiant et les empreintes servent à /.well-known/assetlinks.json
    // qui prouve à Android que l'application et le site appartiennent au même propriétaire (plein écran sans barre d'adresse).
    'android' => [
        'package'      => env('ANDROID_PACKAGE', 'com.attasabook.app'),
        // Version de l'APK posé dans public/apps/ : le site s'en sert pour savoir si l'application
        // installée sur le téléphone est en retard (et ne proposer la mise à jour qu'à ce moment-là).
        // À augmenter à chaque nouvel APK, avec le VERSION_CODE utilisé pour le construire.
        'version_code' => (int) env('ANDROID_VERSION_CODE', 30),
        'version_name' => env('ANDROID_VERSION_NAME', '1.2.0'),
        // Première version de l'APK qui sait partager l'écran du téléphone dans un live
        'ecran_depuis' => 30,
        // Empreinte du certificat qui signe l'APK publié (information publique : elle est faite pour être
        // affichée dans /.well-known/assetlinks.json). Une variable d'environnement peut en ajouter d'autres,
        // par exemple celle de la signature par Google Play.
        'fingerprints' => array_values(array_filter(array_map('trim', explode(',', (string) env(
            'ANDROID_SHA256_FINGERPRINTS',
            '9D:E8:AA:5C:38:5E:71:62:5A:52:EC:81:5B:20:96:F5:4D:AD:29:27:C5:02:E7:D8:40:B7:70:3B:E5:9C:48:1B'
        ))))),
    ],

    // Mettre à true une fois les installateurs signés (certificat Windows, compte Apple Developer) : retire les avertissements de la page.
    'signed' => [
        'windows' => (bool) env('INSTALLERS_WINDOWS_SIGNED', false),
        'macos'   => (bool) env('INSTALLERS_MACOS_SIGNED', false),
    ],

    'theme_color'      => '#FFFFFF',   // barre du téléphone : neutre, jamais la couleur d'un thème
    'background_color' => '#FFFFFF',
];
