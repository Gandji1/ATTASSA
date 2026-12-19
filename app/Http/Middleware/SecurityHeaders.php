<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * En-têtes de sécurité posés par l'application elle-même, quel que soit le serveur web ou le proxy devant elle.
 * Un en-tête déjà défini (par nginx, par une réponse particulière) n'est jamais écrasé.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        $headers = [
            'X-Content-Type-Options' => 'nosniff',
            'X-Frame-Options'        => 'SAMEORIGIN',
            'Referrer-Policy'        => 'strict-origin-when-cross-origin',
            // Caméra et micro : nécessaires aux appels et aux lives, uniquement depuis le site lui-même.
            'Permissions-Policy'     => 'camera=(self), microphone=(self), geolocation=(self), payment=(), usb=()',
            // Interdit d'intégrer le site dans une autre page et de lui faire envoyer des formulaires ailleurs.
            'Content-Security-Policy' => "frame-ancestors 'self'; base-uri 'self'",
        ];
        // HSTS : seulement en HTTPS réel et en production (sinon on bloquerait un environnement local en HTTP).
        if ($request->isSecure() && app()->isProduction()) {
            $headers['Strict-Transport-Security'] = 'max-age=31536000; includeSubDomains';
        }

        foreach ($headers as $name => $value) {
            if (! $response->headers->has($name)) {
                $response->headers->set($name, $value);
            }
        }
        return $response;
    }
}
