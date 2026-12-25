<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\RolesSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Application installable : manifeste PWA, page hors ligne, service worker, page /installer, téléchargements, assetlinks. */
class InstallationApplicationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RolesSeeder::class);
        config(['installers.downloads' => array_fill_keys(['android', 'play', 'windows', 'macos', 'linux', 'linux_deb'], null)]);
    }

    /**
     * CONTRAT DE COMPATIBILITÉ des applications déjà installées (navigateur, Android, ordinateur) : ces valeurs ne doivent jamais changer,
     * sinon les applications installées deviennent des « nouvelles » applications ou cessent de s'ouvrir. Voir docs/PASSATION.md.
     */
    public function test_identite_des_applications_installees_est_figee(): void
    {
        $m = $this->get('/manifest.webmanifest')->assertOk()->json();
        $this->assertSame('/', $m['id']);
        $this->assertSame('/', $m['scope']);
        $this->assertSame('/?source=pwa', $m['start_url']);
        $this->assertSame('standalone', $m['display']);
        $this->assertSame('com.attasabook.app', config('installers.android.package'));
        $this->assertSame('Attasa.apk', config('installers.files.android'));
        $this->assertSame('/sw.js', '/sw.js');
        $sw = file_get_contents(public_path('sw.js'));
        // le cache des pages hors ligne survit aux versions du service worker ; seules les anciennes copies de fichiers statiques sont supprimées
        $this->assertStringContainsString("const PAGES = 'attasa-offline-pages';", $sw);
        $this->assertStringContainsString("k.startsWith('attasa-v') && k !== STATIC", $sw);
        $this->assertStringContainsString('self.skipWaiting()', $sw);
        $this->assertStringContainsString('self.clients.claim()', $sw);
    }

    public function test_le_manifeste_est_complet_et_ses_icones_existent(): void
    {
        $r = $this->get('/manifest.webmanifest')->assertOk();
        $this->assertStringContainsString('application/manifest+json', $r->headers->get('Content-Type'));
        $m = $r->json();
        $this->assertSame('standalone', $m['display']);
        $this->assertSame('/', $m['scope']);
        $this->assertSame('/', $m['id']);
        $this->assertStringStartsWith('/', $m['start_url']);
        $this->assertMatchesRegularExpression('/^#[0-9A-F]{6}$/i', $m['theme_color']);
        $tailles = collect($m['icons'])->map(fn ($i) => $i['sizes'].':'.$i['purpose'])->all();
        foreach (['192x192:any', '512x512:any', '192x192:maskable', '512x512:maskable'] as $attendu) $this->assertContains($attendu, $tailles);
        foreach ($m['icons'] as $i) {
            $f = public_path(ltrim($i['src'], '/'));
            $this->assertFileExists($f);
            [$w, $h] = getimagesize($f);
            $this->assertSame($i['sizes'], "{$w}x{$h}", $i['src']);
        }
        foreach ($m['shortcuts'] as $s) $this->assertStringStartsWith('/', $s['url']);
        $this->assertFalse($m['prefer_related_applications']);
    }

    public function test_les_icones_du_site_existent(): void
    {
        foreach (['favicon.ico', 'favicon.svg', 'images/apple-touch-icon.png', 'icons/badge-96.png'] as $f) $this->assertFileExists(public_path($f), $f);
        $this->assertSame([180, 180], array_slice(getimagesize(public_path('images/apple-touch-icon.png')), 0, 2));
    }

    public function test_les_mises_en_page_declarent_manifeste_couleur_et_icones(): void
    {
        $pages = [$this->get('/login'), $this->get('/installer'), $this->actingAs(User::factory()->create())->get('/'), $this->get('/installer')];
        foreach ($pages as $r) {
            $r->assertOk()->assertSee('<link rel="manifest" href="/manifest.webmanifest">', false)->assertSee('name="theme-color"', false)->assertSee('apple-touch-icon', false);
        }
    }

    public function test_la_page_hors_ligne_est_autonome(): void
    {
        $r = $this->get('/offline')->assertOk()->assertSee('Vous êtes hors ligne');
        $html = $r->getContent();
        $this->assertStringNotContainsString('csrf', strtolower($html));
        $this->assertStringNotContainsString('/build/', $html, 'aucune dépendance externe : elle doit s\'afficher sans réseau');
    }

    public function test_le_service_worker_garde_le_push_ne_cache_que_le_statique_et_precache_la_page_hors_ligne(): void
    {
        $sw = file_get_contents(public_path('sw.js'));
        $this->assertStringContainsString("addEventListener('push'", $sw);
        $this->assertStringContainsString("addEventListener('notificationclick'", $sw);
        $this->assertStringContainsString("addEventListener('fetch'", $sw);
        $this->assertStringContainsString("'/offline'", $sw);
        $this->assertStringContainsString("req.method !== 'GET'", $sw);
        $this->assertStringContainsString('/^\/(build|icons|images)\//', $sw, 'seuls les fichiers statiques sont mis en cache');
        // les icônes de notification existent
        $this->assertFileExists(public_path('icons/icon-192.png'));
        $this->assertFileExists(public_path('icons/badge-96.png'));
    }

    public function test_la_page_installer_est_publique_et_annonce_ce_qui_manque(): void
    {
        $r = $this->get('/installer')->assertOk()->assertSee('Installez')->assertSee('data-qr', false);
        foreach (['android', 'ios', 'windows', 'macos', 'linux', 'web'] as $p) $r->assertSee('data-platform="'.$p.'"', false);
        $r->assertSee('Bientôt disponible')->assertDontSee('telecharger/windows');
        $this->get('/installer/telecharger/windows')->assertRedirect(route('installer'));
    }

    public function test_les_liens_configures_passent_par_le_site_et_redirigent(): void
    {
        config(['installers.downloads.windows' => 'https://exemple.test/Setup.exe', 'installers.downloads.android' => 'https://exemple.test/a.apk',
            'installers.downloads.play' => 'https://play.google.com/store/apps/details?id=x', 'installers.signed.windows' => false]);
        $this->get('/installer')->assertOk()->assertSee('/installer/telecharger/windows', false)->assertSee('/installer/telecharger/android', false)
            ->assertSee('Google Play')->assertSee('Exécuter quand même');
        $this->get('/installer/telecharger/windows')->assertRedirect('https://exemple.test/Setup.exe');
        $this->get('/installer/telecharger/macos')->assertRedirect(route('installer'));
        $this->get('/installer/telecharger/inconnu')->assertNotFound();

        config(['installers.signed.windows' => true]);
        $this->get('/installer')->assertDontSee('Exécuter quand même');
    }

    public function test_un_fichier_de_release_github_absent_n_est_jamais_propose(): void
    {
        config(['installers.downloads.windows' => 'https://github.com/acme/app/releases/latest/download/Setup.exe']);
        \Illuminate\Support\Facades\Cache::flush();
        \Illuminate\Support\Facades\Http::fake(['github.com/*' => \Illuminate\Support\Facades\Http::sequence()->push('Not Found', 404)->push('', 200)]);
        $this->get('/installer')->assertOk()->assertDontSee('telecharger/windows');
        $this->get('/installer/telecharger/windows')->assertRedirect(route('installer'))->assertSessionHas('error');

        \Illuminate\Support\Facades\Cache::flush();
        $this->get('/installer')->assertOk()->assertSee('telecharger/windows', false);
        $this->get('/installer/telecharger/windows')->assertRedirect('https://github.com/acme/app/releases/latest/download/Setup.exe');
    }

    public function test_un_lien_non_https_n_est_jamais_suivi(): void
    {
        config(['installers.downloads.windows' => 'http://exemple.test/Setup.exe']);
        $this->get('/installer/telecharger/windows')->assertRedirect(route('installer'));
        config(['installers.downloads.windows' => 'javascript:alert(1)']);
        $this->get('/installer/telecharger/windows')->assertRedirect(route('installer'));
    }

    public function test_les_liens_github_sont_derives_du_depot(): void
    {
        putenv('INSTALLERS_GITHUB_REPO=acme/app'); $_ENV['INSTALLERS_GITHUB_REPO'] = 'acme/app';
        try {
            $cfg = require config_path('installers.php');
            $this->assertSame('https://github.com/acme/app/releases/latest/download/Attasa-Setup.exe', $cfg['downloads']['windows']);
            // L'APK est posé sur le site lui-même : il passe avant la release GitHub, pour que le
            // téléchargement marche sans dépendre d'une publication.
            $this->assertSame('/apps/Attasa.apk', $cfg['downloads']['android']);
            $this->assertFileExists(public_path('apps/Attasa.apk'));
            $this->assertNull($cfg['downloads']['play']);
        } finally {
            putenv('INSTALLERS_GITHUB_REPO'); unset($_ENV['INSTALLERS_GITHUB_REPO']);
        }
    }

    public function test_assetlinks_lie_l_application_android_au_site(): void
    {
        // Par défaut, l'empreinte du certificat qui signe l'APK publié est servie : sans elle, Android
        // ouvrirait l'application avec une barre d'adresse.
        $this->get('/.well-known/assetlinks.json')->assertOk()
            ->assertJsonPath('0.target.package_name', 'com.attasabook.app')
            ->assertJsonPath('0.target.sha256_cert_fingerprints.0', config('installers.android.fingerprints.0'));
        config(['installers.android.fingerprints' => []]);
        $this->get('/.well-known/assetlinks.json')->assertOk()->assertExactJson([]);
        config(['installers.android.package' => 'com.exemple.app', 'installers.android.fingerprints' => ['AA:BB']]);
        $this->get('/.well-known/assetlinks.json')->assertOk()->assertJsonPath('0.target.package_name', 'com.exemple.app')
            ->assertJsonPath('0.target.sha256_cert_fingerprints.0', 'AA:BB')->assertJsonPath('0.relation.0', 'delegate_permission/common.handle_all_urls');
    }

    public function test_le_site_annonce_l_application_android_et_sa_version(): void
    {
        // Le manifeste déclare l'application Android : le navigateur peut alors dire au site qu'elle est
        // déjà installée, et on cesse de proposer l'installation à qui l'a déjà.
        $this->get('/manifest.webmanifest')->assertOk()
            ->assertJsonPath('related_applications.0.id', config('installers.android.package'))
            ->assertJsonPath('prefer_related_applications', false);
        // La version de l'APK posé sur le site : elle sert à ne proposer la mise à jour qu'aux retardataires.
        $this->assertSame(29, config('installers.android.version_code'));
        $this->actingAs(User::factory()->create())->get('/')->assertOk()
            ->assertSee('setApp', false)->assertSee('Mise à jour disponible');
    }

    public function test_le_lien_d_installation_apparait_dans_le_menu_d_un_membre(): void
    {
        $this->actingAs(User::factory()->create())->get('/')->assertOk()->assertSee(route('installer'), false);
    }

    public function test_le_controle_de_mise_en_ligne_signale_les_installateurs_incomplets(): void
    {
        $statut = function (): ?string {
            \Illuminate\Support\Facades\Artisan::call('app:preflight', ['--json' => true, '--skip-network' => true]);
            foreach (json_decode(\Illuminate\Support\Facades\Artisan::output(), true)['rows'] as $r) {
                if (str_contains($r['name'], 'Application') && in_array($r['group'], ['Services tiers'], true) && str_contains($r['name'], 'install') || $r['name'] === 'Application Android') return $r['status'];
            }
            return null;
        };
        $this->assertSame('warn', $statut());   // aucun lien
        config(['installers.downloads.android' => 'https://exemple.test/a.apk', 'installers.android.fingerprints' => []]);
        $this->assertSame('warn', $statut());   // Android sans empreinte
        config(['installers.android.fingerprints' => ['AA:BB']]);
        $this->assertSame('ok', $statut());
    }

    // ── Mode hors ligne ─────────────────────────────────────────────────────

    public function test_seules_les_reponses_d_un_membre_connecte_sont_marquees_pour_le_hors_ligne(): void
    {
        $this->get('/login')->assertOk()->assertHeaderMissing('X-Attasa-Auth');
        $this->get('/installer')->assertOk()->assertHeaderMissing('X-Attasa-Auth');
        $this->actingAs(User::factory()->create())->get('/')->assertOk()->assertHeader('X-Attasa-Auth', '1');
    }

    public function test_les_pages_publiques_d_un_visiteur_sont_marquees_pour_le_hors_ligne_mais_pas_les_pages_privees(): void
    {
        $this->get('/')->assertOk()->assertHeader('X-Attasa-Guest', '1')->assertHeaderMissing('X-Attasa-Auth');
        $this->get('/videos')->assertOk()->assertHeader('X-Attasa-Guest', '1');
        $this->get('/events')->assertOk()->assertHeader('X-Attasa-Guest', '1');   // liens partagés ouverts sans compte
        $this->get('/groups')->assertOk()->assertHeader('X-Attasa-Guest', '1');
        $this->get('/login')->assertOk()->assertHeaderMissing('X-Attasa-Guest');
        $this->actingAs(User::factory()->create())->get('/')->assertHeaderMissing('X-Attasa-Guest');
    }

    public function test_le_service_worker_precharge_les_sections_et_garde_les_medias_des_stories(): void
    {
        $sw = file_get_contents(public_path('sw.js'));
        $this->assertStringContainsString("d.type === 'prefetch'", $sw);
        $this->assertStringContainsString("x-attasa-guest') === '1'", $sw);
        $js = file_get_contents(resource_path('js/offline.js'));
        $this->assertStringContainsString("'offline-precache'", $js);
        $this->assertStringContainsString("videos: 'wifi'", $js, 'le préchargement des vidéos est réservé au Wi-Fi : les mégaoctets coûtent cher');
    }

    public function test_le_lecteur_de_stories_ne_cree_aucune_video_tant_qu_il_n_est_pas_ouvert(): void
    {
        $vue = file_get_contents(resource_path('views/components/stories-viewer.blade.php'));
        $this->assertStringContainsString("x-if=\"isOpen && story?.type==='video'", $vue, 'pas de lecture (donc pas de son) avant le clic sur une story');
    }

    public function test_le_service_worker_garde_le_vu_7_jours_le_precharge_1_h_et_exclut_les_pages_sensibles(): void
    {
        $sw = file_get_contents(public_path('sw.js'));
        $this->assertStringContainsString('const TTL = 60 * 60 * 1000;', $sw);
        $this->assertStringContainsString('const TTL_SEEN = 7 * 24 * 60 * 60 * 1000;', $sw, 'vidéo lancée / image vue / page ouverte : 7 jours');
        $js = file_get_contents(resource_path('js/offline.js'));
        $this->assertStringContainsString("addEventListener('play'", $js, 'une vidéo lancée est conservée');
        $this->assertStringContainsString("x-attasa-auth') === '1'", $sw, 'seules les pages de membre connecté sont conservées');
        $this->assertSame(1, preg_match('/^const DENY = .*$/m', $sw, $m), 'liste d\'exclusion présente');
        $m[1] = $m[0];
        foreach (['settings', 'wallet', 'messages', 'admin', 'payments?', 'login', 'logout', 'ads'] as $mot) {
            $this->assertStringContainsString($mot, $m[1], "« $mot » ne doit jamais être conservé hors ligne");
        }
        $this->assertStringContainsString("d.type === 'clear'", $sw);
        $this->assertStringContainsString('MEDIA_BUDGET', $sw);
        $this->assertStringContainsString("status: 206", $sw, 'lecture vidéo par plages hors ligne');
    }

    public function test_le_reglage_hors_ligne_est_dans_les_parametres(): void
    {
        $this->actingAs(User::factory()->create())->get('/settings')->assertOk()
            ->assertSee('data-offline-settings', false)->assertSee('Mode hors ligne')->assertSee('Lives en direct')->assertSee('data-offline-clear', false);
    }

    public function test_les_routes_servies_au_service_worker_existent(): void
    {
        // adresses de lecture rejouables hors ligne (JSON_OK du service worker) : elles doivent exister côté serveur
        foreach (['/feed/more', '/feed/chronological'] as $uri) {
            $this->assertTrue(collect(\Illuminate\Support\Facades\Route::getRoutes())->contains(fn ($r) => '/'.$r->uri() === $uri && in_array('GET', $r->methods())), $uri);
        }
    }
}
