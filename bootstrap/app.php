<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->redirectGuestsTo(fn () => route('auth.login'));
        // Cookie de choix de confidentialité : écrit par le navigateur (lisible par le bandeau), pas chiffré
        $middleware->encryptCookies(except: ['attasa_consent']);

        // Derrière un reverse proxy (Coolify/Traefik, Vercel...), l'adresse IP du visiteur et le
        // protocole HTTPS viennent des en-têtes X-Forwarded-*. Sans cette confiance, toutes les
        // requêtes semblent venir du proxy (limitation de débit faussée) et en HTTP (cookies sécurisés,
        // liens signés et redirections cassés). TRUSTED_PROXIES : '*' (défaut, l'application n'est
        // joignable que par le proxy) ou une liste d'adresses/plages CIDR séparées par des virgules.
        // X-Forwarded-Prefix n'est volontairement pas suivi : l'application est servie à la racine.
        $proxies = trim((string) env('TRUSTED_PROXIES', '*'));
        $middleware->trustProxies(
            at: in_array($proxies, ['*', '**'], true) ? $proxies : array_values(array_filter(array_map('trim', explode(',', $proxies)))),
            headers: Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_HOST
                   | Request::HEADER_X_FORWARDED_PORT | Request::HEADER_X_FORWARDED_PROTO,
        );
        // Apple renvoie l'utilisateur par un POST « form_post » inter-sites (protégé par le nonce lié au navigateur).
        // Le prestataire de paiement et le client qui revient de sa page n'ont pas de jeton CSRF :
        // ces deux adresses ne modifient rien sans re-vérifier le paiement auprès du prestataire.
        $middleware->validateCsrfTokens(except: ['webhooks/*', 'wallet/topup/return', 'auth/apple/callback', 'px/*', 'calls/*/refuser-lien', 'ecran-android/echange']);

        $middleware->web(append: [
            \App\Http\Middleware\RequestTiming::class,
            \App\Http\Middleware\SecurityHeaders::class,
            \App\Http\Middleware\SetLocale::class,
            \App\Http\Middleware\EnsureUserNotBanned::class,
            \App\Http\Middleware\EnforceSiteSettings::class,
            \App\Http\Middleware\TrackLastSeen::class,
            \App\Http\Middleware\MarkAuthenticatedResponses::class,
        ]);

        $middleware->alias([
            'track.seen' => \App\Http\Middleware\TrackLastSeen::class,
            'locale'     => \App\Http\Middleware\SetLocale::class,
            'not.banned' => \App\Http\Middleware\EnsureUserNotBanned::class,
            'role'       => \Spatie\Permission\Middleware\RoleMiddleware::class,
            'permission' => \Spatie\Permission\Middleware\PermissionMiddleware::class,
            'verified'   => \Illuminate\Auth\Middleware\EnsureEmailIsVerified::class,
            'televersements' => \App\Http\Middleware\JoindreTeleversements::class,
        ]);

        // Les rôles et permissions sont contrôlés AVANT la résolution des modèles de la route : sinon un membre sans droit
        // reçoit un 404 (ou 200) selon que l'enregistrement existe, ce qui révèle son existence.
        $middleware->prependToPriorityList(before: \Illuminate\Routing\Middleware\SubstituteBindings::class, prepend: \Spatie\Permission\Middleware\RoleMiddleware::class);
        $middleware->prependToPriorityList(before: \Illuminate\Routing\Middleware\SubstituteBindings::class, prepend: \Spatie\Permission\Middleware\PermissionMiddleware::class);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // Remontée des erreurs vers Sentry (inactif tant que SENTRY_LARAVEL_DSN est vide).
        \Sentry\Laravel\Integration::handles($exceptions);

        $exceptions->render(function (\Symfony\Component\HttpKernel\Exception\NotFoundHttpException $e, $request) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Ressource introuvable.'], 404);
            }
            return response()->view('errors.404', [], 404);
        });

        // PostgreSQL refuse « /marketplace/abc » (texte dans une colonne numérique) avec une erreur SQL : pour le visiteur,
        // c'est simplement une page introuvable, pas une erreur serveur 500.
        $exceptions->render(function (\Illuminate\Database\QueryException $e, $request) {
            $etat = $e->errorInfo[0] ?? $e->getCode();
            if (in_array($etat, ['22P02', '22003'], true) && $request->route()?->parameters()) {
                if ($request->expectsJson()) {
                    return response()->json(['message' => 'Ressource introuvable.'], 404);
                }
                return response()->view('errors.404', [], 404);
            }
        });

        // Le stockage des fichiers refuse (plein ou indisponible) : un message clair, pas « erreur serveur ».
        // L'erreur reste écrite dans les journaux.
        $exceptions->render(function (\League\Flysystem\FilesystemException $e, $request) {
            $message = __('Votre fichier n\'a pas pu être enregistré : l\'espace de stockage est plein ou indisponible. Rien n\'a été publié. Publiez sans fichier ou réessayez plus tard.');
            if ($request->expectsJson()) {
                return response()->json(['message' => $message], 503);
            }
            return back()->withInput()->with('error', $message);
        });

        $exceptions->render(function (\Illuminate\Auth\AuthenticationException $e, $request) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Non authentifié.'], 401);
            }
            return redirect()->route('auth.login')->with('error', 'Veuillez vous connecter.');
        });

        $exceptions->render(function (\Illuminate\Auth\Access\AuthorizationException $e, $request) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Action non autorisée.'], 403);
            }
            return response()->view('errors.403', [], 403);
        });
    })->create();
