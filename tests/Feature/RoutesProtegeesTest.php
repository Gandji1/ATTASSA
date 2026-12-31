<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Revue systématique des routes : un visiteur non connecté ne doit jamais obtenir un succès (2xx) ni une erreur de validation
 * (la validation passerait avant l'authentification) sur une route qui n'est pas explicitement publique.
 */
class RoutesProtegeesTest extends TestCase
{
    use RefreshDatabase;

    /** Routes volontairement publiques (méthode + uri). */
    private const PUBLIQUES = [
        'GET /', 'GET decouvrir/plus', 'GET recherche', 'GET annonces', 'GET videos', 'GET {identifier}', 'GET sitemap.xml', 'GET robots.txt',
        'GET posts/{post}', 'GET reels', 'GET reels/{reel}', 'GET watch', 'GET marketplace', 'GET marketplace/{listing}', 'GET events', 'GET events/{event}', 'GET jobs', 'GET jobs/{job}', 'GET groups', 'GET groups/{group}',   // liens partagés ouverts sans compte (VisiteursTest)
        'GET live', 'GET live/{live}', 'GET live/{live}/rediffusion', 'POST posts/views', 'POST posts/impressions', 'POST posts/{post}/view', 'GET posts/compteurs', 'POST live/{live}/visiteur', 'POST live/{live}/ecoute', 'GET live/{live}/apercu', 'GET hashtag/{name}', 'GET pages', 'GET pages/{page}',   // lives, hashtags et pages en lecture seule pour un visiteur (VisiteursLivesHashtagsPagesTest)   // parcours d'un visiteur sans compte : contenu public uniquement (VisiteursTest)
        'GET appeal',                  // recours d'un membre suspendu (le mot de passe est exigé à l'envoi)
        'GET community-standards', 'GET privacy', 'GET terms', 'GET cookies', 'POST cookies/consent',   // pages légales et journal de consentement (visiteurs inclus)
        'GET installer', 'GET installer/telecharger/{platform}', 'GET manifest.webmanifest', 'GET .well-known/assetlinks.json', 'GET offline',
        'GET i18n/{locale}.js', 'GET apercu/{taille}/{chemin}',   // image allégée d'un média déjà public        // dictionnaire de traduction du navigateur (nécessaire aussi aux visiteurs)   // installation de l'application (PWA, téléchargements)
        'GET forgot-password', 'GET login', 'GET register', 'GET reset-password/{token}',
        'GET webhooks/cinetpay', 'POST webhooks/cinetpay',   // notification serveur à serveur : authentifiée par la vérification auprès du prestataire
        'GET webhooks/cinetpay-transfer', 'POST webhooks/cinetpay-transfer',   // notification de transfert : le statut est relu chez CinetPay, jamais cru sur parole
        'GET webhooks/{provider}', 'POST webhooks/{provider}',   // FedaPay, KKiaPay, PayDunya : signature vérifiée, statut relu chez le prestataire
        'GET broadcasting/auth', 'POST broadcasting/auth',   // 200 seulement avec le diffuseur « null » des tests ; Reverb refuse les visiteurs
    ];

    public function test_aucune_route_privee_n_est_accessible_a_un_visiteur(): void
    {
        $exposees = [];
        foreach (Route::getRoutes() as $route) {
            $uri = $route->uri();
            if (str_starts_with($uri, '_') || in_array($uri, ['up', 'sanctum/csrf-cookie'], true) || str_starts_with($uri, 'storage/')) continue;
            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                $url = $this->url($route);
                $res = $this->call($method, $url);
                $code = $res->getStatusCode();
                if ((($code >= 200 && $code < 300) || $code === 422 || $code >= 500) && ! in_array("$method $uri", self::PUBLIQUES, true)) {
                    $exposees[] = sprintf('%-6s %-50s %d', $method, $uri, $code);
                }
            }
        }
        sort($exposees);
        $this->assertSame([], $exposees, "Routes accessibles sans connexion :\n".implode("\n", $exposees));
    }

    public function test_un_membre_ordinaire_n_accede_a_aucune_route_d_administration(): void
    {
        $this->seed(\Database\Seeders\RolesSeeder::class);
        $membre = \App\Models\User::factory()->create();
        $membre->assignRole('user');

        $exposees = [];
        foreach (Route::getRoutes() as $route) {
            $uri = $route->uri();
            // stop-impersonate : sert à quitter une session d'emprunt d'identité, ouverte à tout membre qui en a une.
            if (! str_starts_with($uri, 'admin') || $uri === 'admin/stop-impersonate') continue;
            foreach (array_diff($route->methods(), ['HEAD']) as $method) {
                $code = $this->actingAs($membre)->call($method, $this->url($route))->getStatusCode();
                if ($code !== 403) $exposees[] = sprintf('%-6s %-50s %d', $method, $uri, $code);
            }
        }
        $this->assertSame([], $exposees, "Routes d'administration non réservées :\n".implode("\n", $exposees));
    }

    /** Adresse de test d'une route : « 1 » pour chaque paramètre, ou la première valeur permise par sa contrainte. */
    private function url(\Illuminate\Routing\Route $route): string
    {
        return '/'.preg_replace_callback('/\{(\w+)\??\}/', function ($m) use ($route) {
            $regle = $route->wheres[$m[1]] ?? null;
            return ($regle && preg_match('/^[\w|]+$/', $regle) && ! ctype_digit($regle)) ? explode('|', $regle)[0] : '1';
        }, $route->uri());
    }
}
