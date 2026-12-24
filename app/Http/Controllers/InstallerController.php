<?php

namespace App\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/** Installation de l'application : page /installer, téléchargements, manifeste PWA, page hors ligne, liaison Android. */
class InstallerController extends Controller
{
    public const PLATFORMS = ['android', 'play', 'windows', 'macos', 'linux', 'linux_deb'];

    /**
     * Téléchargements réellement disponibles : l'adresse est configurée ET le fichier existe (une release GitHub qui n'est pas encore publiée
     * ne doit jamais produire un lien qui mène à une page 404). Vérification par requête HEAD, mémorisée 5 minutes (2 minutes si rien n'est prêt).
     * @return array<string,string> plateforme => adresse du fichier
     */
    public static function available(): array
    {
        // Une adresse complète (https://…) ou un fichier posé sur le site lui-même (/apps/Attasa.apk).
        $configured = array_filter(array_map(fn ($p) => config("installers.downloads.$p"), array_combine(self::PLATFORMS, self::PLATFORMS)), fn ($u) => is_string($u) && (preg_match('#^https://#i', $u) || str_starts_with($u, '/')));
        if (! $configured) return [];
        $key = 'installer:available:'.md5(json_encode($configured));
        try {
            $hit = Cache::get($key);
            if (is_array($hit)) return $hit;
        } catch (\Throwable) { /* cache indisponible : on vérifie directement */ }
        $ok = [];
        foreach ($configured as $platform => $url) {
            // Fichier du site : on vérifie qu'il est bien là, et on renvoie son adresse complète
            if (str_starts_with($url, '/')) {
                if (is_file(public_path(ltrim($url, '/')))) $ok[$platform] = url($url);
                continue;
            }
            // Seuls les fichiers d'une release GitHub peuvent manquer (release pas encore publiée) : les autres liens (boutique, site) sont repris tels quels
            if (! preg_match('#^https://(www\.)?github\.com/#i', $url)) { $ok[$platform] = $url; continue; }
            try {
                if (Http::timeout(4)->withOptions(['allow_redirects' => ['max' => 5]])->head($url)->successful()) $ok[$platform] = $url;
            } catch (\Throwable) { /* injoignable : non proposé */ }
        }
        try { Cache::put($key, $ok, now()->addMinutes($ok ? 5 : 2)); } catch (\Throwable) {}
        return $ok;
    }

    public function page()
    {
        $dispo = self::available();
        $liens = [];
        foreach (self::PLATFORMS as $p) {
            $liens[$p] = isset($dispo[$p]) ? route('installer.download', $p) : null;
        }
        // Poids de l'APK quand il est posé sur le site : la page l'annonce, pour rassurer sur un forfait mobile.
        $apk = public_path('apps/'.config('installers.files.android'));
        $poidsApk = is_file($apk) ? max(1, (int) round(filesize($apk) / 1024)).' ko' : null;
        $renderer = new \BaconQrCode\Renderer\ImageRenderer(new \BaconQrCode\Renderer\RendererStyle\RendererStyle(180, 1), new \BaconQrCode\Renderer\Image\SvgImageBackEnd());
        $qr = (new \BaconQrCode\Writer($renderer))->writeString(route('installer'));
        return view('installer', ['liens' => $liens, 'nom' => config('app.name'), 'qr' => $qr, 'poidsApk' => $poidsApk]);
    }

    /** Redirige vers le fichier : les membres restent sur le domaine du site tant qu'ils n'ont pas cliqué sur « Télécharger ». */
    public function download(string $platform): RedirectResponse
    {
        abort_unless(in_array($platform, self::PLATFORMS, true), 404);
        $url = self::available()[$platform] ?? null;
        if (! $url) return redirect()->route('installer')->with('error', "Ce téléchargement n'est pas encore disponible. Vous pouvez déjà installer l'application depuis votre navigateur.");
        return redirect()->away($url, 302, ['Cache-Control' => 'no-store']);
    }

    public function manifest(): JsonResponse
    {
        $nom = config('app.name');
        $icone = fn (string $f, int $s, string $purpose = 'any') => ['src' => "/icons/$f", 'sizes' => "{$s}x{$s}", 'type' => 'image/png', 'purpose' => $purpose];
        $raccourci = fn (string $n, string $court, string $url) => ['name' => $n, 'short_name' => $court, 'url' => $url,
            'icons' => [['src' => '/icons/icon-192.png', 'sizes' => '192x192', 'type' => 'image/png']]];

        $data = [
            'id'               => '/',
            'name'             => $nom,
            'short_name'       => $nom,
            'description'      => __('app.tagline'),
            'lang'             => 'fr',
            'dir'              => 'ltr',
            'start_url'        => '/?source=pwa',
            'scope'            => '/',
            'display'          => 'standalone',
            'display_override' => ['standalone', 'minimal-ui'],
            'orientation'      => 'any',
            'theme_color'      => config('installers.theme_color'),
            'background_color' => config('installers.background_color'),
            'categories'       => ['social', 'entertainment'],
            'icons'            => [
                $icone('icon-192.png', 192), $icone('icon-512.png', 512),
                $icone('maskable-192.png', 192, 'maskable'), $icone('maskable-512.png', 512, 'maskable'),
            ],
            'shortcuts'        => [
                $raccourci('Lives en direct', 'Lives', '/live?source=shortcut'),
                $raccourci('Messages', 'Messages', '/messages?source=shortcut'),
                $raccourci('Reels', 'Reels', '/reels?source=shortcut'),
                $raccourci('Notifications', 'Alertes', '/notifications?source=shortcut'),
            ],
            'launch_handler'   => ['client_mode' => ['navigate-existing', 'auto']],
            'prefer_related_applications' => false,
            // Application Android correspondante : le navigateur peut alors dire au site qu'elle est déjà
            // installée (getInstalledRelatedApps), ce qui évite de proposer l'installation à qui l'a déjà.
            'related_applications' => [[
                'platform' => 'play',
                'id'       => config('installers.android.package'),
                'url'      => url('/installer'),
            ]],
        ];
        if (is_file(public_path('icons/screenshot-wide.png'))) {
            $data['screenshots'] = [
                ['src' => '/icons/screenshot-wide.png', 'sizes' => '1280x720', 'type' => 'image/png', 'form_factor' => 'wide', 'label' => 'Fil d\'actualité'],
                ['src' => '/icons/screenshot-narrow.png', 'sizes' => '540x960', 'type' => 'image/png', 'form_factor' => 'narrow', 'label' => 'Lives en direct'],
            ];
        }
        return response()->json($data, 200, ['Content-Type' => 'application/manifest+json', 'Cache-Control' => 'public, max-age=3600'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /** Déclaration Digital Asset Links : lie l'application Android au site (sans elle, Android affiche une barre d'adresse). */
    public function assetLinks(): JsonResponse
    {
        $empreintes = config('installers.android.fingerprints');
        $data = $empreintes ? [[
            'relation' => ['delegate_permission/common.handle_all_urls'],
            'target'   => ['namespace' => 'android_app', 'package_name' => config('installers.android.package'), 'sha256_cert_fingerprints' => $empreintes],
        ]] : [];
        return response()->json($data, 200, ['Cache-Control' => 'public, max-age=3600'], JSON_UNESCAPED_SLASHES);
    }

    public function offline()
    {
        return response()->view('offline', [], 200)->header('Cache-Control', 'no-cache');
    }
}
